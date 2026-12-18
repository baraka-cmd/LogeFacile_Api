<?php

namespace Tests\Feature;

use App\Models\Order\Order;
use App\Models\Payment\Payment;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSalesReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_average_order_value_uses_only_paid_orders(): void
    {
        $admin = User::create([
            'name' => 'Admin reports',
            'email' => 'admin-reports@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrateur',
                'level' => 100,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $admin->roles()->attach($adminRole->id);
        $customer = User::create([
            'name' => 'Client reports',
            'email' => 'client-reports@shoppro.test',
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
        $customer->roles()->attach($clientRole->id);
        foreach ([
            ['paid', 100],
            ['paid', 300],
            ['pending', 900],
        ] as $index => [$paymentStatus, $total]) {
            $order = Order::create([
                'order_number' => 'REPORT-' . $index,
                'user_id' => $customer->id,
                'subtotal' => $total - 10,
                'tax' => $index === 0 ? 2 : 4,
                'shipping_fee' => 5,
                'discount' => 3,
                'coupon_discount' => 2,
                'total' => $total,
                'status' => 'pending',
                'payment_status' => $paymentStatus,
            ]);
            if ($paymentStatus === 'paid') {
                Payment::create([
                    'payment_number' => 'PAY-REPORT-' . $index,
                    'order_id' => $order->id,
                    'user_id' => $customer->id,
                    'amount' => $total,
                    'fee' => 0,
                    'total_amount' => $total,
                    'currency' => 'FCFA',
                    'method' => 'cash_on_delivery',
                    'status' => 'completed',
                    'paid_at' => now(),
                ]);
            }
        }
        $payment = Payment::query()->where('amount', 100)->firstOrFail();
        DB::table('refunds')->insert([
            'refund_number' => 'REFUND-REPORT-1',
            'payment_id' => $payment->id,
            'order_id' => $payment->order_id,
            'user_id' => $customer->id,
            'amount' => 25,
            'fee_refunded' => 0,
            'total_refunded' => 25,
            'type' => 'partial',
            'status' => 'completed',
            'reason' => 'Test de remboursement partiel',
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard/sales-report')
            ->assertOk()
            ->assertJsonPath('data.total_revenue', 400)
            ->assertJsonPath('data.currency', 'FCFA')
            ->assertJsonPath('data.refund_amount', 25)
            ->assertJsonPath('data.net_revenue', 375)
            ->assertJsonPath('data.paid_orders', 2)
            ->assertJsonPath('data.average_order_value', 200)
            ->assertJsonPath('data.total_customers', 1)
            ->assertJsonPath('data.new_customers', 1)
            ->assertJsonPath('data.active_customers', 1)
            ->assertJsonPath('data.tax_revenue', 6)
            ->assertJsonPath('data.shipping_revenue', 10)
            ->assertJsonPath('data.discount_amount', 10)
            ->assertJsonPath('data.order_metrics_basis', 'orders created during the selected period')
            ->assertJsonPath('data.inventory_metrics_basis', 'current inventory snapshot');

        $this->getJson('/api/v1/admin/dashboard/sales-report?currency=USD')
            ->assertOk()
            ->assertJsonPath('data.total_revenue', 0)
            ->assertJsonPath('data.paid_orders', 0);
    }

    public function test_sales_report_rejects_invalid_date_ranges(): void
    {
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrateur',
                'level' => 100,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $admin = User::create([
            'name' => 'Admin report validation',
            'email' => 'admin-report-validation@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $admin->roles()->attach($adminRole->id);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard/sales-report?start_date=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->getJson('/api/v1/admin/dashboard/sales-report?start_date=2026-03-02&end_date=2026-03-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->getJson('/api/v1/admin/dashboard/sales-report?start_date=2024-01-01&end_date=2026-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    public function test_marketplace_subreports_are_scoped_and_financial_reports_require_financial_permission(): void
    {
        $clientRole = Role::firstOrCreate(
            ['name' => 'client'],
            [
                'display_name' => 'Client',
                'level' => 10,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $customer = User::create([
            'name' => 'Client subreports',
            'email' => 'client-subreports@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $customer->roles()->attach($clientRole->id);
        $sellerRole = Role::firstOrCreate(
            ['name' => 'seller'],
            [
                'display_name' => 'Vendeur',
                'level' => 20,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $customer->roles()->attach($sellerRole->id);
        Order::create([
            'order_number' => 'SUBREPORT-1',
            'user_id' => $customer->id,
            'subtotal' => 500,
            'total' => 500,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'currency' => 'FCFA',
        ]);
        Order::create([
            'order_number' => 'SUBREPORT-2',
            'user_id' => $customer->id,
            'subtotal' => 100,
            'total' => 100,
            'status' => 'delivered',
            'payment_status' => 'partially_refunded',
            'currency' => 'FCFA',
        ]);

        $financialRole = $this->createStaffRole(['admin.reports.financial']);
        Sanctum::actingAs($financialRole);
        $this->getJson('/api/v1/admin/reports/customers')
            ->assertOk()
            ->assertJsonPath('data.total_customers', 1)
            ->assertJsonPath('data.new_customers', 1)
            ->assertJsonPath('data.active_customers', 1);
        $this->getJson('/api/v1/admin/reports/customers')
            ->assertJsonPath('data.repeat_customers', 1)
            ->assertJsonPath('data.repeat_customer_rate', 100)
            ->assertJsonPath('data.paid_order_value', 600);
        $this->getJson('/api/v1/admin/reports/sellers')->assertOk();
        $this->getJson('/api/v1/admin/reports/products')->assertOk();

        Sanctum::actingAs($this->createStaffRole(['admin.reports.view']));
        $this->getJson('/api/v1/admin/reports/operations')->assertOk();
        $this->getJson('/api/v1/admin/reports/sellers')->assertForbidden();
    }

    private function createStaffRole(array $permissionNames): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $permissionIds = collect($permissionNames)->map(function (string $name) {
            return \App\Models\User\Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'reports',
                    'action' => 'view',
                    'is_active' => true,
                    'is_system' => true,
                ]
            )->id;
        });
        $role->permissions()->sync($permissionIds);
        $user = User::create([
            'name' => 'Personnel rapport',
            'email' => uniqid('report-staff-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }
}