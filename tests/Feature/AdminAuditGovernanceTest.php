<?php

namespace Tests\Feature;

use App\Models\Admin\AdminLog;
use App\Models\Admin\Setting;
use App\Models\Seller\SellerKycDocument;
use App\Models\Seller\SellerKycSubmission;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAuditGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_audit_filters_and_detail_expose_safe_governance_context(): void
    {
        $admin = $this->createAdmin();
        $log = AdminLog::create([
            'user_id' => $admin->id,
            'action' => 'moderate_listing',
            'module' => 'listings',
            'description' => 'Modération d’une annonce immobilière.',
            'target_type' => 'App\\Models\\Listing',
            'target_id' => '428',
            'reason' => 'Annonce non conforme.',
            'old_data' => ['status' => 'published', 'identity_number' => 'ID-SECRET'],
            'new_data' => ['status' => 'removed', 'access_token' => 'TOKEN-SECRET'],
            'is_successful' => true,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/audit/logs?module=listings&target_id=428&user_id=' . $admin->id)
            ->assertOk()
            ->assertJsonPath('data.data.0.reason', 'Annonce non conforme.')
            ->assertJsonPath('data.data.0.actor', $admin->name)
            ->assertJsonPath('data.data.0.old_data.identity_number', '[masqué]')
            ->assertJsonPath('data.data.0.new_data.access_token', '[masqué]');

        $this->getJson('/api/v1/admin/audit/logs/' . $log->id)
            ->assertOk()
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.actor_role', 'admin')
            ->assertJsonPath('data.correlation_id', $log->fresh()->correlation_id);
    }

    public function test_admin_log_model_snapshots_actor_and_redacts_sensitive_values_before_storage(): void
    {
        $admin = $this->createAdmin();
        $log = AdminLog::create([
            'user_id' => $admin->id,
            'action' => 'update_user',
            'module' => 'users',
            'description' => 'Modification d’un compte.',
            'new_data' => [
                'account_status' => 'deactivated',
                'password' => 'plain-secret',
                'email' => 'private@example.test',
            ],
        ])->fresh();

        $this->assertSame($admin->name, $log->actor_name_snapshot);
        $this->assertSame('admin', $log->actor_role_snapshot);
        $this->assertNotEmpty($log->correlation_id);
        $this->assertSame('[masqué]', $log->new_data['password']);
        $this->assertSame('[masqué]', $log->new_data['email']);
        $this->assertSame('deactivated', $log->new_data['account_status']);
    }

    public function test_audit_and_security_records_are_append_only_through_eloquent(): void
    {
        $admin = $this->createAdmin();
        $log = AdminLog::create([
            'user_id' => $admin->id,
            'action' => 'phase_15_append_only_test',
            'module' => 'audit',
            'description' => 'Journal append-only.',
        ]);
        $event = \App\Models\Admin\SecurityEvent::create([
            'user_id' => $admin->id,
            'event_type' => 'phase_15_append_only_test',
            'severity' => 'info',
            'description' => 'Événement append-only.',
        ]);

        foreach ([
            fn () => $log->update(['description' => 'Tentative de modification.']),
            fn () => $log->delete(),
            fn () => $event->update(['description' => 'Tentative de modification.']),
            fn () => $event->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Un enregistrement d’audit ne doit pas être modifiable ou supprimable.');
            } catch (\LogicException) {
                // Les journaux et événements sont conservés en ajout uniquement.
            }
        }
    }

    public function test_non_admin_staff_cannot_read_audit_details_without_audit_permission(): void
    {
        $admin = $this->createAdmin();
        $log = AdminLog::create([
            'user_id' => $admin->id,
            'action' => 'test_event',
            'module' => 'users',
            'description' => 'Événement de test.',
        ]);

        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'is_active' => true, 'is_system' => true],
        );
        $staff = User::factory()->create();
        $staff->roles()->attach($staffRole);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/audit/logs/' . $log->id)->assertForbidden();
    }

    public function test_audit_export_uses_logefacile_filename_and_escapes_formula_cells(): void
    {
        $admin = $this->createAdmin();
        AdminLog::create([
            'user_id' => $admin->id,
            'action' => '=HYPERLINK("https://example.test","open")',
            'module' => 'users',
            'description' => 'Test CSV.',
        ]);

        Sanctum::actingAs($admin);
        $response = $this->get('/api/v1/admin/audit/logs/export');

        $response->assertOk();
        $this->assertStringContainsString('logefacile-admin-audit.csv', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString("'=HYPERLINK", $response->streamedContent());
    }

    public function test_admin_staff_cannot_deactivate_another_staff_account(): void
    {
        $manager = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'is_active' => true, 'is_system' => true],
        );
        $manager->roles()->attach($staffRole);

        $permission = \App\Models\User\Permission::firstOrCreate(
            ['name' => 'admin.users.suspend'],
            ['display_name' => 'Désactiver les utilisateurs', 'group' => 'users', 'action' => 'suspend', 'is_active' => true, 'is_system' => true],
        );
        $customRole = Role::firstOrCreate(
            ['name' => 'admin_custom_user_manager'],
            ['display_name' => 'Gestion utilisateurs', 'is_active' => true, 'is_system' => false],
        );
        $customRole->permissions()->syncWithoutDetaching([$permission->id]);
        $manager->roles()->attach($customRole);

        $target = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $target->roles()->attach($staffRole);

        Sanctum::actingAs($manager);
        $this->postJson('/api/v1/admin/users/' . $target->id . '/deactivate', [
            'reason' => 'Fin de mission administrative.',
        ])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }

    public function test_deactivation_revokes_existing_tokens_and_rejects_repeated_submission(): void
    {
        $admin = $this->createAdmin();
        $target = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $plainTextToken = $target->createToken('phase-15-device')->plainTextToken;

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/users/' . $target->id . '/deactivate', [
            'reason' => 'Fin de mission administrative.',
        ])->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $target->id,
            'name' => 'phase-15-device',
        ]);

        $this->postJson('/api/v1/admin/users/' . $target->id . '/deactivate', [
            'reason' => 'Nouvelle tentative de désactivation.',
        ])->assertStatus(409);

        app('auth')->forgetGuards();

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/me/preferences')
            ->assertUnauthorized();
    }

    public function test_disabled_account_attempt_is_recorded_as_a_security_event(): void
    {
        $user = User::factory()->create([
            'is_active' => false,
            'account_status' => 'deactivated',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/users')->assertForbidden();

        $this->assertDatabaseHas('security_events', [
            'user_id' => $user->id,
            'event_type' => 'admin_access_denied',
        ]);
    }

    public function test_setting_changes_use_the_central_audit_service_with_actor_and_target_context(): void
    {
        $admin = $this->createAdmin();
        $setting = Setting::query()->updateOrCreate(
            ['key' => 'site_name'],
            [
                'value' => 'Ancien nom',
                'group' => 'general',
                'type' => 'string',
                'is_public' => true,
                'is_active' => true,
            ],
        );

        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/admin/settings/site_name', [
            'value' => 'LogeFacile',
        ])->assertOk()
            ->assertJsonPath('data.setting.value', 'LogeFacile');

        $log = AdminLog::query()
            ->where('action', 'update_setting')
            ->where('target_id', (string) $setting->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('settings', $log->module);
        $this->assertSame(Setting::class, $log->target_type);
        $this->assertSame('Ancien nom', $log->old_data['value']);
        $this->assertSame('LogeFacile', $log->new_data['value']);
        $this->assertSame($admin->name, $log->actor_name_snapshot);
        $this->assertSame('admin', $log->actor_role_snapshot);
        $this->assertNotEmpty($log->correlation_id);
    }

    public function test_kyc_claim_writes_business_history_and_central_admin_audit(): void
    {
        $admin = $this->createAdmin();
        $seller = User::factory()->create();
        $submission = SellerKycSubmission::create([
            'seller_id' => $seller->id,
            'reference' => 'KYC-PHASE15-CLAIM',
            'version' => 1,
            'identity_type' => 'national_id',
            'status' => SellerKycSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/kyc/' . $submission->id . '/claim')
            ->assertOk()
            ->assertJsonPath('data.status', SellerKycSubmission::STATUS_UNDER_REVIEW);

        $this->assertDatabaseHas('seller_kyc_reviews', [
            'submission_id' => $submission->id,
            'actor_id' => $admin->id,
            'action' => 'claimed',
            'from_status' => SellerKycSubmission::STATUS_SUBMITTED,
            'to_status' => SellerKycSubmission::STATUS_UNDER_REVIEW,
        ]);

        $audit = AdminLog::query()
            ->where('action', 'claim_kyc')
            ->where('target_id', (string) $submission->id)
            ->firstOrFail();

        $this->assertSame('kyc', $audit->module);
        $this->assertSame($admin->name, $audit->actor_name_snapshot);
        $this->assertSame('admin', $audit->actor_role_snapshot);
        $this->assertNotEmpty($audit->correlation_id);
        $this->assertSame('submitted', $audit->old_data['status']);
        $this->assertSame('under_review', $audit->new_data['status']);
        $this->assertDatabaseCount('admin_logs', 1);
    }

    public function test_kyc_document_download_is_scoped_to_its_submission_and_audited(): void
    {
        Storage::fake('local');
        $admin = $this->createAdmin();
        $firstSeller = User::factory()->create();
        $secondSeller = User::factory()->create();

        $firstSubmission = SellerKycSubmission::create([
            'seller_id' => $firstSeller->id,
            'reference' => 'KYC-PHASE15-FIRST',
            'version' => 1,
            'identity_type' => 'national_id',
            'status' => SellerKycSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
        $secondSubmission = SellerKycSubmission::create([
            'seller_id' => $secondSeller->id,
            'reference' => 'KYC-PHASE15-SECOND',
            'version' => 1,
            'identity_type' => 'national_id',
            'status' => SellerKycSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $path = 'private/kyc/second-submission.pdf';
        Storage::disk('local')->put($path, 'private identity document');
        $document = SellerKycDocument::create([
            'submission_id' => $secondSubmission->id,
            'document_type' => 'identity',
            'document_path' => $path,
            'original_name' => 'identity.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 25,
            'version' => 1,
            'uploaded_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $this->get('/api/v1/admin/kyc/' . $firstSubmission->id . '/documents/' . $document->id)
            ->assertNotFound();

        $this->get('/api/v1/admin/kyc/' . $secondSubmission->id . '/documents/' . $document->id)
            ->assertOk()
            ->assertSee('private identity document');

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $admin->id,
            'action' => 'view_kyc_document',
            'module' => 'kyc',
            'target_id' => (string) $secondSubmission->id,
        ]);
    }

    public function test_secret_settings_are_never_returned_by_administrative_read_endpoints(): void
    {
        $admin = $this->createAdmin();
        Setting::query()->updateOrCreate(
            ['key' => 'oauth_credential'],
            [
                'value' => 'TOP-SECRET-CREDENTIAL',
                'group' => 'integrations',
                'type' => 'string',
                'is_public' => false,
                'is_active' => true,
            ],
        );

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonMissing(['key' => 'oauth_credential'])
            ->assertJsonMissing(['value' => 'TOP-SECRET-CREDENTIAL']);

        $this->getJson('/api/v1/admin/settings/oauth_credential')
            ->assertNotFound();
    }

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'is_active' => true, 'is_system' => true],
        );
        $user = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role);

        return $user;
    }
}
