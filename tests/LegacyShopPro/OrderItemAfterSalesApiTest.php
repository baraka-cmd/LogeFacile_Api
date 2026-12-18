<?php

namespace Tests\Feature;

use App\Models\Catalog\Brand;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderShipment;
use App\Models\Seller\SellerProfile;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderItemAfterSalesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_request_a_partial_return_only_within_the_delivered_quantity(): void
    {
        $customer = $this->createUser('return-customer@shoppro.test');
        $product = $this->createProduct('Return Product', null);
        $order = Order::create([
            'order_number' => 'SP-RETURN-001',
            'user_id' => $customer->id,
            'subtotal' => 20000,
            'total' => 20000,
            'status' => Order::STATUS_DELIVERED,
            'payment_status' => 'paid',
            'delivered_at' => now(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 10000,
            'total_price' => 20000,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'item_status' => 'delivered',
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/items/{$item->id}/returns", [
                'quantity' => 1,
                'reason' => 'Produit reçu endommagé',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.quantity', 1);

        $this->actingAs($customer)
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.returnable_quantity', 1)
            ->assertJsonPath('data.items.0.can_return', true)
            ->assertJsonPath('data.items.0.return_requests.0.status', 'requested');
        $this->assertSame(5, (int) $product->fresh()->stock);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/items/{$item->id}/returns", [
                'quantity' => 2,
                'reason' => 'Autre motif valide',
            ])
            ->assertUnprocessable();
    }

    public function test_return_request_is_rejected_after_seven_days_from_delivery(): void
    {
        $customer = $this->createUser('late-return-customer@shoppro.test');
        $product = $this->createProduct('Late Return Product', null);
        $order = Order::create([
            'order_number' => 'SP-RETURN-002',
            'user_id' => $customer->id,
            'subtotal' => 10000,
            'total' => 10000,
            'status' => Order::STATUS_DELIVERED,
            'payment_status' => 'paid',
            'delivered_at' => now()->subDays(8),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'item_status' => 'delivered',
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/items/{$item->id}/returns", [
                'quantity' => 1,
                'reason' => 'Produit non conforme',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Le délai de retour de 7 jours après la livraison est dépassé.');
    }

    public function test_customer_can_cancel_an_unshipped_seller_item_in_a_partially_shipped_order(): void
    {
        $customer = $this->createUser('partial-cancel-customer@shoppro.test');
        $sellerA = $this->createSeller('Seller A', 'seller-a');
        $sellerB = $this->createSeller('Seller B', 'seller-b');
        $productA = $this->createProduct('Seller A Product', $sellerA->id);
        $productB = $this->createProduct('Seller B Product', $sellerB->id);
        $order = Order::create([
            'order_number' => 'SP-CANCEL-001',
            'user_id' => $customer->id,
            'subtotal' => 20000,
            'total' => 20000,
            'status' => Order::STATUS_SHIPPED,
            'payment_status' => 'paid',
        ]);
        $shipmentA = OrderShipment::create([
            'order_id' => $order->id,
            'fulfillment_type' => 'seller',
            'seller_id' => $sellerA->id,
            'status' => 'preparing',
        ]);
        $shipmentB = OrderShipment::create([
            'order_id' => $order->id,
            'fulfillment_type' => 'seller',
            'seller_id' => $sellerB->id,
            'status' => 'shipped',
            'shipped_at' => now(),
        ]);
        $itemA = OrderItem::create([
            'order_id' => $order->id,
            'order_shipment_id' => $shipmentA->id,
            'product_id' => $productA->id,
            'seller_id' => $sellerA->id,
            'seller_status' => 'preparing',
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $productA->name,
            'product_sku' => $productA->sku,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'order_shipment_id' => $shipmentB->id,
            'product_id' => $productB->id,
            'seller_id' => $sellerB->id,
            'seller_status' => 'shipped',
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
            'product_name' => $productB->name,
            'product_sku' => $productB->sku,
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/orders/{$order->id}/items/{$itemA->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_SHIPPED)
            ->assertJsonPath('data.items.0.item_status', 'cancelled');

        $this->assertSame(6, (int) $productA->fresh()->stock);
        $this->assertSame(5, (int) $productB->fresh()->stock);
        $this->assertSame('cancelled', $shipmentA->fresh()->status);
        $this->assertSame('shipped', $shipmentB->fresh()->status);
    }

    private function createUser(string $email): User
    {
        return User::create([
            'name' => 'Customer',
            'email' => $email,
            'password' => 'password123',
            'is_active' => true,
        ]);
    }

    private function createSeller(string $name, string $slug): User
    {
        $seller = $this->createUser("{$slug}@shoppro.test");
        $role = Role::firstOrCreate(
            ['name' => 'seller'],
            ['display_name' => 'Vendeur'],
        );
        $seller->roles()->attach($role->id);

        SellerProfile::create([
            'user_id' => $seller->id,
            'shop_name' => $name,
            'shop_slug' => $slug,
            'kyc_status' => 'verified',
            'is_active' => true,
            'is_verified' => true,
        ]);

        return $seller;
    }

    private function createProduct(string $name, ?int $sellerId): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'after-sales-test'],
            ['name' => 'After Sales Test'],
        );
        $brand = Brand::firstOrCreate(
            ['slug' => 'after-sales-test'],
            ['name' => 'After Sales Test'],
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
