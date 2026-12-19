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
        $staffRole->permissions()->sync([$permission->id]);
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

    public function test_visit_report_counts_requests_transitions_owner_actions_and_first_response_delay(): void
    {
        [$admin, $owner, $tenant, $listing] = $this->createReportActorsAndListing();
        $requestCreatedAt = now()->subMinutes(30);
        $firstOwnerActionAt = now()->subMinutes(10);

        $visit = Visit::create([
            'reference' => 'VIS-REPORT-0001',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'completed',
        ]);
        $visit->forceFill(['created_at' => $requestCreatedAt])->saveQuietly();

        $firstAction = VisitStatusHistory::create([
            'visit_id' => $visit->id,
            'action' => 'confirm',
            'old_status' => 'pending',
            'new_status' => 'confirmed',
            'changed_by' => $owner->id,
        ]);
        $firstAction->forceFill(['created_at' => $firstOwnerActionAt])->saveQuietly();

        $completion = VisitStatusHistory::create([
            'visit_id' => $visit->id,
            'action' => 'complete',
            'old_status' => 'confirmed',
            'new_status' => 'completed',
            'changed_by' => $owner->id,
        ]);
        $completion->forceFill(['created_at' => now()->subMinutes(5)])->saveQuietly();

        Visit::create([
            'reference' => 'VIS-REPORT-0002',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(2),
            'status' => 'pending',
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/reports/visits?period=30d')
            ->assertOk()
            ->assertJsonPath('data.summary.requests_received', 2)
            ->assertJsonPath('data.summary.eligible_for_decision', 1)
            ->assertJsonPath('data.summary.confirmed_requests', 1)
            ->assertJsonPath('data.summary.confirmation_rate', 100)
            ->assertJsonPath('data.summary.confirmations_in_period', 1)
            ->assertJsonPath('data.summary.completed_in_period', 1)
            ->assertJsonPath('data.summary.owner_status_actions_in_period', 1)
            ->assertJsonPath('data.summary.average_first_owner_action_minutes', 20)
            ->assertJsonPath('data.summary.requests_without_owner_action', 1)
            ->assertJsonFragment(['reference' => 'VIS-REPORT-0001']);
    }

    public function test_review_report_uses_listing_reviews_reports_and_owner_responses(): void
    {
        [$admin, $owner, $tenant, $listing] = $this->createReportActorsAndListing();
        $visit = Visit::create([
            'reference' => 'VIS-REPORT-0002',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->subDay(),
            'status' => 'completed',
        ]);
        $review = ListingReview::create([
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'visit_id' => $visit->id,
            'rating' => 5,
            'title' => 'Très bon logement',
            'content' => 'Description de test.',
            'status' => 'published',
        ]);
        ListingReviewReport::create([
            'listing_review_id' => $review->id,
            'owner_id' => $owner->id,
            'reason' => 'other',
            'status' => 'open',
        ]);
        ListingReviewResponse::create([
            'listing_review_id' => $review->id,
            'owner_id' => $owner->id,
            'content' => 'Merci pour votre retour.',
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/reports/reviews?period=30d')
            ->assertOk()
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.summary.currently_published', 1)
            ->assertJsonPath('data.summary.published_average_rating', 5)
            ->assertJsonPath('data.summary.reports_received_in_period', 1)
            ->assertJsonPath('data.summary.reviews_with_owner_response', 1)
            ->assertJsonPath('data.summary.published_reviews_without_owner_response', 0)
            ->assertJsonPath('data.rows.data.0.rating', 5);
    }

    public function test_support_report_uses_first_human_admin_message_and_hides_ticket_content(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $tenant = User::factory()->create();
        $ticket = SupportTicket::create([
            'ticket_number' => 'SUP-REPORT-0001',
            'user_id' => $tenant->id,
            'subject' => 'Problème de compte',
            'description' => 'Contenu privé qui ne doit pas apparaître dans le rapport.',
            'category' => 'account',
            'priority' => 'urgent',
            'status' => 'open',
        ]);
        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $admin->id,
            'message' => 'Réponse de test.',
            'sender_type' => 'admin',
        ]);
        $unansweredTicket = SupportTicket::create([
            'ticket_number' => 'SUP-REPORT-0002',
            'user_id' => $tenant->id,
            'subject' => 'Autre demande',
            'description' => 'Demande sans réponse humaine conservée.',
            'category' => 'technical',
            'priority' => 'low',
            'status' => 'open',
        ]);
        $deletedReply = TicketMessage::create([
            'ticket_id' => $unansweredTicket->id,
            'user_id' => $admin->id,
            'message' => 'Réponse supprimée.',
            'sender_type' => 'admin',
        ]);
        $deletedReply->delete();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/reports/support?period=30d')
            ->assertOk()
            ->assertJsonPath('data.summary.created', 2)
            ->assertJsonPath('data.summary.currently_open', 2)
            ->assertJsonPath('data.summary.currently_urgent', 1)
            ->assertJsonPath('data.summary.human_first_reply_count', 1)
            ->assertJsonPath('data.summary.tickets_without_human_reply_in_period', 1)
            ->assertJsonFragment(['ticket_number' => 'SUP-REPORT-0001'])
            ->assertJsonMissing(['Contenu privé qui ne doit pas apparaître dans le rapport.']);
    }

    public function test_csv_xlsx_and_pdf_exports_are_authenticated_and_audited(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        $this->get('/api/v1/admin/reports/users/export?period=30d&format=csv')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->get('/api/v1/admin/reports/users/export?period=30d&format=xlsx')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->get('/api/v1/admin/reports/users/export?period=30d&format=pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertDatabaseHas('admin_logs', [
            'action' => 'export_report',
            'module' => 'reports',
            'is_successful' => true,
        ]);
    }

    public function test_export_permission_does_not_replace_domain_read_permission(): void
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $exportPermission = Permission::firstOrCreate(
            ['name' => 'admin.reports.export'],
            [
                'display_name' => 'Exporter les rapports',
                'group' => 'reports',
                'action' => 'export',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $staffRole->permissions()->sync([$exportPermission->id]);
        $staff = User::factory()->create();
        $staff->roles()->attach($staffRole);
        Sanctum::actingAs($staff);

        $this->get('/api/v1/admin/reports/users/export?period=30d&format=csv')
            ->assertForbidden();
    }

    /** @return array{User, User, User, Listing} */
    private function createReportActorsAndListing(): array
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
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Appartement de rapport',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce de test.',
            'status' => 'published',
            'moderation_status' => 'normal',
            'availability_status' => 'available',
        ]);

        return [$admin, $owner, $tenant, $listing];
    }

}
