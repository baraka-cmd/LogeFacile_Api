<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminVisitLegacySupervisionTest extends TestCase
{
    use RefreshDatabase;

    private User $adminStaff;
    private User $owner;
    private User $tenant;
    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $baseRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'is_active' => true, 'level' => 80, 'is_system' => true],
        );
        $visitRole = Role::firstOrCreate(
            ['name' => 'admin_custom_visit_observer'],
            ['display_name' => 'Observateur des visites', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $visitPermissions = Permission::query()
            ->whereIn('name', ['admin.visits.view', 'admin.visits.view_details', 'admin.visits.view_history'])
            ->pluck('id')
            ->all();
        $visitRole->permissions()->sync($visitPermissions);

        $this->adminStaff = User::factory()->create(['is_active' => true]);
        $this->adminStaff->roles()->attach([$baseRole->id, $visitRole->id]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire', 'is_active' => true]);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire', 'is_active' => true]);
        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);
        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison de supervision',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce de test pour le suivi administratif.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);
    }

    private function createVisit(string $status = 'pending', bool $absenceReported = false): Visit
    {
        $visit = Visit::create([
            'reference' => 'VIS-ADMIN-'.strtoupper(bin2hex(random_bytes(4))),
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->addDays(2),
            'scheduled_at' => in_array($status, ['confirmed', 'completed', 'no_show'], true)
                ? now()->addDays(2)
                : null,
            'status' => $status,
            'no_show_by' => $absenceReported ? 'tenant' : null,
            'no_show_reason' => $absenceReported ? 'Le demandeur signale une absence.' : null,
            'no_show_reported_by' => $absenceReported ? $this->owner->id : null,
        ]);

        VisitStatusHistory::create([
            'visit_id' => $visit->id,
            'action' => 'created',
            'old_status' => null,
            'new_status' => $status,
            'changed_by' => $this->tenant->id,
            'reason' => 'Demande initiale.',
        ]);

        return $visit;
    }

    public function test_staff_with_visit_permission_can_filter_and_inspect_visit_history_without_private_phone_numbers(): void
    {
        $visit = $this->createVisit();

        Sanctum::actingAs($this->adminStaff);

        $this->getJson('/api/v1/admin/visits?status=pending')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.reference', $visit->reference)
            ->assertJsonPath('data.0.listing.title', 'Maison de supervision')
            ->assertJsonPath('data.0.tenant.phone', null)
            ->assertJsonPath('data.0.owner.phone', null);

        $this->getJson('/api/v1/admin/visits/'.$visit->id)
            ->assertOk()
            ->assertJsonPath('data.id', $visit->id)
            ->assertJsonPath('history.0.action', 'created');

        $this->getJson('/api/v1/admin/visits/'.$visit->id.'/history')
            ->assertOk()
            ->assertJsonPath('data.0.new_status', 'pending');
    }

    public function test_no_show_is_reported_as_an_absence_not_as_a_verified_dispute(): void
    {
        $visit = $this->createVisit('no_show', true);
        Sanctum::actingAs($this->adminStaff);

        $this->getJson('/api/v1/admin/visits?absence_reported=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visit->id)
            ->assertJsonPath('data.0.status', 'no_show')
            ->assertJsonPath('data.0.no_show_reported_by', $this->owner->id);

        $this->getJson('/api/v1/admin/visits/stats')
            ->assertOk()
            ->assertJsonPath('data.absence_reported', 1)
            ->assertJsonPath('data.by_status.no_show', 1);
    }

    public function test_admin_visit_routes_are_denied_without_the_dedicated_permission_or_staff_role(): void
    {
        $ordinaryStaffRole = Role::firstOrCreate(
            ['name' => 'admin_custom_no_visit_access'],
            ['display_name' => 'Personnel sans visites', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $ordinaryStaffRole->permissions()->sync([]);
        $withoutPermission = User::factory()->create(['is_active' => true]);
        $withoutPermission->roles()->attach(Role::where('name', 'admin_staff')->firstOrFail());
        $withoutPermission->roles()->attach($ordinaryStaffRole);

        Sanctum::actingAs($withoutPermission);
        $this->getJson('/api/v1/admin/visits')->assertForbidden();

        $permissionOnly = User::factory()->create(['is_active' => true]);
        $permissionOnly->roles()->attach(Role::where('name', 'admin_custom_visit_observer')->firstOrFail());
        Sanctum::actingAs($permissionOnly);
        $this->getJson('/api/v1/admin/visits')->assertForbidden();

        Sanctum::actingAs($this->tenant);
        $this->getJson('/api/v1/admin/visits')->assertForbidden();
    }

    public function test_administrative_visit_supervision_does_not_create_a_new_status_mutation_endpoint(): void
    {
        $visit = $this->createVisit();
        Sanctum::actingAs($this->adminStaff);

        $this->patchJson('/api/v1/admin/visits/'.$visit->id.'/status', [
            'status' => 'completed',
        ])->assertNotFound();

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'pending',
        ]);
    }
}
