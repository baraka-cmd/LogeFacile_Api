<?php

namespace Tests\Feature;

use App\Models\Admin\Setting;
use App\Models\Admin\SettingHistory;
use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Services\ListingService;
use App\Services\VisitService;
use App\Support\PlatformSettingRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSettingsCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $baseRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'is_active' => true, 'level' => 80, 'is_system' => true],
        );
        $settingsRole = Role::firstOrCreate(
            ['name' => 'admin_settings_phase13'],
            ['display_name' => 'Gestionnaire des paramètres', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );

        $permissionNames = [
            'admin.settings.view',
            'admin.settings.history.view',
            'admin.settings.real_estate.update',
            'admin.visits.view',
        ];
        $permissionIds = Permission::query()->whereIn('name', $permissionNames)->pluck('id');
        $settingsRole->permissions()->sync($permissionIds);

        $this->staff = User::factory()->create(['is_active' => true]);
        $this->staff->roles()->attach([$baseRole->id, $settingsRole->id]);
    }

    private function setting(string $key, string $value, string $group, string $type = 'string', bool $public = false): Setting
    {
        $setting = Setting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'description' => 'Paramètre de test.',
                'is_public' => $public,
                'is_active' => true,
            ],
        );
        Cache::forget('setting_'.$key);

        return $setting;
    }

    public function test_registry_exposes_only_logefacile_settings_and_includes_domain_metadata(): void
    {
        $this->setting('real_estate.max_listing_images', '8', 'real_estate', 'integer', true);
        $this->setting('free_shipping_threshold', '50000', 'shipping');

        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/settings')
            ->assertOk()
            ->assertJsonFragment([
                'key' => 'real_estate.max_listing_images',
                'domain' => 'real_estate',
                'editable' => true,
                'permission' => 'admin.settings.real_estate.update',
            ])
            ->assertJsonMissing(['key' => 'free_shipping_threshold']);
    }

    public function test_setting_update_is_typed_audited_and_uses_optimistic_concurrency(): void
    {
        $setting = $this->setting('real_estate.max_listing_images', '8', 'real_estate', 'integer', true);
        Sanctum::actingAs($this->staff);

        $this->putJson('/api/v1/admin/settings/real_estate.max_listing_images', [
            'value' => 10,
            'reason' => 'Ajustement opérationnel des annonces.',
            'expected_updated_at' => $setting->updated_at->toIso8601String(),
        ])
            ->assertOk()
            ->assertJsonPath('data.setting.value', '10')
            ->assertJsonPath('data.setting.domain', 'real_estate')
            ->assertJsonPath('data.setting.version', 2);

        $this->assertDatabaseHas('settings', [
            'key' => 'real_estate.max_listing_images',
            'value' => '10',
        ]);
        $this->assertDatabaseHas('setting_history', [
            'setting_key' => 'real_estate.max_listing_images',
            'old_value' => '8',
            'new_value' => '10',
            'reason' => 'Ajustement opérationnel des annonces.',
            'changed_by' => $this->staff->id,
        ]);

        $staleTimestamp = $setting->updated_at->toIso8601String();
        $this->putJson('/api/v1/admin/settings/real_estate.max_listing_images', [
            'value' => 11,
            'expected_updated_at' => $staleTimestamp,
            'expected_version' => 1,
        ])->assertStatus(409);

        $this->assertDatabaseHas('settings', [
            'key' => 'real_estate.max_listing_images',
            'value' => '10',
            'version' => 2,
        ]);
        $this->assertSame(10, Setting::get('real_estate.max_listing_images'));
    }

    public function test_domain_permission_does_not_grant_access_to_another_settings_domain(): void
    {
        $this->setting('site_name', 'LogeFacile', 'general');
        Sanctum::actingAs($this->staff);

        $this->putJson('/api/v1/admin/settings/site_name', [
            'value' => 'Nouveau nom',
        ])->assertForbidden();

        $this->assertDatabaseHas('settings', [
            'key' => 'site_name',
            'value' => 'LogeFacile',
        ]);
    }

    public function test_invalid_setting_value_is_rejected_without_changing_the_stored_value(): void
    {
        $this->setting('real_estate.max_listing_images', '8', 'real_estate', 'integer');
        Sanctum::actingAs($this->staff);

        $this->putJson('/api/v1/admin/settings/real_estate.max_listing_images', [
            'value' => 99,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('settings', [
            'key' => 'real_estate.max_listing_images',
            'value' => '8',
        ]);
        $this->assertDatabaseMissing('setting_history', [
            'setting_key' => 'real_estate.max_listing_images',
            'new_value' => '99',
        ]);
    }

    public function test_public_about_response_does_not_expose_unknown_or_private_settings(): void
    {
        $this->setting('site_name', 'LogeFacile', 'general', 'string', true);
        $this->setting('api_secret', 'do-not-expose', 'security', 'string', true);
        $this->setting('real_estate.allowed_currencies', json_encode(['USD', 'CDF']), 'real_estate', 'json', true);
        $this->setting('maintenance_message', 'Une maintenance est prévue ce soir.', 'communication', 'string', true);

        $this->getJson('/api/v1/app/about')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, public')
            ->assertJsonPath('data.name', 'LogeFacile')
            ->assertJsonPath('data.real_estate.allowed_currencies.0', 'USD')
            ->assertJsonPath('data.maintenance_message', 'Une maintenance est prévue ce soir.')
            ->assertJsonMissing(['api_secret' => 'do-not-expose'])
            ->assertDontSee('do-not-expose');
    }

    public function test_visit_validity_is_snapshotted_for_new_requests_only(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);

        OwnerVerificationCase::create([
            'owner_id' => $owner->id,
            'reference' => 'OV-TEST-' . $owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);

        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);

        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison disponible',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible pour les visites.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);

        $this->setting('real_estate.visit_request_validity_hours', '48', 'real_estate', 'integer');
        $visits = app(VisitService::class);
        $first = $visits->request($tenant, [
            'listing_id' => $listing->id,
            'requested_for' => now()->addDays(2)->setTime(10, 0),
        ]);

        $firstExpiry = $first->expires_at;
        $setting = Setting::query()->where('key', 'real_estate.visit_request_validity_hours')->firstOrFail();
        $setting->update(['value' => '72']);
        Cache::forget('setting_real_estate.visit_request_validity_hours');

        $second = $visits->request($tenant, [
            'listing_id' => $listing->id,
            'requested_for' => now()->addDays(3)->setTime(10, 0),
        ]);

        $this->assertSame($firstExpiry->toDateTimeString(), $first->fresh()->expires_at->toDateTimeString());
        $this->assertEquals(48, (int) $first->created_at->diffInHours($first->expires_at));
        $this->assertEquals(72, (int) $second->created_at->diffInHours($second->expires_at));
    }
    public function test_configured_photo_limit_is_enforced_by_the_listing_service(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);

        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Appartement disponible',
            'property_type' => 'apartment',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible pour la location.',
            'status' => 'draft',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);
        $listing->images()->create([
            'position' => 0,
            'image_path' => 'listings/'.$listing->id.'/existing.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'width' => 300,
            'height' => 200,
        ]);
        $this->setting('real_estate.max_listing_images', '1', 'real_estate', 'integer');

        try {
            app(ListingService::class)->addPhoto(
                $listing,
                UploadedFile::fake()->create('extra.jpg', 20, 'image/jpeg'),
            );
            $this->fail('La limite configurée aurait dû refuser la deuxième photo.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('photo', $exception->errors());
        }

        $this->assertDatabaseCount('annonce_images', 1);
    }

    public function test_activation_history_does_not_corrupt_the_setting_value(): void
    {
        $generalRole = Role::firstOrCreate(
            ['name' => 'admin_settings_general_phase13'],
            ['display_name' => 'Gestionnaire général', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $generalPermission = Permission::where('name', 'admin.settings.general.update')->firstOrFail();
        $generalRole->permissions()->sync([$generalPermission->id]);
        $this->staff->roles()->attach($generalRole);

        $this->setting('site_name', 'LogeFacile', 'general');
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/v1/admin/settings/site_name/deactivate', [
            'expected_version' => 1,
            'reason' => 'Désactivation temporaire.',
        ])->assertOk();
        $this->postJson('/api/v1/admin/settings/site_name/activate', [
            'expected_version' => 2,
            'reason' => 'Réactivation après vérification.',
        ])->assertOk();

        Cache::forget('setting_site_name');
        $this->assertSame('LogeFacile', Setting::get('site_name'));
        $this->assertDatabaseHas('setting_history', [
            'setting_key' => 'site_name',
            'change_type' => 'activation',
            'new_value' => 'true',
            'reason' => 'Réactivation après vérification.',
        ]);
    }

    public function test_logo_upload_uses_server_generated_storage_path_and_audit_history(): void
    {
        $generalRole = Role::firstOrCreate(
            ['name' => 'admin_settings_logo_phase13'],
            ['display_name' => 'Gestionnaire du logo', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $generalPermission = Permission::where('name', 'admin.settings.general.update')->firstOrFail();
        $generalRole->permissions()->sync([$generalPermission->id]);
        $this->staff->roles()->attach($generalRole);

        $this->setting('site_logo', '', 'general', 'file', true);
        Storage::fake('public');
        Sanctum::actingAs($this->staff);

        $response = $this->postJson('/api/v1/admin/settings/logo', [
            'logo' => UploadedFile::fake()->image('platform-logo.png', 256, 256),
            'reason' => 'Mise à jour de l’identité visuelle.',
            'expected_version' => 1,
        ])->assertOk();

        $path = $response->json('data.setting.value');
        $this->assertStringStartsWith('platform/branding/logo-', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('setting_history', [
            'setting_key' => 'site_logo',
            'reason' => 'Mise à jour de l’identité visuelle.',
            'change_type' => 'value',
        ]);
    }

    public function test_listing_service_rejects_a_currency_disabled_by_the_platform(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);
        $this->setting('real_estate.allowed_currencies', json_encode(['USD']), 'real_estate', 'json');

        try {
            app(ListingService::class)->create([
                'title' => 'Logement test',
                'currency' => 'CDF',
            ], $owner->id);
            $this->fail('La devise désactivée aurait dû être refusée.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $this->assertFalse(Listing::query()
            ->where('owner_id', $owner->id)
            ->where('currency', 'CDF')
            ->exists());
    }

    public function test_visit_response_target_changes_supervision_metric_without_expiring_the_visit(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);

        OwnerVerificationCase::create([
            'owner_id' => $owner->id,
            'reference' => 'OV-TEST-' . $owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);
        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);

        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Logement de suivi',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 220,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement utilisé pour vérifier les indicateurs.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);

        $this->setting('real_estate.visit_request_validity_hours', '48', 'real_estate', 'integer');
        $this->setting('real_estate.visit_response_target_hours', '24', 'real_estate', 'integer');
        $visit = app(VisitService::class)->request($tenant, [
            'listing_id' => $listing->id,
            'requested_for' => now()->addDays(2)->setTime(11, 0),
        ]);
        $visit->forceFill([
            'created_at' => now()->subHours(25),
            'updated_at' => now()->subHours(25),
            'expires_at' => now()->addHours(23),
        ])->save();

        Sanctum::actingAs($this->staff);
        $stats = $this->getJson('/api/v1/admin/visits/stats')->assertOk()->json('data');
        $this->assertSame(24, $stats['response_target_hours']);
        $this->assertSame(1, $stats['pending_response_overdue']);

        $target = Setting::query()->where('key', 'real_estate.visit_response_target_hours')->firstOrFail();
        $target->update(['value' => '30']);
        Cache::forget('setting_real_estate.visit_response_target_hours');

        $updatedStats = $this->getJson('/api/v1/admin/visits/stats')->assertOk()->json('data');
        $this->assertSame(0, $updatedStats['pending_response_overdue']);
        $this->assertSame('pending', $visit->fresh()->status);
        $this->assertTrue($visit->fresh()->expires_at->isFuture());
    }

    public function test_existing_listing_keeps_its_historical_currency_when_that_currency_is_disabled(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);
        $this->setting('real_estate.allowed_currencies', json_encode(['USD']), 'real_estate', 'json');

        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Annonce historique',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'CDF',
            'bedrooms' => 3,
            'description' => 'Annonce déjà enregistrée avant la désactivation de la devise.',
            'status' => 'draft',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);

        $updated = app(ListingService::class)->update($listing, [
            'title' => 'Annonce historique modifiée',
            'currency' => 'CDF',
        ]);

        $this->assertSame('CDF', $updated->currency);
        $this->assertSame('Annonce historique modifiée', $updated->title);
    }

    public function test_group_update_rejects_scheduled_changes_without_a_server_error(): void
    {
        $setting = $this->setting('real_estate.max_listing_images', '8', 'real_estate', 'integer');
        Sanctum::actingAs($this->staff);

        $this->putJson('/api/v1/admin/settings/group/real_estate', [
            'settings' => [[
                'key' => 'real_estate.max_listing_images',
                'value' => 10,
                'effective_at' => now()->addDay()->toIso8601String(),
            ]],
        ])->assertUnprocessable()
          ->assertJsonValidationErrors(['settings']);

        $this->assertDatabaseHas('settings', [
            'key' => 'real_estate.max_listing_images',
            'value' => '8',
        ]);
        $this->assertDatabaseMissing('setting_history', [
            'setting_key' => 'real_estate.max_listing_images',
            'new_value' => '10',
        ]);
    }

    public function test_about_features_accepts_the_existing_structured_seed_schema_and_rejects_markup(): void
    {
        $setting = new Setting([
            'key' => 'about_features',
            'type' => 'json',
        ]);

        PlatformSettingRegistry::validate($setting, [[
            'key' => 'search',
            'title' => 'Recherche de logements',
            'description' => 'Trouver des annonces selon vos critères.',
            'icon' => 'search',
        ]]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        PlatformSettingRegistry::validate($setting, [[
            'key' => 'search',
            'title' => '<script>alert(1)</script>',
            'description' => 'Texte de présentation.',
            'icon' => 'search',
        ]]);
    }

    public function test_setting_update_requires_a_concurrency_token(): void
    {
        $this->setting('real_estate.max_listing_images', '8', 'real_estate', 'integer');
        Sanctum::actingAs($this->staff);

        $this->putJson('/api/v1/admin/settings/real_estate.max_listing_images', [
            'value' => 9,
            'reason' => 'Test sans version.',
        ])->assertUnprocessable()
          ->assertJsonValidationErrors(['expected_version']);

        $this->assertDatabaseHas('settings', [
            'key' => 'real_estate.max_listing_images',
            'value' => '8',
        ]);
    }

    public function test_official_phone_numbers_are_normalized_before_storage(): void
    {
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'is_active' => true, 'level' => 100, 'is_system' => true],
        );
        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach($adminRole);
        $this->setting('whatsapp_number', '', 'communication');
        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/admin/settings/whatsapp_number', [
            'value' => '+243 991-234-567',
            'expected_version' => 1,
            'reason' => 'Normalisation du contact officiel.',
        ])->assertOk()
          ->assertJsonPath('data.setting.value', '+243991234567');

        $this->assertDatabaseHas('settings', [
            'key' => 'whatsapp_number',
            'value' => '+243991234567',
        ]);
    }

    public function test_activation_requires_a_concurrency_token(): void
    {
        $generalRole = Role::firstOrCreate(
            ['name' => 'admin_settings_general_phase13'],
            ['display_name' => 'Gestionnaire général', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $generalPermission = Permission::where('name', 'admin.settings.general.update')->firstOrFail();
        $generalRole->permissions()->sync([$generalPermission->id]);
        $this->staff->roles()->attach($generalRole);
        $this->setting('site_name', 'LogeFacile', 'general');
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/v1/admin/settings/site_name/deactivate')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expected_version']);

        $this->assertDatabaseHas('settings', [
            'key' => 'site_name',
            'is_active' => true,
        ]);
    }

}
