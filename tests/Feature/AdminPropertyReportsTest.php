<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPropertyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_property_report_read_and_export_are_separately_authorized(): void
    {
        $reader = $this->createStaff(['admin.reports.view']);
        Sanctum::actingAs($reader);

        $this->getJson('/api/v1/admin/reports/properties')
            ->assertOk()
            ->assertJsonPath('data.summary.listings_created', 0)
            ->assertJsonPath('data.summary.visits_created', 0);

        $this->get('/api/v1/admin/reports/properties/export')
            ->assertForbidden();

        $exporter = $this->createStaff(['admin.reports.export']);
        Sanctum::actingAs($exporter);

        $this->getJson('/api/v1/admin/reports/properties')
            ->assertForbidden();

        $this->get('/api/v1/admin/reports/properties/export')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_property_report_rejects_invalid_or_excessive_date_ranges(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.reports.view']));

        $this->getJson('/api/v1/admin/reports/properties?from=2025-02-01&to=2025-01-31')
            ->assertUnprocessable();

        $this->getJson('/api/v1/admin/reports/properties?from=2024-01-01&to=2025-01-02')
            ->assertUnprocessable();
    }

    private function createStaff(array $permissionNames): User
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
        $customRole = Role::firstOrCreate(
            ['name' => 'admin_custom_report_reader'],
            [
                'display_name' => 'Lecteur de rapports immobiliers',
                'level' => 80,
                'is_active' => true,
                'is_system' => false,
            ],
        );
        $permissionIds = collect($permissionNames)->map(function (string $name) {
            return Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'reports',
                    'action' => 'read',
                    'is_active' => true,
                    'is_system' => true,
                ],
            )->id;
        });
        $customRole->permissions()->sync($permissionIds);

        $user = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $user->roles()->attach([$staffRole->id, $customRole->id]);

        return $user;
    }
}
