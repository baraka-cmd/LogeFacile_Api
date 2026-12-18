<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use App\Models\Order\OrderShipment;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentGpsIngestionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_list_contains_only_shipments_assigned_to_that_driver(): void
    {
        $driver = $this->createUser('assigned-list-driver@shoppro.test', 'delivery_driver');
        $otherDriver = $this->createUser('other-list-driver@shoppro.test', 'delivery_driver');
        $assigned = $this->createShipment($driver, 'shipped');
        $this->createShipment($otherDriver, 'out_for_delivery');
        $this->createShipment($driver, 'delivered');
        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/v1/driver/shipments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.shipment_id', $assigned->id);

        $this->assertGreaterThan(
            0,
            $response->json('data.0.location_update_interval_seconds'),
        );
    }

    public function test_customer_cannot_list_driver_shipments(): void
    {
        $customer = $this->createUser('shipment-list-customer@shoppro.test', 'client');
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/driver/shipments')->assertForbidden();
    }

    public function test_assigned_driver_can_start_delivery_and_submit_a_fresh_position(): void
    {
        $driver = $this->createUser('driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($driver, 'shipped');
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/start-delivery")
            ->assertOk()
            ->assertJsonPath('data.status', 'out_for_delivery');

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", [
            'latitude' => 6.1725,
            'longitude' => 1.2314,
            'accuracy_meters' => 12.5,
            'captured_at' => now()->toIso8601String(),
        ])
            ->assertAccepted()
            ->assertJsonMissingPath('data.latitude');

        $this->assertSame(6.1725, $shipment->fresh()->gps_latitude);
        $this->assertSame(1.2314, $shipment->fresh()->gps_longitude);
        $this->assertSame('shoppro_driver', $shipment->fresh()->gps_source);
        $this->assertArrayNotHasKey('gps_latitude', $shipment->fresh()->toArray());

        $shipment->update(['status' => 'delivered']);
        $this->assertNull($shipment->fresh()->gps_latitude);
        $this->assertNull($shipment->fresh()->gps_captured_at);
    }

    public function test_driver_cannot_submit_for_an_unassigned_shipment(): void
    {
        $driver = $this->createUser('unassigned-driver@shoppro.test', 'delivery_driver');
        $otherDriver = $this->createUser('assigned-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($otherDriver, 'out_for_delivery');
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", $this->location())
            ->assertNotFound();

        $this->assertNull($shipment->fresh()->gps_latitude);
    }

    public function test_driver_cannot_publish_before_starting_the_last_mile(): void
    {
        $driver = $this->createUser('waiting-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($driver, 'shipped');
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", $this->location())
            ->assertConflict();

        $this->assertNull($shipment->fresh()->gps_latitude);
    }

    public function test_driver_can_stop_sharing_and_the_saved_position_is_erased(): void
    {
        $driver = $this->createUser('stop-sharing-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($driver, 'out_for_delivery');
        $shipment->update([
            'gps_latitude' => 6.1725,
            'gps_longitude' => 1.2314,
            'gps_accuracy_meters' => 12.5,
            'gps_captured_at' => now(),
            'gps_received_at' => now(),
            'gps_source' => 'shoppro_driver',
        ]);
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/stop-sharing")
            ->assertOk()
            ->assertJsonPath('data.shipment_id', $shipment->id);

        $this->assertNull($shipment->fresh()->gps_latitude);
        $this->assertNull($shipment->fresh()->gps_captured_at);
        $this->assertSame('out_for_delivery', $shipment->fresh()->status);
    }

    public function test_driver_cannot_submit_stale_or_out_of_range_location_data(): void
    {
        $driver = $this->createUser('invalid-location-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($driver, 'out_for_delivery');
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", [
            ...$this->location(),
            'captured_at' => now()->subMinutes(3)->toIso8601String(),
        ])->assertUnprocessable();

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", [
            ...$this->location(),
            'latitude' => 91,
        ])->assertUnprocessable();

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", [
            ...$this->location(),
            'accuracy_meters' => 101,
        ])->assertUnprocessable();

        $this->assertNull($shipment->fresh()->gps_latitude);
    }

    public function test_inactive_driver_cannot_publish_location(): void
    {
        $driver = $this->createUser('inactive-driver@shoppro.test', 'delivery_driver');
        $driver->update(['is_active' => false]);
        $shipment = $this->createShipment($driver, 'out_for_delivery');
        Sanctum::actingAs($driver);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", $this->location())
            ->assertForbidden();

        $this->assertNull($shipment->fresh()->gps_latitude);
    }

    public function test_customer_cannot_submit_driver_location(): void
    {
        $customer = $this->createUser('gps-customer@shoppro.test', 'client');
        $driver = $this->createUser('gps-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment($driver, 'out_for_delivery');
        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/driver/shipments/{$shipment->id}/location", $this->location())
            ->assertForbidden();
    }

    public function test_admin_assignment_rejects_non_driver_accounts(): void
    {
        $admin = $this->createUser('gps-admin@shoppro.test', 'admin');
        $seller = $this->createUser('gps-seller@shoppro.test', 'seller');
        $shipment = $this->createShipment(null, 'shipped');
        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/admin/shipments/{$shipment->id}/driver", [
            'driver_id' => $seller->id,
        ])->assertUnprocessable();

        $this->assertNull($shipment->fresh()->delivery_driver_id);
    }

    public function test_customer_can_read_gps_only_for_a_shipment_in_their_own_order(): void
    {
        $customer = $this->createUser('gps-owner@shoppro.test', 'client');
        $otherCustomer = $this->createUser('gps-other-owner@shoppro.test', 'client');
        $driver = $this->createUser('gps-owner-driver@shoppro.test', 'delivery_driver');
        $shipment = $this->createShipment(
            $driver,
            'out_for_delivery',
            $customer,
        );
        $shipment->update([
            'gps_latitude' => 6.1725,
            'gps_longitude' => 1.2314,
            'gps_accuracy_meters' => 12.5,
            'gps_captured_at' => now(),
            'gps_received_at' => now(),
            'gps_source' => 'shoppro_driver',
        ]);
        Sanctum::actingAs($customer);

        $this->getJson(
            "/api/v1/orders/{$shipment->order_id}/shipments/{$shipment->id}/gps",
        )
            ->assertOk()
            ->assertJsonPath('data.gps_state', 'live')
            ->assertJsonPath('data.location.latitude', 6.1725);

        $otherOrder = $this->createShipment(
            $driver,
            'out_for_delivery',
            $otherCustomer,
        );
        $this->getJson(
            "/api/v1/orders/{$otherOrder->order_id}/shipments/{$otherOrder->id}/gps",
        )->assertNotFound();
    }

    private function createUser(string $email, string $roleName): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            [
                'display_name' => ucfirst($roleName),
                'is_active' => true,
                'is_system' => $roleName !== 'seller',
            ],
        );
        $user = User::create([
            'name' => ucfirst($roleName),
            'email' => $email,
            'password' => 'password123',
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createShipment(
        ?User $driver,
        string $status,
        ?User $customer = null,
    ): OrderShipment
    {
        $customer ??= $this->createUser(
            'customer-' . uniqid() . '@shoppro.test',
            'client',
        );
        $order = Order::create([
            'order_number' => 'SP-GPS-' . strtoupper(substr(uniqid(), -8)),
            'user_id' => $customer->id,
            'subtotal' => 10000,
            'total' => 10000,
            'status' => 'shipped',
            'payment_status' => 'paid',
        ]);

        return OrderShipment::create([
            'order_id' => $order->id,
            'fulfillment_type' => 'shoppro',
            'status' => $status,
            'delivery_driver_id' => $driver?->id,
        ]);
    }

    private function location(): array
    {
        return [
            'latitude' => 6.1725,
            'longitude' => 1.2314,
            'accuracy_meters' => 12.5,
            'captured_at' => now()->toIso8601String(),
        ];
    }
}
