<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\ListingReviewResponse;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRealEstateReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_read_immobilier_user_and_listing_reports(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);

        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $tenant = User::factory()->create();
        $tenant->roles()->attach($tenantRole);

        Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Appartement de test',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce utilisée pour valider les agrégations.',
            'status' => 'published',
            'moderation_status' => 'normal',
            'availability_status' => 'available',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/reports/users?period=30d&timezone=Africa/Kinshasa')
            ->assertOk()
            ->assertJsonPath('data.domain', 'users')
            ->assertJsonPath('data.summary.total_accounts', 3)
            ->assertJsonPath('data.summary.owner_accounts', 1)
            ->assertJsonPath('data.summary.tenant_accounts', 1)
            ->assertJsonPath('data.comparison.metrics.registrations.current', 3)
            ->assertJsonPath('data.comparison.metrics.registrations.previous', 0)
            ->assertJsonPath('data.comparison.metrics.registrations.change_percent', null)
            ->assertJsonStructure(['data' => ['rows' => ['data', 'current_page', 'last_page', 'total']]]);

        $this->getJson('/api/v1/admin/reports/listings?period=30d&timezone=Africa/Kinshasa')
            ->assertOk()
            ->assertJsonPath('data.domain', 'listings')
            ->assertJsonPath('data.summary.currently_published', 1)
            ->assertJsonPath('data.summary.currently_available', 1)
            ->assertJsonPath('data.breakdown.neighborhoods.0.label', 'Himbi')
            ->assertJsonPath('data.rows.data.0.title', 'Appartement de test');
    }

    public function test_staff_report_access_is_limited_to_the_matching_domain_permission(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.users.view'],
            [
                'display_name' => 'Consulter les utilisateurs',
                'group' => 'users',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $staffRole->permissions()->syncWithoutDetaching([$permission->id]);
        $staff = User::factory()->create();
        $staff->roles()->attach($staffRole);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/reports/users')
            ->assertOk()
            ->assertJsonPath('data.domain', 'users');

        $this->getJson('/api/v1/admin/reports/listings')
            ->assertForbidden();
    }

    public function test_report_filters_are_validated_and_authentication_is_required(): void
    {
        $this->getJson('/api/v1/admin/reports/users')
            ->assertUnauthorized();

        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/reports/users?period=all-time')
            ->assertUnprocessable();

        $this->getJson('/api/v1/admin/reports/users?period=30d&timezone=Invalid/Timezone')
            ->assertUnprocessable();
    }
}
