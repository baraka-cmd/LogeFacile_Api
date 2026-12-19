<?php

namespace Tests\Feature;

use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\OwnerVerification\OwnerVerificationEvent;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Services\OwnerVerification\OwnerVerificationMalwareScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerVerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrateur', 'is_active' => true]);

        $this->owner = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $this->owner->roles()->attach($ownerRole->id);

        $this->admin = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $this->admin->roles()->attach($adminRole->id);

        Storage::fake('local');
        $this->useScannerResult('clean');
    }

    private function useScannerResult(string $result): void
    {
        app()->instance(OwnerVerificationMalwareScanner::class, new class($result) extends OwnerVerificationMalwareScanner {
            public function __construct(private readonly string $result) {}
            public function scan(string $absolutePath): string { return $this->result; }
        });
    }

    private function createCase(string $representation = 'owner'): OwnerVerificationCase
    {
        return OwnerVerificationCase::create([
            'owner_id' => $this->owner->id,
            'reference' => 'OV-TEST-' . uniqid(),
            'representation_type' => $representation,
            'status' => 'draft',
            'identity_status' => 'pending',
            'authority_status' => 'pending',
        ]);
    }

    private function upload(
        OwnerVerificationCase $case,
        string $type,
        string $filename,
        ?int $replacesDocumentId = null,
    ): OwnerVerificationDocument {
        Sanctum::actingAs($this->owner);
        $payload = [
            'document_type' => $type,
            'document' => UploadedFile::fake()->image($filename, 640, 480),
        ];
        if ($replacesDocumentId !== null) {
            $payload['replaces_document_id'] = $replacesDocumentId;
        }
        $response = $this->post('/api/v1/owner/verification/' . $case->id . '/documents', $payload);

        $response->assertCreated();
        return OwnerVerificationDocument::findOrFail($response->json('data.id'));
    }

    public function test_owner_can_submit_and_admin_can_approve_a_real_estate_case(): void
    {
        Sanctum::actingAs($this->owner);
        $caseResponse = $this->postJson('/api/v1/owner/verification', [
            'representation_type' => 'owner',
        ])->assertCreated();

        $case = OwnerVerificationCase::findOrFail($caseResponse->json('data.id'));
        $identity = $this->upload($case, 'identity_document', 'identity.jpg');
        $authority = $this->upload($case, 'property_right_document', 'property.jpg');

        Storage::disk('local')->assertExists($identity->storage_key);
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/verification')
            ->assertOk()
            ->assertJsonMissingPath('data.documents.0.storage_key')
            ->assertJsonMissingPath('data.documents.0.storage_disk');

        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/start-review')
            ->assertOk()
            ->assertJsonPath('data.status', 'under_review');

        $this->patchJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $identity->id . '/review', [
            'review_status' => 'accepted',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $authority->id . '/review', [
            'review_status' => 'accepted',
        ])->assertOk();

        $download = $this->get('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $identity->id . '/download')
            ->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.identity_status', 'verified')
            ->assertJsonPath('data.authority_status', 'verified');

        $this->assertDatabaseHas('owner_verification_events', [
            'verification_case_id' => $case->id,
            'event_type' => 'case_approved',
            'to_status' => 'approved',
        ]);
        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $this->admin->id,
            'action' => 'owner_verification_approved',
            'module' => 'owner_verification',
            'target_id' => (string) $case->id,
        ]);
    }

    public function test_admin_can_request_reverification_without_overwriting_the_previous_approval(): void
    {
        $previous = $this->createCase();
        $previous->update([
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
            'decided_at' => now(),
        ]);

        Sanctum::actingAs($this->admin);
        $response = $this->postJson('/api/v1/admin/owner-verifications/cases/' . $previous->id . '/request-reverification', [
            'reason' => 'Un changement de situation nécessite un nouveau contrôle.',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $newCaseId = (int) $response->json('data.id');
        $this->assertNotSame($previous->id, $newCaseId);
        $this->assertDatabaseHas('owner_verification_cases', [
            'id' => $previous->id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('owner_verification_events', [
            'verification_case_id' => $previous->id,
            'event_type' => 'reverification_requested',
        ]);
        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $this->admin->id,
            'action' => 'owner_verification_reverification_requested',
            'module' => 'owner_verification',
            'target_id' => (string) $previous->id,
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/verification')
            ->assertOk()
            ->assertJsonPath('data.id', $newCaseId)
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_legacy_seller_can_submit_a_new_real_estate_verification_case(): void
    {
        $sellerRole = Role::firstOrCreate(['name' => 'seller'], ['display_name' => 'Ancien vendeur', 'is_active' => true]);
        $legacySeller = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $legacySeller->roles()->attach($sellerRole->id);

        Sanctum::actingAs($legacySeller);
        $this->postJson('/api/v1/owner/verification', [
            'representation_type' => 'owner',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('owner_verification_cases', [
            'owner_id' => $legacySeller->id,
            'status' => 'draft',
            'identity_status' => 'pending',
            'authority_status' => 'pending',
        ]);
    }

    public function test_owner_cannot_create_two_active_verification_cases(): void
    {
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification', ['representation_type' => 'owner'])
            ->assertCreated();

        $this->postJson('/api/v1/owner/verification', ['representation_type' => 'mandatary'])
            ->assertStatus(409);
    }

    public function test_upload_rejects_a_file_with_an_unapproved_detected_mime_type(): void
    {
        $case = $this->createCase();
        Sanctum::actingAs($this->owner);

        $this->post('/api/v1/owner/verification/' . $case->id . '/documents', [
            'document_type' => 'identity_document',
            'document' => UploadedFile::fake()->create('spoofed.pdf', 10, 'text/plain'),
        ])->assertUnprocessable();
    }

    public function test_mandatary_must_provide_management_authorization_not_property_title(): void
    {
        $case = $this->createCase('mandatary');
        $this->upload($case, 'identity_document', 'identity.jpg');
        $this->upload($case, 'management_authorization', 'mandate.jpg');

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');

        $this->assertDatabaseMissing('owner_verification_documents', [
            'verification_case_id' => $case->id,
            'document_type' => 'property_right_document',
        ]);
    }

    public function test_owner_cannot_access_or_change_another_owners_case(): void
    {
        $case = $this->createCase();
        $otherOwner = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $ownerRole = Role::where('name', 'owner')->firstOrFail();
        $otherOwner->roles()->attach($ownerRole->id);

        Sanctum::actingAs($otherOwner);
        $this->patchJson('/api/v1/owner/verification/' . $case->id, [
            'representation_type' => 'mandatary',
        ])->assertNotFound();
    }

    public function test_owner_can_replace_a_quarantined_file_with_a_clean_document(): void
    {
        $case = $this->createCase();
        $scanner = new class extends OwnerVerificationMalwareScanner {
            private array $results = ['infected', 'clean', 'clean'];
            public function scan(string $absolutePath): string
            {
                return array_shift($this->results) ?? 'clean';
            }
        };
        app()->instance(OwnerVerificationMalwareScanner::class, $scanner);

        $infected = $this->upload($case, 'identity_document', 'identity-infected.jpg');
        $replacement = $this->upload($case, 'identity_document', 'identity-clean.jpg', $infected->id);
        $this->upload($case, 'property_right_document', 'property-clean.jpg');

        $this->assertSame('superseded', $infected->fresh()->review_status);
        $this->assertSame('clean', $replacement->scan_status);
        $this->assertStringContainsString('quarantine', $infected->storage_key);
        $this->assertStringNotContainsString('quarantine', $replacement->storage_key);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted');
    }

    public function test_submission_fails_closed_when_antivirus_is_unavailable(): void
    {
        $case = $this->createCase();
        $this->useScannerResult('unavailable');
        $this->upload($case, 'identity_document', 'identity.jpg');
        $this->upload($case, 'property_right_document', 'property.jpg');

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')
            ->assertStatus(409);

        $this->assertDatabaseHas('owner_verification_documents', [
            'verification_case_id' => $case->id,
            'scan_status' => 'unavailable',
        ]);
        $quarantined = OwnerVerificationDocument::query()
            ->where('verification_case_id', $case->id)
            ->where('scan_status', 'unavailable')
            ->firstOrFail();
        $this->assertStringContainsString('quarantine', $quarantined->storage_key);
    }

    public function test_admin_cannot_approve_before_identity_and_authority_are_separately_verified(): void
    {
        $case = $this->createCase();
        $identity = $this->upload($case, 'identity_document', 'identity.jpg');
        $authority = $this->upload($case, 'property_right_document', 'property.jpg');

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')->assertOk();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/start-review')->assertOk();
        $this->patchJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $identity->id . '/review', [
            'review_status' => 'accepted',
        ])->assertOk();

        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/approve')
            ->assertStatus(409);
    }

    public function test_rejected_case_is_final_and_cannot_be_approved_afterward(): void
    {
        $case = $this->createCase();
        $this->upload($case, 'identity_document', 'identity.jpg');
        $this->upload($case, 'property_right_document', 'property.jpg');

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/owner/verification/' . $case->id . '/submit')->assertOk();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/start-review')->assertOk();
        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/reject', [
            'reason' => 'Le droit de proposer le logement n’a pas pu être établi.',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/approve')
            ->assertStatus(409);
    }

    public function test_consultation_agent_can_view_non_sensitive_details_but_not_unassigned_documents(): void
    {
        $staffRole = Role::firstOrCreate(['name' => 'admin_staff'], ['display_name' => 'Agent administratif', 'is_active' => true]);
        $permission = Permission::firstOrCreate([
            'name' => 'admin.owners.verification.view',
        ], [
            'display_name' => 'Consulter les dossiers immobiliers',
            'group' => 'owner_verification',
            'action' => 'read',
            'is_active' => true,
        ]);
        $staffRole->permissions()->syncWithoutDetaching([$permission->id]);

        $assignedCase = $this->createCase();
        $otherCase = $this->createCase();
        $document = $this->upload($otherCase, 'identity_document', 'private-identity.jpg');
        $staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staff->roles()->attach($staffRole->id);
        $assignedCase->update(['assigned_to' => $staff->id]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/owner-verifications/cases/' . $otherCase->id)
            ->assertOk()
            ->assertJsonPath('data.id', $otherCase->id)
            ->assertJsonPath('data.documents.0.access_available', false);
        $this->assertNull($this->getJson('/api/v1/admin/owner-verifications/cases/' . $otherCase->id)->json('data.documents.0.original_filename'));
        $this->assertNull($this->getJson('/api/v1/admin/owner-verifications/cases/' . $otherCase->id)->json('data.owner.email'));
        $this->getJson('/api/v1/admin/owner-verifications/cases/' . $otherCase->id . '/history')->assertForbidden();
    }

    public function test_document_access_requires_the_separate_sensitive_document_permission(): void
    {
        $staffRole = Role::firstOrCreate(['name' => 'admin_staff'], ['display_name' => 'Agent administratif', 'is_active' => true]);
        $permission = Permission::firstOrCreate([
            'name' => 'admin.owners.verification.view',
        ], [
            'display_name' => 'Consulter les dossiers immobiliers',
            'group' => 'owner_verification',
            'action' => 'read',
            'is_active' => true,
        ]);
        $staffRole->permissions()->syncWithoutDetaching([$permission->id]);

        $case = $this->createCase();
        $document = $this->upload($case, 'identity_document', 'identity.jpg');
        $staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staff->roles()->attach($staffRole->id);
        $case->update(['assigned_to' => $staff->id]);

        Sanctum::actingAs($staff);
        $this->get('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $document->id)
            ->assertForbidden();
    }

    public function test_document_download_requires_a_distinct_permission(): void
    {
        $staffRole = Role::firstOrCreate(['name' => 'admin_staff'], ['display_name' => 'Agent administratif', 'is_active' => true]);
        $permissions = [];
        foreach ([
            'admin.owners.verification.view' => ['Consulter les dossiers immobiliers', 'read'],
            'admin.owners.verification.documents.view' => ['Consulter les justificatifs', 'documents_view'],
        ] as $name => [$label, $action]) {
            $permission = Permission::firstOrCreate(['name' => $name], [
                'display_name' => $label,
                'group' => 'owner_verification',
                'action' => $action,
                'is_active' => true,
            ]);
            $permissions[] = $permission->id;
        }
        $staffRole->permissions()->syncWithoutDetaching($permissions);

        $case = $this->createCase();
        $document = $this->upload($case, 'identity_document', 'identity.jpg');
        $staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staff->roles()->attach($staffRole->id);
        $case->update(['assigned_to' => $staff->id]);

        Sanctum::actingAs($staff);
        $this->get('/api/v1/admin/owner-verifications/cases/' . $case->id . '/documents/' . $document->id . '/download')
            ->assertForbidden();
    }

    public function test_verification_events_cannot_be_updated_or_deleted(): void
    {
        $case = $this->createCase();
        $event = OwnerVerificationEvent::create([
            'verification_case_id' => $case->id,
            'actor_id' => $this->owner->id,
            'event_type' => 'case_created',
            'from_status' => null,
            'to_status' => 'draft',
            'created_at' => now(),
        ]);

        try {
            $event->update(['event_type' => 'rewritten']);
            $this->fail('L’historique métier ne doit pas être modifiable.');
        } catch (\LogicException) {
            $this->assertSame('case_created', $event->fresh()->event_type);
        }

        $this->assertDatabaseHas('owner_verification_events', ['id' => $event->id]);
    }
    public function test_staff_without_verification_view_permission_cannot_read_global_stats(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Agent administratif', 'is_active' => true],
        );
        $staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staff->roles()->attach($staffRole->id);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/owner-verifications/stats')
            ->assertForbidden();
    }

    public function test_inactive_staff_member_cannot_be_assigned_a_verification_case(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Agent administratif', 'is_active' => true],
        );
        $inactiveStaff = User::factory()->create([
            'is_active' => false,
            'account_status' => 'deactivated',
        ]);
        $inactiveStaff->roles()->attach($staffRole->id);

        $case = $this->createCase();
        $case->update(['status' => 'submitted']);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/owner-verifications/cases/' . $case->id . '/assign', [
            'assigned_to' => $inactiveStaff->id,
        ])->assertUnprocessable();

        $this->assertNull($case->fresh()->assigned_to);
    }

}
