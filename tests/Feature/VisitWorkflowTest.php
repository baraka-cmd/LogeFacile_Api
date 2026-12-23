<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\AnnonceImage;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\User\Role;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VisitWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $tenant;

    private User $otherTenant;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);

        OwnerVerificationCase::create([
            'owner_id' => $this->owner->id,
            'reference' => 'OV-TEST-' . $this->owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);

        $this->owner->profile()->create([
            'first_name' => 'Jean',
            'last_name' => 'Kambale',
            'phone' => '+243810000001',
            'public_phone' => '+243810000001',
            'contact_phone_visible' => true,
        ]);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);
        $this->tenant->profile()->create([
            'first_name' => 'Aline',
            'last_name' => 'Mubenga',
            'phone' => '+243810000002',
        ]);

        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison de test',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible pour visite.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
    }

    public function test_tenant_request_requires_owner_and_tenant_confirmation(): void
    {
        $requestedFor = now()->addDays(2)->setTime(14, 0);
        Sanctum::actingAs($this->tenant);

        $response = $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $requestedFor->toISOString(),
            'message' => 'Je peux venir après 14 heures.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.listing.title', 'Maison de test')
            ->assertJsonPath('data.tenant.name', 'Aline Mubenga')
            ->assertJsonCount(1, 'data.history');

        $this->getJson('/api/v1/me/visits?category=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.in_progress', 1);

        $visitId = $response->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->owner->id,
            'type' => 'system',
            'target_id' => (string) $visitId,
        ]);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visitId}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_tenant_confirmation');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visitId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $requestedFor->toISOString());

        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visitId,
            'action' => 'confirmed',
            'new_status' => 'confirmed',
        ]);
    }

    public function test_overlapping_confirmed_slots_are_rejected_for_the_same_owner(): void
    {
        $firstTime = now()->addDays(3)->setTime(10, 0);
        $firstVisit = $this->requestVisit($firstTime);
        $this->confirmVisit($firstVisit);

        $secondVisit = $this->requestVisit($firstTime->copy()->addMinutes(30));
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$secondVisit->id}/accept")
            ->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$secondVisit->id}/confirm")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proposed_for');

        $this->assertDatabaseHas('visits', [
            'id' => $secondVisit->id,
            'status' => 'awaiting_tenant_confirmation',
        ]);
    }

    public function test_visit_lists_and_details_are_scoped_to_the_participants(): void
    {
        Storage::fake('public');
        $photoPath = 'annonces/test/maison-visite.jpg';
        Storage::disk('public')->put($photoPath, 'demo-image-content');
        AnnonceImage::create([
            'annonce_id' => $this->listing->id,
            'position' => 0,
            'image_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'file_size' => Storage::disk('public')->size($photoPath),
        ]);
        $visit = $this->requestVisit(now()->addDays(4));

        Sanctum::actingAs($this->otherTenant);
        $this->getJson("/api/v1/me/visits/{$visit->id}")->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.photo_url', Storage::disk('public')->url($photoPath));
        $this->getJson("/api/v1/owner/visits/{$visit->id}")
            ->assertOk()
            ->assertJsonPath('data.tenant.name', 'Aline Mubenga')
            ->assertJsonPath('data.listing.photo_url', Storage::disk('public')->url($photoPath));
    }

    public function test_both_participants_must_accept_a_proposed_new_time(): void
    {
        $visit = $this->requestVisit(now()->addDays(2)->setTime(14, 0));
        $ownerProposal = now()->addDays(2)->setTime(16, 0);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $ownerProposal->toISOString(),
            'reason' => 'Le logement est libre à 16 h.',
        ])->assertOk()->assertJsonPath('data.status', 'reschedule_pending');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $ownerProposal->toISOString());

        $tenantProposal = $ownerProposal->copy()->addDay();
        $this->postJson("/api/v1/me/visits/{$visit->id}/propose-time", [
            'proposed_for' => $tenantProposal->toISOString(),
        ])->assertOk()->assertJsonPath('data.status', 'reschedule_pending');

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $tenantProposal->toISOString());

        $this->assertDatabaseCount('visit_status_histories', 5);
    }

    public function test_owner_can_reject_a_request_and_tenant_can_cancel_another(): void
    {
        $rejectedVisit = $this->requestVisit(now()->addDays(2));
        $cancelledVisit = $this->requestVisit(now()->addDays(3));

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$rejectedVisit->id}/reject", [
            'reason' => 'Le logement est en rénovation.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Le logement est en rénovation.');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$cancelledVisit->id}/cancel", [
            'reason' => 'Mon emploi du temps a changé.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Mon emploi du temps a changé.');
    }

    public function test_visits_are_not_auto_completed_and_only_owner_can_complete_after_schedule(): void
    {
        $visit = $this->requestVisit(now()->addDay());
        $this->confirmVisit($visit);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertUnprocessable();
        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'confirmed',
        ]);
        $visit->update(['scheduled_at' => now()->subMinute()]);
        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_a_visit_cannot_be_requested_for_an_unavailable_listing(): void
    {
        $this->listing->update(['availability_status' => 'rented']);
        Sanctum::actingAs($this->tenant);

        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => now()->addDay()->toISOString(),
        ])->assertNotFound();

        $this->assertDatabaseCount('visits', 0);
    }

    public function test_marking_a_listing_rented_cancels_active_and_future_visits(): void
    {
        $pending = $this->requestVisit(now()->addDays(2));
        $confirmed = $this->requestVisit(now()->addDays(3));
        $this->confirmVisit($confirmed);

        Sanctum::actingAs($this->owner);
        $this->patchJson(
            "/api/v1/owner/listings/{$this->listing->id}/availability",
            ['availability_status' => 'rented'],
        )
            ->assertOk()
            ->assertJsonPath('data.availability_status', 'rented');

        foreach ([$pending, $confirmed] as $visit) {
            $this->assertDatabaseHas('visits', [
                'id' => $visit->id,
                'status' => 'cancelled',
                'cancellation_reason' => 'Le logement a été marqué comme loué et n’est plus disponible.',
            ]);
            $this->assertDatabaseHas('visit_status_histories', [
                'visit_id' => $visit->id,
                'action' => 'cancelled',
                'new_status' => 'cancelled',
            ]);
            $this->assertDatabaseHas('notifications', [
                'user_id' => $this->tenant->id,
                'target_type' => 'visit',
                'target_id' => (string) $visit->id,
                'title' => 'Visite annulée',
            ]);
        }
    }

    public function test_owner_can_filter_visits_by_listing(): void
    {
        $this->requestVisit(now()->addDays(2));
        $otherListing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement de Katindo',
            'property_type' => 'apartment',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible pour visite.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $otherListing->id,
            'requested_for' => now()->addDays(3)->toISOString(),
        ])->assertCreated();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits?listing_id='.$this->listing->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.title', 'Maison de test');
    }

    public function test_tenant_cannot_create_duplicate_active_requests_for_the_same_listing(): void
    {
        $requestedFor = now()->addDays(2);
        $this->requestVisit($requestedFor);

        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $requestedFor->toISOString(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('requested_for');

        $this->assertDatabaseCount('visits', 1);
    }

    public function test_stale_pending_request_expires_after_owner_response_window(): void
    {
        $visit = $this->requestVisit(now()->addDays(2));
        DB::table('visits')->where('id', $visit->id)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('visits:expire')->assertExitCode(0);

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visit->id,
            'action' => 'expired',
            'new_status' => 'expired',
            'changed_by' => null,
        ]);
    }

    public function test_stale_tenant_confirmation_expires_after_proposal_response_window(): void
    {
        $visit = $this->requestVisit(now()->addDays(2));
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/accept")->assertOk();

        DB::table('visits')->where('id', $visit->id)->update([
            'updated_at' => now()->subHours(25),
        ]);

        $this->artisan('visits:expire')->assertExitCode(0);

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'expired',
        ]);
    }

    public function test_expired_reschedule_proposal_restores_the_previous_confirmed_appointment(): void
    {
        $initialTime = now()->addDays(2)->setTime(10, 0);
        $visit = $this->requestVisit($initialTime);
        $this->confirmVisit($visit);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => now()->addDays(3)->setTime(15, 0)->toISOString(),
        ])->assertOk();

        DB::table('visits')->where('id', $visit->id)->update([
            'updated_at' => now()->subHours(25),
        ]);

        $this->artisan('visits:expire')->assertExitCode(0);

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'confirmed',
            'scheduled_at' => $initialTime->toDateTimeString(),
            'proposed_for' => null,
            'proposed_by' => null,
        ]);
        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visit->id,
            'action' => 'proposal_expired',
            'old_status' => 'reschedule_pending',
            'new_status' => 'confirmed',
        ]);
    }

    public function test_owner_visit_index_returns_global_summary_and_pagination_metadata(): void
    {
        $this->requestVisit(now()->addDays(2));
        $this->requestVisit(now()->addDays(3));
        $this->requestVisit(now()->addDays(4));

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits?per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.has_more', true)
            ->assertJsonPath('summary.pending_action', 3)
            ->assertJsonPath('summary.in_progress', 3)
            ->assertJsonPath('summary.confirmed', 0);
    }

    public function test_visit_resource_exposes_the_active_proposal_and_private_contact_only_to_the_counterparty(): void
    {
        $initialTime = now()->addDays(2)->setTime(10, 0);
        $visit = $this->requestVisit($initialTime);
        $newTime = now()->addDays(3)->setTime(15, 0);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/accept")->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/confirm")->assertOk();

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $newTime->toISOString(),
            'reason' => 'Le logement sera accessible à cette heure.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'reschedule_pending')
            ->assertJsonPath('data.active_scheduled_at', $newTime->toISOString())
            ->assertJsonPath('data.scheduled_at', $initialTime->toISOString())
            ->assertJsonPath('data.proposed_by_name', 'Jean Kambale')
            ->assertJsonPath('data.tenant.phone', '+243810000002')
            ->assertJsonPath('data.owner.phone', null);

        Sanctum::actingAs($this->tenant);
        $this->getJson("/api/v1/me/visits/{$visit->id}")
            ->assertOk()
            ->assertJsonPath('data.next_action_by', 'tenant')
            ->assertJsonPath('data.owner.phone', '+243810000001')
            ->assertJsonPath('data.tenant.phone', null);
    }

    public function test_tenant_can_decline_an_owner_proposal_and_return_the_request_to_owner_action(): void
    {
        $visit = $this->requestVisit(now()->addDays(2)->setTime(10, 0));
        $proposedFor = now()->addDays(3)->setTime(14, 0);

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/propose-time", [
            'proposed_for' => $proposedFor->toISOString(),
        ])->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $proposedFor->toISOString(),
        ])->assertOk()
            ->assertJsonPath('data.next_action_by', 'tenant');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/decline-proposal", [
            'reason' => 'Je ne suis pas disponible à cette heure.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.next_action_by', 'owner')
            ->assertJsonPath('data.proposed_for', null);

        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visit->id,
            'action' => 'proposal_declined',
            'new_status' => 'pending',
        ]);
    }

    public function test_declining_a_reschedule_restores_the_previous_confirmed_appointment(): void
    {
        $initialTime = now()->addDays(2)->setTime(10, 0);
        $visit = $this->requestVisit($initialTime);
        $newTime = now()->addDays(3)->setTime(15, 0);

        $this->confirmVisit($visit);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $newTime->toISOString(),
        ])->assertOk()
            ->assertJsonPath('data.active_scheduled_at', $newTime->toISOString());

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/decline-proposal")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $initialTime->toISOString())
            ->assertJsonPath('data.active_scheduled_at', $initialTime->toISOString())
            ->assertJsonPath('data.proposed_for', null);
    }

    public function test_action_required_category_and_summary_follow_the_current_participant(): void
    {
        $visit = $this->requestVisit(now()->addDays(2));
        $proposal = now()->addDays(3);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $proposal->toISOString(),
        ])->assertOk();

        $this->getJson('/api/v1/owner/visits?category=action_required')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.reschedule_action', 0);

        Sanctum::actingAs($this->tenant);
        $this->getJson('/api/v1/me/visits?category=action_required')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.reschedule_action', 1);
    }

    private function requestVisit(Carbon $requestedFor): Visit
    {
        Sanctum::actingAs($this->tenant);
        $response = $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $requestedFor->toISOString(),
        ])->assertCreated();

        return Visit::findOrFail($response->json('data.id'));
    }

    private function confirmVisit(Visit $visit): void
    {
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/accept")->assertOk();
        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/confirm")->assertOk();
    }
}
