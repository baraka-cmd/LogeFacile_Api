<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminLogeFacileTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_and_moderation_use_logefacile_rules(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);

        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $tenant = User::factory()->create();
        $tenant->roles()->attach($tenantRole);

        $visible = $this->createListing($owner, 'published', 'available', 'normal');
        $this->createListing($owner, 'published', 'rented', 'normal');
        $this->createListing($owner, 'published', 'available', 'removed');

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.total_utilisateurs', 3)
            ->assertJsonPath('data.statistics.total_proprietaires', 1)
            ->assertJsonPath('data.statistics.total_locataires', 1)
            ->assertJsonPath('data.statistics.total_annonces', 3)
            ->assertJsonPath('data.statistics.annonces_publiees', 2)
            ->assertJsonPath('data.statistics.logements_disponibles', 1)
            ->assertJsonPath('data.statistics.logements_loues', 1)
            ->assertJsonPath('data.statistics.annonces_retirees', 1);

        $this->getJson('/api/v1/admin/annonces?search=jardin')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/admin/annonces?search=Villa')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->patchJson("/api/v1/admin/annonces/{$visible->id}/moderation", [
            'moderation_status' => 'removed',
            'reason' => 'Annonce non conforme aux règles de publication.',
        ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'removed')
            ->assertJsonPath('data.moderation_reason', 'Annonce non conforme aux règles de publication.');

        $this->assertDatabaseHas('annonces', [
            'id' => $visible->id,
            'moderation_status' => 'removed',
            'moderated_by' => $admin->id,
        ]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/v1/annonces/{$visible->id}")
            ->assertNotFound();
    }

    public function test_custom_staff_role_can_read_listings_but_not_dashboard_or_moderate_them(): void
    {
        $staffRole = Role::create([
            'name' => 'admin_custom_property_moderator',
            'display_name' => 'Modérateur immobilier',
            'is_active' => true,
        ]);
        $staffBaseRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'is_active' => true,
                'level' => 80,
                'is_system' => true,
            ]
        );
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $listingPermission = Permission::create([
            'name' => 'admin.listings.view',
            'display_name' => 'Consulter les annonces immobilières',
            'group' => 'listings',
            'action' => 'read',
            'is_active' => true,
        ]);
        $staffRole->permissions()->attach($listingPermission->id);

        $staff = User::factory()->create();
        $staff->roles()->attach([$staffBaseRole->id, $staffRole->id]);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/annonces')
            ->assertOk()
            ->assertJsonFragment(['id' => $listing->id]);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'moderation_status' => 'removed',
            'reason' => 'Motif de test pour refus de permission.',
        ])->assertForbidden();

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'moderation_status' => 'normal',
        ]);

        $unassigned = User::factory()->create();
        $unassigned->roles()->attach($staffRole->id);
        Sanctum::actingAs($unassigned);
        $this->getJson('/api/v1/admin/annonces')->assertForbidden();
    }

    public function test_dashboard_read_permission_is_independent_from_listing_read_permission(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $dashboardPermission = Permission::firstOrCreate(
            ['name' => 'admin.dashboard.view'],
            [
                'display_name' => 'Consulter le tableau de bord LogeFacile',
                'group' => 'dashboard',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole->permissions()->sync([$dashboardPermission->id]);
        $staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $staff->roles()->attach($staffRole);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->getJson('/api/v1/admin/annonces')->assertForbidden();
    }

    public function test_dashboard_accepts_a_valid_custom_period_and_rejects_invalid_ranges(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $pendingOwner = User::factory()->create();
        $pendingOwner->roles()->attach($ownerRole);
        OwnerVerificationCase::create([
            'owner_id' => $pendingOwner->id,
            'reference' => 'OV-PENDING-TEST',
            'status' => 'under_review',
        ]);
        $verifiedOwner = User::factory()->create();
        $verifiedOwner->roles()->attach($ownerRole);
        OwnerVerificationCase::create([
            'owner_id' => $verifiedOwner->id,
            'reference' => 'OV-VERIFIED-TEST',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);
        Sanctum::actingAs($admin);

        $from = now()->subDays(18)->toDateString();
        $to = now()->toDateString();
        $this->getJson("/api/v1/admin/dashboard?period=custom&from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('data.period.key', 'custom')
            ->assertJsonPath('data.period.timezone', config('app.timezone'))
            ->assertJsonPath('data.attention.owners_pending_verification', 1)
            ->assertJsonPath('data.attention.owners_verified', 1)
            ->assertJsonStructure([
                'data' => [
                    'statistics' => ['total_utilisateurs', 'annonces_publiees'],
                    'charts' => ['inscriptions', 'publications_annonces'],
                    'recent_activity' => ['data', 'pagination'],
                    'permissions',
                    'unavailable_metrics',
                ],
            ]);

        $this->getJson("/api/v1/admin/dashboard?period=custom&from={$to}&to={$from}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/v1/admin/dashboard?period=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period');
    }

    private function createListing(
        User $owner,
        string $status,
        string $availability,
        string $moderation,
    ): Listing {
        return Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Annonce de test',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce immobilière de test avec jardin.',
            'status' => $status,
            'availability_status' => $availability,
            'moderation_status' => $moderation,
        ]);
    }
}
