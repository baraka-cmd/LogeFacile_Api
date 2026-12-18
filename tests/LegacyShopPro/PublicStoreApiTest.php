<?php

namespace Tests\Feature;

use App\Models\Catalog\Brand;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderShipment;
use App\Models\Order\ShippingMethod;
use App\Models\Seller\SellerProfile;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicStoreApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_listing_exposes_only_active_verified_sellers_and_public_fields(): void
    {
        $this->createSeller('Verified Store', 'verified-store');
        $this->createSeller('Pending Store', 'pending-store', 'pending');

        $response = $this->getJson('/api/v1/stores')
            ->assertOk()
            ->assertJsonPath('data.0.shop_slug', 'verified-store')
            ->assertJsonMissing(['shop_slug' => 'pending-store']);

        $this->assertStringNotContainsString('commission_rate', $response->getContent());
        $this->assertStringNotContainsString('payout_account', $response->getContent());

    }

    public function test_public_product_responses_include_their_store_and_keep_platform_products_compatible(): void
    {
        $seller = $this->createSeller('Verified Store', 'verified-store');
        $this->createSeller('Pending Store', 'pending-store', 'pending');

        $sellerProduct = $this->createProduct('Seller Product', $seller->id);
        $this->createProduct('Pending Product', SellerProfile::where('shop_slug', 'pending-store')->value('user_id'));
        $platformProduct = $this->createProduct('ShopPro Product', null);

        $response = $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.seller.shop_slug', 'verified-store');

        $productIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($sellerProduct->id, $productIds);
        $this->assertContains($platformProduct->id, $productIds);

        $platform = collect($response->json('data'))->firstWhere('id', $platformProduct->id);
        $this->assertNull($platform['seller']);
        $this->assertNotContains(
            Product::where('name', 'Pending Product')->value('id'),
            $productIds,
        );
    }

    public function test_store_products_are_scoped_to_that_store_and_include_safe_seller_data(): void
    {
        $sellerA = $this->createSeller('Store A', 'store-a');
        $sellerB = $this->createSeller('Store B', 'store-b');
        $productA = $this->createProduct('Product A', $sellerA->id);
        $this->createProduct('Product B', $sellerB->id);

        $response = $this->getJson('/api/v1/stores/store-a/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $productA->id)
            ->assertJsonPath('data.0.seller.shop_name', 'Store A');

        $this->assertStringNotContainsString('balance', $response->getContent());
        $this->assertStringNotContainsString('payout', $response->getContent());
    }

    public function test_ineligible_store_is_not_publicly_discoverable(): void
    {
        $this->createSeller('Pending Store', 'pending-store', 'pending');

        $response = $this->getJson('/api/v1/stores/pending-store');

        $response->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_inactive_accounts_cannot_login_or_use_authenticated_routes(): void
    {
        $inactiveUser = User::create([
            'name' => 'Inactive Customer',
            'email' => 'inactive-customer@shoppro.test',
            'password' => 'password123',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $inactiveUser->email,
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        $this->actingAs($inactiveUser)
            ->getJson('/api/v1/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    public function test_seller_cannot_view_another_sellers_product(): void
    {
        $owner = $this->createSeller('Owner Store', 'owner-store');
        $otherSeller = $this->createSeller('Other Store', 'other-store');
        $product = $this->createProduct('Owner Product', $owner->id);

        $this->actingAs($otherSeller)
            ->getJson("/api/v1/seller/products/{$product->id}")
            ->assertNotFound();
    }

    public function test_customer_order_items_include_only_the_public_seller_summary(): void
    {
        $seller = $this->createSeller('Verified Store', 'verified-store');
        $customer = User::create([
            'name' => 'Customer',
            'email' => 'customer@shoppro.test',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $product = $this->createProduct('Seller Product', $seller->id);
        $order = Order::create([
            'order_number' => 'SP-TEST-ORDER-001',
            'user_id' => $customer->id,
            'subtotal' => 10000,
            'total' => 10000,
            'status' => Order::STATUS_PENDING,
            'payment_status' => 'pending',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'seller_id' => $seller->id,
            'seller_status' => 'to_accept',
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
        ]);

        $this->actingAs($customer)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('data.0.items.0.seller.shop_name', 'Verified Store')
            ->assertJsonPath('data.0.items.0.seller.shop_slug', 'verified-store')
            ->assertJsonMissingPath('data.0.items.0.public_seller_profile');

        $detail = $this->actingAs($customer)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.seller.shop_slug', 'verified-store');

        $this->assertStringNotContainsString('commission_rate', $detail->getContent());
        $this->assertStringNotContainsString('payout_account', $detail->getContent());
    }

    public function test_checkout_quote_applies_base_shipping_fee_to_each_seller_parcel(): void
    {
        $sellerA = $this->createSeller('Store A', 'store-a');
        $sellerB = $this->createSeller('Store B', 'store-b');
        $customer = User::create([
            'name' => 'Customer',
            'email' => 'checkout-customer@shoppro.test',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $address = UserAddress::create([
            'user_id' => $customer->id,
            'full_name' => 'Customer',
            'phone' => '+237600000000',
            'address_line1' => 'Rue du Commerce',
            'city' => 'Douala',
            'country' => 'Cameroun',
            'type' => 'home',
            'is_active' => true,
        ]);
        $productA = $this->createProduct('Product A', $sellerA->id);
        $productB = $this->createProduct('Product B', $sellerB->id);
        $platformProduct = $this->createProduct('Platform Product', null);
        ShippingMethod::create([
            'name' => 'Livraison Standard',
            'code' => 'standard',
            'base_cost' => 2000,
            'cost_per_kg' => 500,
            'free_shipping_threshold' => 50000,
            'min_delivery_days' => 3,
            'max_delivery_days' => 7,
            'is_active' => true,
        ]);
        $items = [
            ['product_id' => $productA->id, 'quantity' => 1],
            ['product_id' => $productB->id, 'quantity' => 1],
            ['product_id' => $platformProduct->id, 'quantity' => 1],
        ];

        $quoteResponse = $this->actingAs($customer)
            ->postJson('/api/v1/orders/quote', [
                'shipping_address_id' => $address->id,
                'items' => $items,
            ])
            ->assertOk()
            ->assertJsonPath('data.quotes.0.shipping_fee', 6000)
            ->assertJsonPath('data.quotes.0.total', 36000)
            ->assertJsonPath('data.quotes.0.groups.0.label', 'Store A')
            ->assertJsonPath('data.quotes.0.groups.1.label', 'Store B')
            ->assertJsonPath('data.quotes.0.groups.2.label', 'ShopPro');

        $quoteToken = $quoteResponse->json('data.quotes.0.quote_token');
        $this->assertNotEmpty($quoteToken);

        $this->actingAs($customer)
            ->postJson('/api/v1/orders', [
                'shipping_address_id' => $address->id,
                'shipping_method' => 'standard',
                'payment_method' => 'cash_on_delivery',
                'quote_token' => $quoteToken,
                'items' => [
                    ['product_id' => $productA->id, 'quantity' => 2],
                    ['product_id' => $productB->id, 'quantity' => 1],
                    ['product_id' => $platformProduct->id, 'quantity' => 1],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quote_token');

        $this->actingAs($customer)
            ->postJson('/api/v1/orders', [
                'shipping_address_id' => $address->id,
                'shipping_method' => 'standard',
                'payment_method' => 'mobile_money',
                'quote_token' => $quoteToken,
                'items' => $items,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method');

        $orderResponse = $this->actingAs($customer)
            ->postJson('/api/v1/orders', [
                'shipping_address_id' => $address->id,
                'shipping_method' => 'standard',
                'payment_method' => 'cash_on_delivery',
                'quote_token' => $quoteToken,
                'items' => $items,
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash_on_delivery')
            ->assertJsonPath('data.payment_status', 'pending')
            ->assertJsonPath('data.shipping_fee', 6000)
            ->assertJsonPath('data.total', 36000)
            ->assertJsonCount(3, 'data.shipments')
            ->assertJsonPath('data.shipments.0.fulfillment_type', 'seller')
            ->assertJsonPath('data.shipments.0.seller.shop_name', 'Store A')
            ->assertJsonPath('data.shipments.0.shipping_fee', 2000)
            ->assertJsonPath('data.shipments.2.fulfillment_type', 'shoppro')
            ->assertJsonPath('data.shipments.2.shipping_fee', 2000);

        $orderId = $orderResponse->json('data.id');
        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $productA->id,
            'order_shipment_id' => $orderResponse->json('data.shipments.0.id'),
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'pending',
        ]);
        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$orderId}/cancel", [
                'reason' => 'Changement de décision',
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_items', [
            'product_id' => $productA->id,
            'seller_id' => $sellerA->id,
            'item_status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $productA->id,
            'stock' => 5,
        ]);
    }

    public function test_each_seller_can_ship_without_overwriting_another_sellers_tracking(): void
    {
        $sellerA = $this->createSeller('Store A', 'store-a');
        $sellerB = $this->createSeller('Store B', 'store-b');
        $customer = User::create([
            'name' => 'Customer',
            'email' => 'tracking-customer@shoppro.test',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $productA = $this->createProduct('Product A', $sellerA->id);
        $productB = $this->createProduct('Product B', $sellerB->id);
        $order = Order::create([
            'order_number' => 'SP-TRACKING-001',
            'user_id' => $customer->id,
            'subtotal' => 20000,
            'shipping_fee' => 4000,
            'total' => 24000,
            'status' => Order::STATUS_PROCESSING,
            'payment_status' => 'pending',
            'shipping_method' => 'standard',
        ]);

        foreach ([
            [$sellerA, $productA],
            [$sellerB, $productB],
        ] as [$seller, $product]) {
            $shipment = $order->shipments()->create([
                'fulfillment_type' => 'seller',
                'seller_id' => $seller->id,
                'shipping_method' => 'standard',
                'shipping_fee' => 2000,
            ]);
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'seller_id' => $seller->id,
                'order_shipment_id' => $shipment->id,
                'seller_status' => 'preparing',
                'item_status' => 'pending',
                'quantity' => 1,
                'unit_price' => 10000,
                'total_price' => 10000,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
            ]);
        }

        $this->actingAs($sellerA)
            ->postJson("/api/v1/seller/orders/{$order->id}/ship", [
                'tracking_number' => 'STOREA12345',
                'carrier' => 'local_courier',
                'tracking_url' => 'https://carrier.example/STOREA12345',
                'shipped_at' => now()->subMinutes(20)->format('Y-m-d H:i:s'),
            ])
            ->assertOk();

        $this->actingAs($sellerB)
            ->postJson("/api/v1/seller/orders/{$order->id}/ship", [
                'tracking_number' => 'STOREB67890',
                'carrier' => 'local_courier',
                'tracking_url' => 'https://carrier.example/STOREB67890',
                'shipped_at' => now()->subMinutes(5)->format('Y-m-d H:i:s'),
            ])
            ->assertOk();

        $this->actingAs($customer)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.shipments')
            ->assertJsonPath('data.shipments.0.tracking_number', 'STOREA12345')
            ->assertJsonPath('data.shipments.1.tracking_number', 'STOREB67890')
            ->assertJsonPath('data.shipments.0.seller.shop_name', 'Store A')
            ->assertJsonPath('data.shipments.1.seller.shop_name', 'Store B');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'tracking_number' => null,
        ]);
        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id,
            'seller_id' => $sellerA->id,
            'tracking_number' => 'STOREA12345',
        ]);
        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id,
            'seller_id' => $sellerB->id,
            'tracking_number' => 'STOREB67890',
        ]);
        $shipments = OrderShipment::where('order_id', $order->id)
            ->get()
            ->keyBy('seller_id');
        $this->assertNotEquals(
            $shipments[$sellerA->id]->shipped_at->toDateTimeString(),
            $shipments[$sellerB->id]->shipped_at->toDateTimeString(),
        );
    }

    public function test_admin_ships_and_delivers_only_the_selected_package(): void
    {
        $seller = $this->createSeller('Partner Store', 'partner-store');
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin'],
        );
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'shipment-admin@shoppro.test',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $admin->roles()->attach($adminRole->id);
        $customer = User::create([
            'name' => 'Customer',
            'email' => 'shipment-customer@shoppro.test',
            'password' => 'password123',
            'is_active' => true,
        ]);
        $sellerProduct = $this->createProduct('Partner Product', $seller->id);
        $platformProduct = $this->createProduct('ShopPro Product', null);
        $order = Order::create([
            'order_number' => 'SP-SHOPPRO-SHIPMENT-001',
            'user_id' => $customer->id,
            'subtotal' => 20000,
            'shipping_fee' => 4000,
            'total' => 24000,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => 'pending',
            'shipping_method' => 'standard',
        ]);

        $sellerShipment = $order->shipments()->create([
            'fulfillment_type' => 'seller',
            'seller_id' => $seller->id,
            'shipping_method' => 'standard',
            'shipping_fee' => 2000,
            'status' => 'shipped',
            'tracking_number' => 'PARTNER12345',
            'carrier' => 'local_courier',
        ]);
        $shopProShipment = $order->shipments()->create([
            'fulfillment_type' => 'shoppro',
            'shipping_method' => 'standard',
            'shipping_fee' => 2000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $sellerProduct->id,
            'seller_id' => $seller->id,
            'order_shipment_id' => $sellerShipment->id,
            'seller_status' => 'shipped',
            'item_status' => 'pending',
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $sellerProduct->name,
            'product_sku' => $sellerProduct->sku,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $platformProduct->id,
            'order_shipment_id' => $shopProShipment->id,
            'item_status' => 'pending',
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $platformProduct->name,
            'product_sku' => $platformProduct->sku,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/orders/{$order->id}/ship", [
                'tracking_number' => 'SHOPPRO12345',
                'carrier' => 'local_courier',
                'tracking_url' => 'https://carrier.example/SHOPPRO12345',
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson(
                "/api/v1/admin/orders/{$order->id}/shipments/{$sellerShipment->id}/deliver",
            )
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $this->assertDatabaseHas('order_shipments', [
            'id' => $sellerShipment->id,
            'tracking_number' => 'PARTNER12345',
            'status' => 'delivered',
        ]);
        $this->assertDatabaseHas('order_shipments', [
            'id' => $shopProShipment->id,
            'tracking_number' => 'SHOPPRO12345',
            'status' => 'shipped',
        ]);
        $this->actingAs($customer)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.shipments.0.status', 'delivered')
            ->assertJsonPath('data.shipments.0.tracking_number', 'PARTNER12345')
            ->assertJsonPath('data.shipments.1.status', 'shipped')
            ->assertJsonPath('data.shipments.1.tracking_number', 'SHOPPRO12345');
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_SHIPPED,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/orders/{$order->id}/deliver")
            ->assertOk();

        $this->assertDatabaseHas('order_shipments', [
            'id' => $shopProShipment->id,
            'status' => 'delivered',
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => Order::STATUS_DELIVERED,
        ]);
    }

    private function createSeller(
        string $name,
        string $slug,
        string $kycStatus = 'verified',
    ): User {
        $role = Role::firstOrCreate(
            ['name' => 'seller'],
            ['display_name' => 'Vendeur'],
        );

        $seller = User::create([
            'name' => $name,
            'email' => "{$slug}@shoppro.test",
            'password' => 'password123',
            'is_active' => true,
        ]);
        $seller->roles()->attach($role->id);

        SellerProfile::create([
            'user_id' => $seller->id,
            'shop_name' => $name,
            'shop_slug' => $slug,
            'kyc_status' => $kycStatus,
            'is_active' => true,
            'is_verified' => $kycStatus === 'verified',
        ]);

        return $seller;
    }

    private function createProduct(string $name, ?int $sellerId): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'public-store-test'],
            ['name' => 'Public Store Test'],
        );
        $brand = Brand::firstOrCreate(
            ['slug' => 'public-store-test'],
            ['name' => 'Public Store Test'],
        );

        return Product::create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'price' => 10000,
            'stock' => 5,
            'sku' => strtoupper(str_replace(' ', '-', $name)),
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'seller_id' => $sellerId,
            'is_active' => true,
        ]);
    }
}
