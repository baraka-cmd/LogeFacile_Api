<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\VisitDisputeMessage;
use App\Models\VisitStatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminVisitSupervisionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $tenant;
    private User $otherTenant;
    private Listing $listing;
    private Visit $visit;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);

        $this->owner = $this->participant('owner-visit@test.logefacile', $ownerRole);
        $this->tenant = $this->participant('tenant-visit@test.logefacile', $tenantRole);
        $this->otherTenant = $this->participant('other-tenant@test.logefacile', $tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison supervisée',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Logement utilisé pour les tests de supervision.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->visit = Visit::create([
            'reference' => 'VST-20261219-ABC123',
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->addDay(),
            'scheduled_at' => now()->subHour(),
            'status' => 'completed',
            'completed_at' => now()->subMinutes(30),
        ]);

        VisitStatusHistory::create([
            'visit_id' => $this->visit->id,
            'action' => 'completed',
            'old_status' => 'confirmed',
            'new_status' => 'completed',
            'changed_by' => $this->owner->id,
            'reason' => null,
            'metadata' => ['correlation_id' => 'visit-test-correlation'],
        ]);
    }

    public function test_admin_visit_list_is_server_filtered_paginated_and_permission_gated(): void
    {
        $staff = $this->staff(['admin.visits.view']);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/visits?status=completed&per_page=10')
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('data.0.reference', $this->visit->reference)
            ->assertJsonPath('pagination.per_page', 10);

        Sanctum::actingAs($this->staff([]));
        $this->getJson('/api/v1/admin/visits')->assertForbidden();
    }

    public function test_admin_visit_owner_groups_are_server_paginated_and_respect_visit_filters(): void
    {
        $staff = $this->staff(['admin.visits.view']);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/visits/owners?status=completed&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.0.owner.id', $this->owner->id)
            ->assertJsonPath('data.0.visits.total', 1)
            ->assertJsonPath('data.0.visits.completed', 1)
            ->assertJsonPath('pagination.per_page', 10);

        Sanctum::actingAs($this->staff([]));
        $this->getJson('/api/v1/admin/visits/owners')->assertForbidden();
    }

    public function test_admin_visit_stats_respect_period_and_participant_filters_even_when_table_status_is_selected(): void
    {
        $recentPending = Visit::create([
            'reference' => 'VST-RECENT-PENDING',
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'pending',
        ]);
        $oldPending = Visit::create([
            'reference' => 'VST-OLD-PENDING',
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'pending',
        ]);
        $oldPending->forceFill(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)])->save();
        Sanctum::actingAs($this->staff(['admin.visits.view']));

        $this->getJson('/api/v1/admin/visits/stats?date_from='.now()->toDateString().'&tenant_id='.$this->tenant->id.'&status=pending')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.completed', 1)
            ->assertJsonPath('data.by_status.pending', 1);
    }

    public function test_admin_detail_redacts_phone_without_sensitive_permission(): void
    {
        $staff = $this->staff(['admin.visits.view_details', 'admin.visits.view_history']);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/visits/'.$this->visit->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.tenant.phone', null)
            ->assertJsonPath('data.history.0.correlation_id', 'visit-test-correlation');

        Sanctum::actingAs($this->staff(['admin.visits.view_details', 'admin.visits.view_sensitive_details']));
        $this->getJson('/api/v1/admin/visits/'.$this->visit->id)
            ->assertOk()
            ->assertJsonPath('data.tenant.phone', '+243810000002');
    }

    public function test_participant_can_open_dispute_but_other_user_cannot_read_it(): void
    {
        Sanctum::actingAs($this->tenant);
        $response = $this->postJson('/api/v1/visits/'.$this->visit->id.'/disputes', [
            'category' => 'completion_contested',
            'description' => 'La visite a été déclarée terminée alors que je ne suis pas venu.',
        ])->assertCreated();

        $disputeId = $response->json('data.id');
        Sanctum::actingAs($this->otherTenant);
        $this->getJson('/api/v1/visit-disputes/'.$disputeId)->assertForbidden();
    }

    public function test_participant_cannot_read_private_messages_sent_to_the_other_participant(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'completion_contested',
            'description' => 'Le locataire conteste la déclaration de fin de visite.',
            'status' => 'awaiting_response',
        ]);
        $staff = $this->staff(['admin.visit_disputes.view']);
        VisitDisputeMessage::create([
            'dispute_id' => $dispute->id,
            'sender_id' => $staff->id,
            'recipient_id' => $this->tenant->id,
            'message_type' => 'request',
            'visibility' => 'recipient',
            'body' => 'Veuillez expliquer les circonstances de cette visite.',
            'created_at' => now(),
        ]);
        VisitDisputeMessage::create([
            'dispute_id' => $dispute->id,
            'sender_id' => $this->tenant->id,
            'recipient_id' => $staff->id,
            'message_type' => 'response',
            'visibility' => 'recipient',
            'body' => 'Je n’ai pas participé à cette visite.',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/visit-disputes/'.$dispute->id)
            ->assertOk()
            ->assertJsonPath('data.messages', []);
    }

    public function test_admin_dispute_messages_require_the_dispute_view_permission(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'completion_contested',
            'description' => 'La déclaration de fin de visite est contestée.',
            'status' => 'open',
        ]);

        Sanctum::actingAs($this->staff(['admin.visits.view_details']));
        $this->getJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/messages')
            ->assertForbidden();

        Sanctum::actingAs($this->staff(['admin.visit_disputes.view']));
        $this->getJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/messages')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_has_dispute_filter_includes_resolved_disputes(): void
    {
        VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'completion_contested',
            'description' => 'La déclaration de fin de visite est contestée.',
            'status' => 'resolved',
            'resolution_type' => 'insufficient_evidence',
            'resolution_reason' => 'Les éléments sont insuffisants.',
            'resolved_by' => $this->owner->id,
            'resolved_at' => now(),
        ]);

        Sanctum::actingAs($this->staff(['admin.visits.view']));
        $this->getJson('/api/v1/admin/visits?has_dispute=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/admin/visits?has_dispute=0')
            ->assertOk()
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_admin_can_open_assign_and_request_participant_explanations(): void
    {
        $staff = $this->staff([
            'admin.visits.view_details',
            'admin.visit_disputes.view',
            'admin.visit_disputes.open',
            'admin.visit_disputes.assign',
            'admin.visit_disputes.request_information',
        ]);
        $assigneeRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_active' => true, 'is_system' => true],
        );
        $assignee = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $assignee->roles()->attach($assigneeRole->id);

        Sanctum::actingAs($staff);
        $opened = $this->postJson('/api/v1/admin/visits/'.$this->visit->id.'/disputes', [
            'category' => 'other',
            'description' => 'Un incident signalé nécessite une investigation administrative.',
        ])->assertCreated();
        $disputeId = $opened->json('data.id');

        $this->patchJson('/api/v1/admin/visit-disputes/'.$disputeId.'/assignment', [
            'assigned_to' => $assignee->id,
        ])->assertOk()->assertJsonPath('data.assigned_to', $assignee->id);

        $request = $this->postJson('/api/v1/admin/visit-disputes/'.$disputeId.'/requests', [
            'recipient_id' => $this->tenant->id,
            'body' => 'Veuillez expliquer les circonstances de cette visite.',
        ])->assertCreated();
        $messageId = $request->json('data.id');

        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/visit-dispute-messages/'.$messageId.'/response', [
            'body' => 'Je confirme avoir participé à la visite et voici mon explication.',
        ])->assertCreated();

        $this->assertDatabaseHas('visit_disputes', [
            'id' => $disputeId,
            'assigned_to' => $assignee->id,
            'status' => 'under_review',
        ]);
        $this->assertDatabaseHas('visit_dispute_events', [
            'dispute_id' => $disputeId,
            'event_type' => 'assigned',
        ]);
        $this->assertDatabaseMissing('visit_dispute_messages', [
            'id' => $messageId,
            'responded_at' => null,
        ]);
    }

    public function test_resolution_is_audited_and_never_rewrites_the_visit_history(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'completion_contested',
            'description' => 'Le statut terminé est contesté par le locataire.',
            'status' => 'open',
        ]);
        $staff = $this->staff(['admin.visit_disputes.view', 'admin.visit_disputes.resolve']);
        Sanctum::actingAs($staff);

        $payload = [
            'resolution' => 'insufficient_evidence',
            'reason' => 'Les éléments disponibles ne permettent pas de confirmer les faits.',
        ];
        $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/resolve', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolution_type', 'insufficient_evidence');

        $this->assertDatabaseHas('visits', ['id' => $this->visit->id, 'status' => 'completed']);
        $this->assertDatabaseCount('visit_status_histories', 1);
        $this->assertDatabaseHas('visit_dispute_events', [
            'dispute_id' => $dispute->id,
            'event_type' => 'resolved',
        ]);

        $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/resolve', $payload)
            ->assertStatus(409);
    }

    public function test_evidence_is_stored_privately_and_download_requires_a_dedicated_permission(): void
    {
        Storage::fake('local');
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'no_show_contested',
            'description' => 'Une absence déclarée est contestée par le participant.',
            'status' => 'open',
        ]);

        Sanctum::actingAs($this->tenant);
        $upload = $this->postJson('/api/v1/visit-disputes/'.$dispute->id.'/evidence', [
            'file' => UploadedFile::fake()->image('preuve.png'),
        ])->assertCreated()->assertJsonMissingPath('data.storage_path');

        $evidenceId = $upload->json('data.id');
        $evidence = $dispute->evidences()->findOrFail($evidenceId);
        Storage::disk('local')->assertExists($evidence->storage_path);

        Sanctum::actingAs($this->owner);
        $this->get('/api/v1/visit-disputes/'.$dispute->id.'/evidences/'.$evidenceId.'/download')->assertNotFound();
        Sanctum::actingAs($this->tenant);
        $this->get('/api/v1/visit-disputes/'.$dispute->id.'/evidences/'.$evidenceId.'/download')->assertOk();

        Sanctum::actingAs($this->staff(['admin.visit_disputes.view']));
        $this->get('/api/v1/admin/visit-disputes/'.$dispute->id.'/evidences/'.$evidenceId.'/download')
            ->assertForbidden();

        $evidenceViewer = $this->staff(['admin.visit_disputes.view', 'admin.visit_disputes.view_evidence']);
        Sanctum::actingAs($evidenceViewer);
        $this->get('/api/v1/admin/visit-disputes/'.$dispute->id.'/evidences/'.$evidenceId.'/download')
            ->assertOk();

        $otherDispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'other',
            'description' => 'Un autre dossier sans lien avec cette preuve.',
            'status' => 'open',
        ]);
        $this->get('/api/v1/admin/visit-disputes/'.$otherDispute->id.'/evidences/'.$evidenceId.'/download')
            ->assertNotFound();
    }

    public function test_escalation_records_the_administrative_handoff_without_changing_visit_status(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'abusive_behavior',
            'description' => 'Un comportement inapproprié est signalé pendant la visite.',
            'status' => 'under_review',
        ]);
        Sanctum::actingAs($this->staff([
            'admin.visits.view_details',
            'admin.visit_disputes.view',
            'admin.visit_disputes.escalate',
        ]));
        $recipientRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'level' => 100, 'is_active' => true, 'is_system' => true],
        );
        $recipientRole->forceFill(['is_active' => true])->save();
        $recipient = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $recipient->roles()->attach($recipientRole->id);

        $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/escalate', [
            'recipient_id' => $recipient->id,
            'reason' => 'Une analyse par un responsable est nécessaire.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'escalated')
            ->assertJsonPath('data.escalated_to', $recipient->id);

        $this->assertDatabaseHas('visit_disputes', ['id' => $dispute->id, 'status' => 'escalated']);
        $this->getJson('/api/v1/admin/visit-disputes/'.$dispute->id)
            ->assertOk()
            ->assertJsonPath('data.escalated_to', $recipient->id)
            ->assertJsonPath('data.escalated_to_name', $recipient->name);
        $this->assertDatabaseHas('visits', ['id' => $this->visit->id, 'status' => 'completed']);
        $this->assertDatabaseHas('visit_dispute_events', [
            'dispute_id' => $dispute->id,
            'event_type' => 'escalated',
        ]);
    }

    public function test_dismissal_closes_only_the_dispute_and_preserves_the_visit(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'other',
            'description' => 'Un signalement doit être examiné sans présumer une faute.',
            'status' => 'under_review',
        ]);
        Sanctum::actingAs($this->staff(['admin.visit_disputes.view', 'admin.visit_disputes.resolve']));

        $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/dismiss', [
            'reason' => 'Les éléments ne démontrent pas un incident relevant de ce dossier.',
        ])->assertOk()->assertJsonPath('data.status', 'dismissed');

        $this->assertDatabaseHas('visits', ['id' => $this->visit->id, 'status' => 'completed']);
        $this->assertDatabaseHas('visit_dispute_events', [
            'dispute_id' => $dispute->id,
            'event_type' => 'dismissed',
        ]);
    }

    public function test_dispute_message_content_cannot_be_rewritten_or_deleted(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'other',
            'description' => 'Un incident est signalé.',
            'status' => 'open',
        ]);
        $message = VisitDisputeMessage::create([
            'dispute_id' => $dispute->id,
            'sender_id' => $this->tenant->id,
            'recipient_id' => $this->owner->id,
            'message_type' => 'request',
            'visibility' => 'recipient',
            'body' => 'Description initiale non modifiable.',
            'created_at' => now(),
        ]);

        try {
            $message->update(['body' => 'Contenu remplacé.']);
            $this->fail('Le contenu d’un message ne doit pas être modifiable.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('visit_dispute_messages', [
                'id' => $message->id,
                'body' => 'Description initiale non modifiable.',
            ]);
        }

        $this->expectException(\LogicException::class);
        $message->delete();
    }

    public function test_evidence_metadata_cannot_be_modified_or_deleted(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'other',
            'description' => 'Une preuve est conservée.',
            'status' => 'open',
        ]);
        $evidence = \App\Models\VisitDisputeEvidence::create([
            'dispute_id' => $dispute->id,
            'submitted_by' => $this->tenant->id,
            'storage_disk' => 'local',
            'storage_path' => 'visit-disputes/test/proof.pdf',
            'original_name' => 'proof.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'created_at' => now(),
        ]);

        $this->expectException(\LogicException::class);
        $evidence->delete();
    }

    public function test_dispute_event_history_is_append_only(): void
    {
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'completion_contested',
            'description' => 'La fin de la visite est contestée par le locataire.',
            'status' => 'open',
        ]);
        $event = $dispute->events()->create([
            'actor_id' => $this->tenant->id,
            'event_type' => 'opened',
            'new_values' => ['status' => 'open'],
            'created_at' => now(),
        ]);

        $this->expectException(\LogicException::class);
        $event->update(['reason' => 'Tentative de réécriture']);
    }

    public function test_mixed_pending_requests_keep_the_correct_waiting_status(): void
    {
        Storage::fake('local');
        $staff = $this->staff(['admin.visit_disputes.view', 'admin.visit_disputes.request_information']);
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $staff->id,
            'subject_type' => 'administrative',
            'subject_user_id' => null,
            'category' => 'other',
            'description' => 'L’administration examine un incident signalé sur cette visite.',
            'status' => 'open',
        ]);

        Sanctum::actingAs($staff);
        $explanation = $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/requests', [
            'recipient_id' => $this->tenant->id,
            'body' => 'Veuillez expliquer votre présence lors de cette visite.',
        ])->assertCreated();
        $evidenceRequest = $this->postJson('/api/v1/admin/visit-disputes/'.$dispute->id.'/requests/evidence', [
            'recipient_id' => $this->owner->id,
            'body' => 'Veuillez transmettre un justificatif de présence.',
        ])->assertCreated();

        $this->assertDatabaseHas('visit_disputes', [
            'id' => $dispute->id,
            'status' => 'awaiting_evidence',
        ]);

        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/visit-dispute-messages/'.$explanation->json('data.id').'/response', [
            'body' => 'Je confirme avoir participé à la visite.',
        ])->assertCreated();

        $this->assertDatabaseHas('visit_disputes', [
            'id' => $dispute->id,
            'status' => 'awaiting_evidence',
        ]);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/visit-disputes/'.$dispute->id.'/evidence', [
            'file' => UploadedFile::fake()->image('presence.png'),
        ])->assertCreated();

        $this->assertDatabaseMissing('visit_dispute_messages', [
            'id' => $evidenceRequest->json('data.id'),
            'responded_at' => null,
        ]);
        $this->assertDatabaseHas('visit_disputes', [
            'id' => $dispute->id,
            'status' => 'under_review',
        ]);
    }

    public function test_uploading_requested_evidence_completes_the_pending_request(): void
    {
        Storage::fake('local');
        $dispute = VisitDispute::create([
            'visit_id' => $this->visit->id,
            'opened_by' => $this->tenant->id,
            'subject_type' => 'participant',
            'subject_user_id' => $this->owner->id,
            'category' => 'no_show_contested',
            'description' => 'Une absence déclarée est contestée par le locataire.',
            'status' => 'awaiting_evidence',
        ]);
        $requestMessage = VisitDisputeMessage::create([
            'dispute_id' => $dispute->id,
            'sender_id' => $this->owner->id,
            'recipient_id' => $this->tenant->id,
            'message_type' => 'evidence_request',
            'visibility' => 'recipient',
            'body' => 'Veuillez transmettre un justificatif de présence.',
            'response_due_at' => now()->addDay(),
            'created_at' => now(),
        ]);

        Sanctum::actingAs($this->tenant);
        $response = $this->postJson('/api/v1/visit-disputes/'.$dispute->id.'/evidence', [
            'file' => UploadedFile::fake()->image('presence.png'),
        ])->assertCreated();

        $evidenceId = $response->json('data.id');
        $this->assertDatabaseHas('visit_dispute_evidences', [
            'id' => $evidenceId,
            'request_message_id' => $requestMessage->id,
            'submitted_by' => $this->tenant->id,
        ]);
        $this->assertDatabaseMissing('visit_dispute_messages', [
            'id' => $requestMessage->id,
            'responded_at' => null,
        ]);
        $this->assertDatabaseHas('visit_disputes', [
            'id' => $dispute->id,
            'status' => 'under_review',
        ]);
    }

    public function test_participant_visit_dispute_list_hides_administrative_cases_not_addressed_to_them(): void
    {
        $staff = $this->staff([
            'admin.visits.view_details',
            'admin.visit_disputes.view',
            'admin.visit_disputes.open',
        ]);

        Sanctum::actingAs($staff);
        $opened = $this->postJson('/api/v1/admin/visits/'.$this->visit->id.'/disputes', [
            'category' => 'other',
            'description' => 'Incident administratif ciblant uniquement le propriétaire.',
            'subject_user_id' => $this->owner->id,
        ])->assertCreated();

        Sanctum::actingAs($this->tenant);
        $this->getJson('/api/v1/visits/'.$this->visit->id.'/disputes')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/visits/'.$this->visit->id.'/disputes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $opened->json('data.id'));
    }

    public function test_escalation_recipients_are_limited_to_other_active_administrators(): void
    {
        $staff = $this->staff(['admin.visit_disputes.view', 'admin.visit_disputes.escalate']);
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'level' => 100, 'is_active' => true, 'is_system' => true],
        );
        $adminRole->forceFill(['is_active' => true])->save();
        $eligible = User::factory()->create([
            'name' => 'Responsable actif',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $eligible->roles()->attach($adminRole->id);

        $inactive = User::factory()->create([
            'name' => 'Responsable inactif',
            'is_active' => false,
            'account_status' => 'inactive',
        ]);
        $inactive->roles()->attach($adminRole->id);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/visit-disputes/escalation-recipients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $eligible->id)
            ->assertJsonMissing(['id' => $inactive->id]);

        Sanctum::actingAs($this->staff(['admin.visit_disputes.view']));
        $this->getJson('/api/v1/admin/visit-disputes/escalation-recipients')
            ->assertForbidden();
    }

    private function participant(string $email, Role $role): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role->id);
        $user->profile()->create([
            'first_name' => 'Utilisateur',
            'last_name' => 'Test',
            'phone' => '+243810000002',
        ]);
        return $user;
    }

    private function staff(array $permissionNames): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_active' => true, 'is_system' => true],
        );
        $ids = collect($permissionNames)->map(function (string $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'group' => 'visits', 'action' => 'manage', 'is_active' => true, 'is_system' => true],
            );
            return $permission->id;
        });
        $role->permissions()->sync($ids);
        $user = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role->id);
        return $user;
    }
}
