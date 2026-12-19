<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Catalog\ProductVariant;
use App\Models\Catalog\Stock;
use App\Models\Catalog\Warehouse;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminMarketplaceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_editor_uses_catalog_and_rejects_non_assignable_privileges(): void
    {
        Permission::firstOrCreate(
            ['name' => 'admin.listings.view'],
            [
            'display_name' => 'Consulter les annonces immobilières',
            'group' => 'listings',
            'action' => 'read',
            'is_active' => true,
            'is_system' => true,
        ]);
        Permission::firstOrCreate(
            ['name' => 'admin.banners.manage'],
            [
            'display_name' => 'Gérer les bannières',
            'group' => 'banners',
            'action' => 'manage',
            'is_active' => true,
            'is_system' => true,
        ]);

        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        Sanctum::actingAs($this->createAdmin());

        $this->getJson('/api/v1/admin/access/permissions')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'admin.listings.view',
                'assignable' => true,
                'legacy' => false,
            ])
            ->assertJsonFragment([
                'name' => 'admin.banners.manage',
                'assignable' => true,
            ]);

        $this->putJson('/api/v1/admin/access/staff-role/permissions', [
            'permission_names' => ['admin.users.manage_permissions'],
            'expected_version' => (int) $staffRole->lock_version,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('permission_names.0');
    }

    public function test_staff_can_view_sellers_only_with_the_matching_permission(): void
    {
        $staff = $this->createStaff(['admin.sellers.view']);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/sellers')
            ->assertOk()
            ->assertJsonPath('success', true);

        $userViewer = $this->createStaff(['admin.users.view']);
        Sanctum::actingAs($userViewer);

        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('success', true);

        $staffWithoutAccess = $this->createStaff([]);
        Sanctum::actingAs($staffWithoutAccess);

        $this->getJson('/api/v1/admin/sellers')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_staff_cannot_change_their_own_role_permissions(): void
    {
        $staff = $this->createStaff(['admin.users.manage_permissions']);
        Sanctum::actingAs($staff);

        $this->putJson('/api/v1/admin/access/staff-role/permissions', [
            'permission_names' => ['admin.sellers.view', 'admin.users.manage_permissions'],
        ])->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_user_delete_requires_delete_permission_not_restore_permission(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.users.restore']));

        $this->deleteJson('/api/v1/admin/users/999999')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        Sanctum::actingAs($this->createStaff(['admin.users.delete']));

        $this->deleteJson('/api/v1/admin/users/999999')
            ->assertNotFound();
    }

    public function test_kyc_document_download_requires_sensitive_kyc_permission(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.kyc.view']));

        $this->getJson('/api/v1/admin/kyc/1/documents/1')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        Sanctum::actingAs($this->createStaff(['admin.kyc.view_sensitive']));

        $this->getJson('/api/v1/admin/kyc/1/documents/1')
            ->assertNotFound();
    }

    public function test_order_seller_filter_options_require_order_read_permission(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.orders.view']));

        $this->getJson('/api/v1/admin/orders/sellers')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', []);

        Sanctum::actingAs($this->createStaff([]));

        $this->getJson('/api/v1/admin/orders/sellers')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_order_seller_filter_requires_an_existing_seller_profile(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.orders.view']));

        $this->getJson('/api/v1/admin/orders?seller_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('seller_id');
    }

    public function test_order_index_rejects_unbounded_or_unsupported_filters(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.orders.view']));

        $this->getJson('/api/v1/admin/orders?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->getJson('/api/v1/admin/orders?sort_by=unknown_column')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort_by');

        $this->getJson('/api/v1/admin/orders?start_date=2026-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    public function test_order_index_accepts_supported_filters_and_sorting(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.orders.view']));

        $this->getJson('/api/v1/admin/orders?status=pending&payment_status=paid&sort_by=total&sort_direction=asc')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', []);
    }

    public function test_admin_cancellation_updates_all_items_and_restocks_variant_inventory_once(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.orders.manage']));
        $customer = User::create([
            'name' => 'Client test',
            'email' => uniqid('customer-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $category = Category::create([
            'name' => 'Accessoires',
            'slug' => 'accessoires-' . uniqid(),
        ]);
        $product = Product::create([
            'name' => 'Casque audio',
            'slug' => 'casque-audio-' . uniqid(),
            'price' => 50,
            'sku' => 'SKU-' . uniqid(),
            'category_id' => $category->id,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'VAR-' . uniqid(),
            'name' => 'Noir',
        ]);
        $warehouse = Warehouse::create([
            'name' => 'Entrepôt de commande',
            'code' => 'WH-' . uniqid(),
            'address_line1' => '1 rue du test',
            'city' => 'Douala',
        ]);
        $stock = Stock::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
            'available_quantity' => 2,
            'min_quantity' => 0,
            'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'TEST-' . uniqid(),
            'user_id' => $customer->id,
            'subtotal' => 100,
            'total' => 100,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
            'payment_method' => 'cash_on_delivery',
        ]);
        $reference = Stock::orderLineReference($order->id, $product->id, $variant->id);
        Stock::consumeAvailableForSale($product->id, $variant->id, 2, $customer->id, $reference);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price' => 50,
            'total_price' => 100,
            'product_name' => 'Casque audio',
            'product_sku' => $variant->sku,
            'item_status' => 'pending',
        ]);

        $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", [
            'reason' => 'Annulation demandée',
        ])->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_CANCELLED)
            ->assertJsonPath('data.items.0.item_status', 'cancelled');

        $this->postJson("/api/v1/admin/orders/{$order->id}/cancel", [
            'reason' => 'Nouvelle tentative',
        ])->assertOk();

        $this->assertSame(2, $stock->fresh()->available_quantity);
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(2, $variant->fresh()->stock);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('stock_movements')
            ->where('reference', $reference)
            ->where('type', 'return')
            ->count());
    }

    public function test_authenticated_profile_includes_staff_permissions(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.sellers.view']));

        $this->getJson('/api/v1/auth/profile')
            ->assertOk()
            ->assertJsonFragment(['permissions' => ['admin.sellers.view']]);
    }

    public function test_failed_admin_login_is_recorded_without_storing_credentials(): void
    {
        $staff = $this->createStaff([]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $staff->email,
            'password' => 'incorrect-password',
        ])->assertUnauthorized();

        $this->assertDatabaseHas('security_events', [
            'user_id' => $staff->id,
            'event_type' => 'admin_login_failed',
            'description' => 'Échec de connexion à un compte administratif.',
        ]);
        $event = DB::table('security_events')
            ->where('user_id', $staff->id)
            ->where('event_type', 'admin_login_failed')
            ->first();
        $this->assertSame(
            ['account_type' => 'admin'],
            json_decode($event->metadata, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function test_admin_can_create_custom_staff_role_and_assign_it_only_to_staff(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);
        Permission::firstOrCreate(
            ['name' => 'admin.sellers.view'],
            [
                'display_name' => 'Voir les vendeurs',
                'group' => 'sellers',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );

        $roleResponse = $this->postJson('/api/v1/admin/access/roles', [
            'slug' => 'seller-review',
            'display_name' => 'Révision vendeurs',
            'description' => 'Consultation des vendeurs.',
            'permission_names' => ['admin.sellers.view'],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'admin_custom_seller_review')
            ->assertJsonPath('data.is_system', false);

        $staff = $this->createStaff([]);
        $this->putJson("/api/v1/admin/access/staff/{$staff->id}/roles", [
            'role_names' => ['admin_custom_seller_review'],
        ])->assertOk()
            ->assertJsonPath('data.role_names.0', 'admin_custom_seller_review');

        $this->assertTrue($staff->fresh()->hasPermission('admin.sellers.view'));

        $client = User::create([
            'name' => 'Client test',
            'email' => uniqid('client-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $clientRole = Role::firstOrCreate(
            ['name' => 'client'],
            [
                'display_name' => 'Client',
                'level' => 10,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $client->roles()->attach($clientRole->id);

        $this->putJson("/api/v1/admin/access/staff/{$client->id}/roles", [
            'role_names' => ['admin_custom_seller_review'],
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'NOT_ADMIN_STAFF');

        $this->putJson("/api/v1/admin/access/staff/{$admin->id}/roles", [
            'role_names' => ['admin_custom_seller_review'],
        ])->assertForbidden()
            ->assertJsonPath('code', 'SELF_ROLE_CHANGE_FORBIDDEN');

        $roleId = $roleResponse->json('data.id');
        $staffRole = Role::where('name', 'admin_staff')->firstOrFail();
        $this->putJson("/api/v1/admin/access/roles/{$staffRole->id}", [
            'display_name' => 'Rôle système modifié',
            'description' => null,
            'permission_names' => [],
            'is_active' => false,
        ])->assertForbidden();

        $this->deleteJson("/api/v1/admin/access/roles/{$roleId}")
            ->assertConflict()
            ->assertJsonPath('code', 'ROLE_ASSIGNED');
    }

    public function test_staff_cannot_manage_custom_roles_even_with_permission_flag(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.users.manage_permissions']));

        $this->getJson('/api/v1/admin/access/roles')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_inactive_custom_role_no_longer_grants_permissions(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff([]);
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.sellers.view'],
            [
                'display_name' => 'Voir les vendeurs',
                'group' => 'sellers',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $role = Role::create([
            'name' => 'admin_custom_disabled_test',
            'display_name' => 'Rôle désactivé',
            'level' => 80,
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->permissions()->attach($permission->id);
        $staff->roles()->attach($role->id);

        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/admin/access/roles/{$role->id}", [
            'display_name' => 'Rôle désactivé',
            'description' => null,
            'permission_names' => ['admin.sellers.view'],
            'is_active' => false,
            'expected_version' => (int) $role->fresh()->lock_version,
        ])->assertOk();

        $this->assertFalse($staff->fresh()->hasPermission('admin.sellers.view'));
        Sanctum::actingAs($staff->fresh());
        $this->getJson('/api/v1/auth/profile')
            ->assertOk()
            ->assertJsonMissing(['admin.sellers.view']);
    }

    private function createStaff(array $permissionNames): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'description' => 'Personnel de test',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );

        $permissionIds = collect($permissionNames)->map(function (string $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'description' => null,
                    'group' => 'test',
                    'action' => 'read',
                    'is_active' => true,
                    'is_system' => true,
                ]
            );

            return $permission->id;
        });
        $role->permissions()->sync($permissionIds);

        $user = User::create([
            'name' => 'Personnel test',
            'email' => uniqid('staff-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrateur',
                'level' => 100,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $admin = User::create([
            'name' => 'Admin test',
            'email' => uniqid('admin-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $admin->roles()->attach($role->id);

        return $admin;
    }

}
