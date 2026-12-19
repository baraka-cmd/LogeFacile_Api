<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckAdminPanelAccess;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\Permission;
use App\Support\AdminPermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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

    public function test_canonical_permissions_are_created_by_the_migration(): void
    {
        $expected = [
            'admin.dashboard.view',
            'admin.listing_reviews.view',
            'admin.listing_reviews.moderate',
            'admin.notifications.view',
            'admin.content.view',
            'admin.content.manage',
        ];

        $stored = Permission::query()
            ->whereIn('name', $expected)
            ->pluck('name')
            ->all();

        $this->assertEqualsCanonicalizing($expected, $stored);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('roles', 'lock_version'));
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

    public function test_last_active_administrator_and_configured_root_are_protected(): void
    {
        $actor = $this->createAdmin();
        $lastOtherAdmin = $this->createAdmin();

        Sanctum::actingAs($actor);

        $this->deleteJson("/api/v1/admin/users/{$lastOtherAdmin->id}")
            ->assertOk();
        $this->assertSoftDeleted('users', ['id' => $lastOtherAdmin->id]);

        $this->deleteJson("/api/v1/admin/users/{$actor->id}")
            ->assertUnprocessable();

        $activeAdminCount = User::query()
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->whereHas('roles', fn ($query) => $query
                ->where('name', 'admin')
                ->where('is_active', true))
            ->count();
        $this->assertSame(1, $activeAdminCount);

        $anotherAdmin = $this->createAdmin();
        $rootAdmin = $this->createAdmin();
        config(['app.admin_root_user_id' => $rootAdmin->id]);
        Sanctum::actingAs($anotherAdmin);

        $this->deleteJson("/api/v1/admin/users/{$rootAdmin->id}")
            ->assertForbidden();
        $this->assertDatabaseHas('users', [
            'id' => $rootAdmin->id,
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }

    public function test_active_admin_bypasses_known_permissions_but_not_unknown_routes(): void
    {
        $admin = $this->createAdmin();

        $this->assertSame(200, $this->runPanelCheck(
            $admin,
            '/api/v1/admin/dashboard',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $admin,
            '/api/v1/admin/unregistered-module',
        )->getStatusCode());

        $inactiveAdmin = $this->createAdmin([
            'is_active' => false,
            'account_status' => 'suspended',
        ]);
        $this->assertSame(403, $this->runPanelCheck(
            $inactiveAdmin,
            '/api/v1/admin/dashboard',
        )->getStatusCode());
    }

    public function test_dashboard_uses_canonical_permission_and_keeps_legacy_reports_fallback(): void
    {
        $canonical = $this->createStaffWithPermission('admin.dashboard.view');
        $legacy = $this->createStaffWithPermission('admin.reports.view');
        $unrelated = $this->createStaffWithPermission('admin.users.view');
        $visitsOnly = $this->createStaffWithPermission('admin.visits.view');
        $supportOnly = $this->createStaffWithPermission('admin.support.view');
        $financialOnly = $this->createStaffWithPermission('admin.reports.financial');

        $this->assertSame(200, $this->runPanelCheck($canonical, '/api/v1/admin/dashboard')->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck($legacy, '/api/v1/admin/dashboard')->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck($unrelated, '/api/v1/admin/dashboard')->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck($visitsOnly, '/api/v1/admin/dashboard')->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck($supportOnly, '/api/v1/admin/dashboard')->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck($financialOnly, '/api/v1/admin/dashboard')->getStatusCode());
    }

    public function test_content_and_notification_permissions_separate_read_from_mutation(): void
    {
        $notificationViewer = $this->createStaffWithPermission('admin.notifications.view');
        $legacyNotificationManager = $this->createStaffWithPermission('admin.notifications.manage');
        $contentViewer = $this->createStaffWithPermission('admin.content.view');
        $contentManager = $this->createStaffWithPermission('admin.content.manage');
        $legacyFaqManager = $this->createStaffWithPermission('admin.faq.manage');

        $this->assertSame(200, $this->runPanelCheck(
            $notificationViewer,
            '/api/v1/admin/notifications',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $notificationViewer,
            '/api/v1/admin/notifications',
            'POST',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $legacyNotificationManager,
            '/api/v1/admin/notifications',
            'GET',
        )->getStatusCode());

        $this->assertSame(200, $this->runPanelCheck(
            $contentViewer,
            '/api/v1/admin/faqs',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $contentViewer,
            '/api/v1/admin/faqs',
            'POST',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $contentManager,
            '/api/v1/admin/faqs',
            'POST',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $legacyFaqManager,
            '/api/v1/admin/faqs',
            'GET',
        )->getStatusCode());
    }

    public function test_listing_review_routes_support_granular_permissions_and_legacy_fallback(): void
    {
        $viewer = $this->createStaffWithPermission('admin.listing_reviews.view');
        $detailViewer = $this->createStaffWithPermission('admin.listing_reviews.view_details');
        $reportViewer = $this->createStaffWithPermission('admin.listing_reviews.view_reports');
        $historyViewer = $this->createStaffWithPermission('admin.listing_reviews.view_history');
        $moderator = $this->createStaffWithPermission('admin.listing_reviews.moderate');
        $legacy = $this->createStaffWithPermission('moderate-review');

        $this->assertSame(200, $this->runPanelCheck(
            $viewer,
            '/api/v1/admin/listing-reviews',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $viewer,
            '/api/v1/admin/listing-review-reports',
            'GET',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $reportViewer,
            '/api/v1/admin/listing-review-reports',
            'GET',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $detailViewer,
            '/api/v1/admin/listing-reviews/10',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $viewer,
            '/api/v1/admin/listing-reviews/10',
            'GET',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $historyViewer,
            '/api/v1/admin/listing-reviews/10/history',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $detailViewer,
            '/api/v1/admin/listing-reviews/10/history',
            'GET',
        )->getStatusCode());
        $this->assertSame(403, $this->runPanelCheck(
            $viewer,
            '/api/v1/admin/listing-review-reports/10/resolve',
            'POST',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $moderator,
            '/api/v1/admin/listing-review-reports/10/resolve',
            'POST',
        )->getStatusCode());
        $this->assertSame(200, $this->runPanelCheck(
            $legacy,
            '/api/v1/admin/listing-review-reports/10/resolve',
            'POST',
        )->getStatusCode());
    }

    public function test_assignable_permissions_are_a_subset_of_the_known_catalogue(): void
    {
        $all = AdminPermissionCatalog::all();
        $assignable = AdminPermissionCatalog::assignableNames();

        $this->assertSame([], array_values(array_diff($assignable, array_keys($all))));
        $this->assertContains('admin.listings.view', $assignable);
        $this->assertContains('admin.dashboard.view', $assignable);
        $this->assertContains('admin.listing_reviews.view', $assignable);
        $this->assertContains('admin.listing_reviews.moderate', $assignable);
        $this->assertContains('admin.notifications.view', $assignable);
        $this->assertContains('admin.content.view', $assignable);
        $this->assertContains('admin.content.manage', $assignable);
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

    public function test_non_admin_staff_cannot_assign_roles_even_with_legacy_manage_permission(): void
    {
        $actor = $this->createStaffWithPermission('admin.users.manage_roles');
        $target = $this->createStaffWithPermission('admin.users.view');

        Sanctum::actingAs($actor);

        $this->putJson("/api/v1/admin/access/staff/{$target->id}/roles", [
            'role_names' => [],
        ])->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_permission_middleware_rejects_non_staff_even_with_admin_permission(): void
    {
        Route::middleware(['auth:sanctum', 'admin.permission:admin.users.view'])
            ->get('/_tests/admin-permission-non-staff', fn () => response()->json(['success' => true]));

        $role = Role::firstOrCreate(
            ['name' => 'owner'],
            [
                'display_name' => 'Propriétaire',
                'level' => 50,
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.users.view'],
            [
                'display_name' => 'Consulter les utilisateurs',
                'group' => 'users',
                'action' => 'view',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);

        $owner = User::factory()->create();
        $owner->roles()->attach($role->id);
        Sanctum::actingAs($owner);

        $this->getJson('/_tests/admin-permission-non-staff')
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

    public function test_staff_permission_updates_preserve_non_assignable_and_unknown_permissions(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $knownLegacy = Permission::firstOrCreate(
            ['name' => 'moderate-review'],
            [
                'display_name' => 'Modérer les avis historiques',
                'group' => 'reviews',
                'action' => 'moderate',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $unknown = Permission::firstOrCreate(
            ['name' => 'admin.legacy.custom'],
            [
                'display_name' => 'Ancienne permission inconnue',
                'group' => 'legacy',
                'action' => 'manage',
                'is_active' => true,
                'is_system' => false,
            ],
        );
        $assignable = Permission::firstOrCreate(
            ['name' => 'admin.listings.view'],
            [
                'display_name' => 'Consulter les annonces',
                'group' => 'listings',
                'action' => 'view',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $staffRole->permissions()->syncWithoutDetaching([
            $knownLegacy->id,
            $unknown->id,
        ]);

        Sanctum::actingAs($this->createAdmin());

        $this->putJson('/api/v1/admin/access/staff-role/permissions', [
            'permission_names' => ['admin.listings.view'],
            'expected_version' => (int) $staffRole->fresh()->lock_version,
        ])
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'moderate-review',
                'assignable' => false,
                'known' => true,
            ])
            ->assertJsonFragment([
                'name' => 'admin.legacy.custom',
                'assignable' => false,
                'known' => false,
            ]);

        $this->assertDatabaseHas('permission_role', [
            'role_id' => $staffRole->id,
            'permission_id' => $knownLegacy->id,
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $staffRole->id,
            'permission_id' => $unknown->id,
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $staffRole->id,
            'permission_id' => $assignable->id,
        ]);
    }

    public function test_custom_role_updates_preserve_non_assignable_and_unknown_permissions(): void
    {
        $role = Role::create([
            'name' => 'admin_custom_preserve_test',
            'display_name' => 'Rôle historique',
            'description' => 'Test de conservation',
            'level' => 50,
            'is_active' => true,
            'is_system' => false,
        ]);
        // Compatibilité avec les rôles historiques créés avant le versionnement.
        $role->forceFill(['lock_version' => 0])->save();
        $protected = Permission::firstOrCreate(
            ['name' => 'admin.users.manage_roles'],
            [
                'display_name' => 'Gérer les rôles',
                'group' => 'users',
                'action' => 'manage_roles',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $unknown = Permission::firstOrCreate(
            ['name' => 'legacy.custom.permission'],
            [
                'display_name' => 'Permission personnalisée historique',
                'group' => 'legacy',
                'action' => 'manage',
                'is_active' => true,
                'is_system' => false,
            ],
        );
        $assignable = Permission::firstOrCreate(
            ['name' => 'admin.listings.view'],
            [
                'display_name' => 'Consulter les annonces',
                'group' => 'listings',
                'action' => 'view',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $role->permissions()->syncWithoutDetaching([$protected->id, $unknown->id]);

        Sanctum::actingAs($this->createAdmin());

        $this->putJson("/api/v1/admin/access/roles/{$role->id}", [
            'display_name' => 'Rôle historique modifié',
            'description' => 'Permissions historiques conservées',
            'is_active' => true,
            'permission_names' => ['admin.listings.view'],
            'expected_version' => (int) $role->fresh()->lock_version,
        ])->assertOk();

        $this->assertDatabaseHas('permission_role', [
            'role_id' => $role->id,
            'permission_id' => $protected->id,
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $role->id,
            'permission_id' => $unknown->id,
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $role->id,
            'permission_id' => $assignable->id,
        ]);
    }

    public function test_stale_staff_role_permission_update_returns_conflict(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $expectedVersion = (int) $staffRole->lock_version;

        Sanctum::actingAs($this->createAdmin());

        $payload = [
            'permission_names' => [],
            'expected_version' => $expectedVersion,
        ];

        $this->putJson('/api/v1/admin/access/staff-role/permissions', $payload)
            ->assertOk()
            ->assertJsonPath('data.lock_version', $expectedVersion + 1);

        $this->putJson('/api/v1/admin/access/staff-role/permissions', $payload)
            ->assertConflict()
            ->assertJsonPath('code', 'STALE_ROLE_VERSION');
    }

    public function test_stale_custom_role_update_returns_conflict(): void
    {
        $role = Role::create([
            'name' => 'admin_custom_version_test',
            'display_name' => 'Rôle versionné',
            'description' => 'Test version',
            'level' => 50,
            'is_active' => true,
            'is_system' => false,
        ]);
        $expectedVersion = (int) $role->fresh()->lock_version;

        Sanctum::actingAs($this->createAdmin());

        $payload = [
            'display_name' => 'Rôle versionné modifié',
            'description' => 'Première modification',
            'is_active' => true,
            'permission_names' => [],
            'expected_version' => $expectedVersion,
        ];

        $this->putJson("/api/v1/admin/access/roles/{$role->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.lock_version', $expectedVersion + 1);

        $this->putJson("/api/v1/admin/access/roles/{$role->id}", $payload)
            ->assertConflict()
            ->assertJsonPath('code', 'STALE_ROLE_VERSION');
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

        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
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
            'expected_version' => (int) $staffRole->lock_version,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('permission_names.0');
    }

    private function createStaffWithPermission(string $permissionName): User
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ],
        );

        $permission = Permission::firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => $permissionName,
                'group' => 'test',
                'action' => 'test',
                'is_active' => true,
                'is_system' => true,
            ],
        );

        $customRole = Role::create([
            'name' => 'admin_custom_' . bin2hex(random_bytes(4)),
            'display_name' => 'Rôle de test',
            'level' => 50,
            'is_active' => true,
            'is_system' => false,
        ]);
        $customRole->permissions()->syncWithoutDetaching([$permission->id]);

        $user = User::factory()->create();
        $user->roles()->attach([$staffRole->id, $customRole->id]);

        return $user;
    }

    private function runPanelCheck(User $user, string $path, string $method = 'GET'): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create($path, $method);
        $request->setUserResolver(fn () => $user);

        return app(CheckAdminPanelAccess::class)->handle(
            $request,
            fn () => response()->json(['allowed' => true]),
        );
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
