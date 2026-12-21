<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Listing;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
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

    public function test_all_property_report_domains_return_the_normalized_contract_and_validated_granularity(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.reports.view']));

        foreach (['users', 'listings', 'visits', 'reviews', 'support'] as $report) {
            $this->getJson('/api/v1/admin/reports/properties?report='.$report.'&period=30d&group_by=month&per_page=10')
                ->assertOk()
                ->assertJsonPath('meta.report', $report)
                ->assertJsonPath('meta.per_page', 10)
                ->assertJsonStructure(['data' => ['summary', 'series', 'breakdown', 'rows', 'definitions', 'unavailable_metrics']]);
        }

        $this->getJson('/api/v1/admin/reports/properties?report=visits&group_by=hour')
            ->assertUnprocessable();
        $this->getJson('/api/v1/admin/reports/properties?report=unknown')
            ->assertUnprocessable();
    }

    public function test_report_csv_export_is_scoped_to_a_report_and_rejects_unsupported_formats(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.reports.export']));

        $this->get('/api/v1/admin/reports/properties/export?report=visits&format=csv')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('cache-control', 'no-store, private');

        $this->getJson('/api/v1/admin/reports/properties/export?report=users&format=xlsx')
            ->assertUnprocessable();
    }

    public function test_user_and_visit_report_calculations_use_role_membership_and_transition_history(): void
    {
        Sanctum::actingAs($this->createStaff(['admin.reports.view']));
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'level' => 10, 'is_active' => true, 'is_system' => true]);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire', 'level' => 10, 'is_active' => true, 'is_system' => true]);
        $owner = User::factory()->create(['created_at' => now()->subDays(2)]);
        $tenant = User::factory()->create(['created_at' => now()->subDays(2)]);
        $owner->roles()->attach([$ownerRole->id, $tenantRole->id]);
        $tenant->roles()->attach($tenantRole->id);

        $from = now()->subDays(3)->toDateString();
        $to = now()->subDay()->toDateString();
        $this->getJson('/api/v1/admin/reports/properties?report=users&from='.$from.'&to='.$to)
            ->assertOk()
            ->assertJsonPath('data.summary.registrations', 2)
            ->assertJsonPath('data.summary.owner_registrations', 1)
            ->assertJsonPath('data.summary.tenant_registrations', 2);

        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Logement test rapport',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce de test.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $visit = Visit::create([
            'reference' => 'RPT-'.uniqid(),
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'confirmed',
        ]);
        VisitStatusHistory::create([
            'visit_id' => $visit->id,
            'action' => 'confirm',
            'old_status' => 'pending',
            'new_status' => 'confirmed',
            'changed_by' => $owner->id,
        ]);

        $this->getJson('/api/v1/admin/reports/properties?report=visits&period=7d')
            ->assertOk()
            ->assertJsonPath('data.summary.requests_received', 1)
            ->assertJsonPath('data.summary.confirmations', 1)
            ->assertJsonPath('data.summary.confirmed_currently', 1);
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
