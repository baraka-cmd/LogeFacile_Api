<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Role;
use App\Models\User\Permission;
use App\Support\AdminPermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPermissionCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_permission_referenced_by_the_admin_panel_middleware_is_registered(): void
    {
        $source = file_get_contents(app_path('Http/Middleware/CheckAdminPanelAccess.php'));
        preg_match_all("/'((?:admin\\.)[^']+|moderate-review)'/", $source, $matches);

        $referenced = array_values(array_unique($matches[1]));
        $unknown = array_values(array_diff($referenced, array_keys(AdminPermissionCatalog::all())));

        $this->assertSame([], $unknown, 'Le middleware référence des permissions absentes du catalogue.');
    }

    public function test_roles_and_permissions_seeder_persists_every_catalog_entry(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $stored = \App\Models\User\Permission::query()
            ->whereIn('name', array_keys(AdminPermissionCatalog::all()))
            ->pluck('name')
            ->all();

        $missing = array_values(array_diff(
            array_keys(AdminPermissionCatalog::all()),
            $stored,
        ));

        $this->assertSame([], $missing, 'Le seeder ne crée pas toutes les permissions du catalogue.');
    }

    public function test_assignable_permissions_are_a_subset_of_the_known_catalogue(): void
    {
        $all = AdminPermissionCatalog::all();
        $assignable = AdminPermissionCatalog::assignableNames();

        $this->assertSame([], array_values(array_diff($assignable, array_keys($all))));
        $this->assertContains('admin.listings.view', $assignable);
        $this->assertContains('admin.listings.manage', $assignable);
        $this->assertContains('admin.banners.view', $assignable);
        $this->assertContains('admin.banners.manage', $assignable);
        $this->assertNotContains('admin.users.manage_roles', $assignable);
        $this->assertNotContains('admin.users.manage_permissions', $assignable);
        $this->assertNotContains('admin.users.delete', $assignable);
        $this->assertSame('high', $all['admin.listings.manage']['sensitivity']);
        $this->assertSame('high', $all['admin.settings.update']['sensitivity']);
        $this->assertSame('critical', $all['admin.kyc.view_sensitive']['sensitivity']);
    }

    public function test_unknown_permission_is_denied_even_to_an_administrator(): void
    {
        Route::middleware(['auth:sanctum', 'admin.permission:admin.permission.does_not_exist'])
            ->get('/_tests/admin-unknown-permission', fn () => response()->json(['success' => true]));

        Sanctum::actingAs($this->createAdmin());

        $this->getJson('/_tests/admin-unknown-permission')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_inactive_administrator_is_denied_by_the_permission_middleware(): void
    {
        Route::middleware(['auth:sanctum', 'admin.permission:admin.users.view'])
            ->get('/_tests/admin-inactive-account', fn () => response()->json(['success' => true]));

        Sanctum::actingAs($this->createAdmin([
            'is_active' => false,
            'account_status' => 'suspended',
        ]));

        $this->getJson('/_tests/admin-inactive-account')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_owner_and_tenant_cannot_enter_admin_panel_even_if_permission_is_attached(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.listings.view'],
            [
            'display_name' => 'Consulter les annonces immobilières',
            'group' => 'listings',
            'action' => 'read',
            'is_active' => true,
            'is_system' => true,
        ]);

        foreach (['owner', 'tenant'] as $roleName) {
            $role = Role::firstOrCreate(
                ['name' => $roleName],
                [
                'display_name' => ucfirst($roleName),
                'is_active' => true,
                'is_system' => true,
            ]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);

            $user = User::factory()->create();
            $user->roles()->attach($role->id);
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/admin/annonces')->assertForbidden();
        }
    }

    public function test_access_editor_returns_catalog_metadata_and_rejects_non_assignable_permissions(): void
    {
        Permission::firstOrCreate(
            ['name' => 'admin.listings.view'],
            [
                'display_name' => 'Consulter les annonces immobilières',
                'group' => 'listings',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ],
        );

        Sanctum::actingAs($this->createAdmin());

        $this->getJson('/api/v1/admin/access/permissions')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'admin.listings.view',
                'assignable' => true,
                'legacy' => false,
            ]);

        $this->putJson('/api/v1/admin/access/staff-role/permissions', [
            'permission_names' => ['admin.users.manage_permissions'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('permission_names.0');
    }

    private function createAdmin(array $attributes = []): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrateur',
                'level' => 100,
                'is_active' => true,
                'is_system' => true,
            ],
        );

        $admin = User::create(array_merge([
            'name' => 'Administrateur de test',
            'email' => uniqid('admin-catalog-', true) . '@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ], $attributes));

        $admin->roles()->attach($role->id);

        return $admin;
    }
}
