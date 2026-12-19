<?php

namespace Tests\Feature;

use App\Models\Listing;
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
        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            [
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

    public function test_staff_with_listing_moderation_permission_can_moderate_without_admin_role(): void
    {
        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            [
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
            'display_name' => 'Personnel administratif',
            'is_active' => true,
            'is_system' => true,
        ]);
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.listings.manage'],
            [
            'display_name' => 'Modérer les annonces immobilières',
            'group' => 'listings',
            'action' => 'manage',
            'is_active' => true,
            'is_system' => true,
        ]);
        $staffRole->permissions()->syncWithoutDetaching([$permission->id]);

        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $staff = User::factory()->create();
        $staff->roles()->attach($staffRole);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        Sanctum::actingAs($staff);

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'moderation_status' => 'removed',
            'reason' => 'Annonce signalée et vérifiée.',
        ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'removed');

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'moderation_status' => 'removed',
            'moderated_by' => $staff->id,
        ]);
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
