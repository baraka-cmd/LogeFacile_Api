<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOwnerDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $owner;
    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $observerRole = Role::firstOrCreate(
            ['name' => 'admin_custom_owner_observer'],
            [
                'display_name' => 'Observateur propriétaires',
                'level' => 80,
                'is_active' => true,
                'is_system' => false,
            ],
        );
        $permission = Permission::where('name', 'admin.owners.view')->firstOrFail();
        $observerRole->permissions()->sync([$permission->id]);

        $this->staff = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $this->staff->roles()->attach([$staffRole->id, $observerRole->id]);

        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Propriétaire', 'is_active' => true],
        );
        $tenantRole = Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire', 'is_active' => true],
        );

        $this->owner = User::factory()->create([
            'name' => 'Propriétaire Goma',
            'email' => 'owner-directory@example.test',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $this->owner->roles()->attach($ownerRole);

        $this->tenant = User::factory()->create([
            'name' => 'Locataire Goma',
            'email' => 'tenant-directory@example.test',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $this->tenant->roles()->attach($tenantRole);

        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison de test',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce du propriétaire observé.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);
    }

    public function test_staff_with_owner_permission_can_list_and_inspect_only_owner_accounts(): void
    {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/owners?search=owner-directory')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.id', $this->owner->id)
            ->assertJsonPath('data.0.listings_count', 1);

        $this->getJson('/api/v1/admin/owners/'.$this->owner->id)
            ->assertOk()
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.listings.0.title', 'Maison de test');

        $this->getJson('/api/v1/admin/owners/'.$this->tenant->id)
            ->assertNotFound();
    }

    public function test_owner_directory_requires_both_staff_membership_and_owner_permission(): void
    {
        $staffRole = Role::where('name', 'admin_staff')->firstOrFail();
        $withoutPermission = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $withoutPermission->roles()->attach($staffRole);

        Sanctum::actingAs($withoutPermission);
        $this->getJson('/api/v1/admin/owners')->assertForbidden();

        $permissionOnly = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $observerRole = Role::where('name', 'admin_custom_owner_observer')->firstOrFail();
        $permissionOnly->roles()->attach($observerRole);

        Sanctum::actingAs($permissionOnly);
        $this->getJson('/api/v1/admin/owners')->assertForbidden();
    }
}
