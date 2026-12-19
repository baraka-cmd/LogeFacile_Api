<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Visit;
use App\Services\AdminDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDashboardPhaseFourTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_real_estate_statistics_charts_and_recent_activity(): void
    {
        $admin = $this->createUserWithRole('admin');
        $owner = $this->createUserWithRole('owner');
        $tenant = $this->createUserWithRole('tenant');

        $published = $this->createListing($owner, 'published', 'available', 'normal');
        $this->createListing($owner, 'draft', 'available', 'normal');
        $this->createListing($owner, 'published', 'available', 'flagged');
        $this->createListing($owner, 'published', 'available', 'pending');
        $rentedListing = $this->createListing($owner, 'published', 'rented', 'normal');
        $rentedListing->update(['neighborhood' => ' himbi ']);
        $this->createListing($owner, 'published', 'available', 'removed');

        $visit = Visit::query()->create([
            'reference' => 'VIS-DASH-0001',
            'listing_id' => $published->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(2),
            'scheduled_at' => now()->addDays(2),
            'status' => 'pending',
        ]);

        foreach (array_slice(Visit::STATUSES, 1) as $index => $status) {
            Visit::query()->create([
                'reference' => 'VIS-DASH-'.str_pad((string) ($index + 2), 4, '0', STR_PAD_LEFT),
                'listing_id' => $published->id,
                'tenant_id' => $tenant->id,
                'owner_id' => $owner->id,
                'requested_for' => now()->addDays(2),
                'scheduled_at' => now()->addDays(2),
                'status' => $status,
            ]);
        }

        $review = ListingReview::query()->create([
            'listing_id' => $published->id,
            'tenant_id' => $tenant->id,
            'visit_id' => $visit->id,
            'rating' => 5,
            'content' => 'Logement conforme à la description.',
            'status' => 'published',
        ]);

        ListingReviewReport::query()->create([
            'listing_review_id' => $review->id,
            'owner_id' => $owner->id,
            'reason' => 'other',
            'details' => 'Signalement de contrôle de tableau de bord.',
            'status' => 'open',
        ]);

        SupportTicket::query()->create([
            'ticket_number' => 'SUP-DASH-0001',
            'user_id' => $tenant->id,
            'subject' => 'Problème de visite',
            'description' => 'Demande de support pour une visite.',
            'category' => 'technical',
            'priority' => 'urgent',
            'status' => 'open',
        ]);
        SupportTicket::query()->create([
            'ticket_number' => 'SUP-DASH-0002',
            'user_id' => $tenant->id,
            'subject' => 'Suivi du dossier',
            'description' => 'Ticket déjà pris en charge.',
            'category' => 'technical',
            'priority' => 'urgent',
            'status' => 'reopened',
        ]);
        SupportTicket::query()->create([
            'ticket_number' => 'SUP-DASH-0003',
            'user_id' => $tenant->id,
            'subject' => 'Attente de réponse',
            'description' => 'Ticket en attente.',
            'category' => 'technical',
            'priority' => 'high',
            'status' => 'pending',
        ]);
        SupportTicket::query()->create([
            'ticket_number' => 'SUP-DASH-0004',
            'user_id' => $tenant->id,
            'subject' => 'Ticket résolu',
            'description' => 'Ne doit plus être dans la file active.',
            'category' => 'technical',
            'priority' => 'urgent',
            'status' => 'resolved',
        ]);
        SupportTicket::query()->create([
            'ticket_number' => 'SUP-DASH-0005',
            'user_id' => $tenant->id,
            'subject' => 'Ticket fermé',
            'description' => 'Ne doit plus être dans la file active.',
            'category' => 'technical',
            'priority' => 'urgent',
            'status' => 'closed',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/dashboard?period=30d&timezone=Africa/Kinshasa&activity_per_page=5');

        $response->assertOk()
            ->assertJsonPath('data.statistics.total_utilisateurs', 3)
            ->assertJsonPath('data.statistics.total_proprietaires', 1)
            ->assertJsonPath('data.statistics.total_locataires', 1)
            ->assertJsonPath('data.statistics.total_annonces', 6)
            ->assertJsonPath('data.statistics.annonces_publiees', 2)
            ->assertJsonPath('data.statistics.logements_disponibles', 1)
            ->assertJsonPath('data.statistics.logements_loues', 1)
            ->assertJsonPath('data.statistics.annonces_retirees', 1)
            ->assertJsonPath('data.statistics.annonces_brouillons', 1)
            ->assertJsonPath('data.statistics.annonces_en_attente_moderation', 1)
            ->assertJsonPath('data.statistics.annonces_signalees', 1)
            ->assertJsonPath('data.visits.created', 9)
            ->assertJsonPath('data.visits.by_status.pending', 1)
            ->assertJsonPath('data.visits.by_status.awaiting_tenant_confirmation', 1)
            ->assertJsonPath('data.visits.by_status.reschedule_pending', 1)
            ->assertJsonPath('data.visits.by_status.confirmed', 1)
            ->assertJsonPath('data.visits.by_status.rejected', 1)
            ->assertJsonPath('data.visits.by_status.cancelled', 1)
            ->assertJsonPath('data.visits.by_status.completed', 1)
            ->assertJsonPath('data.visits.by_status.no_show', 1)
            ->assertJsonPath('data.visits.by_status.expired', 1)
            ->assertJsonPath('data.reviews.publies', 1)
            ->assertJsonPath('data.reviews.signalements_ouverts', 1)
            ->assertJsonPath('data.support.ouverts', 3)
            ->assertJsonPath('data.support.urgents', 2)
            ->assertJsonPath('data.period_statistics.support.crees', 5)
            ->assertJsonPath('data.period.timezone', 'Africa/Kinshasa')
            ->assertJsonPath('data.distributions.visites_par_statut.0.label', 'En attente du propriétaire')
            ->assertJsonPath('data.distributions.quartiers.0.count', 2)
            ->assertJsonPath('data.distributions.types_logements.0.label', 'Appartement')
            ->assertJsonPath('data.distributions.types_logements.0.count', 2)
            ->assertJsonPath('data.recent_activity.pagination.has_more', true)
            ->assertJsonStructure([
                'data' => [
                    'period' => ['key', 'timezone', 'from', 'to', 'granularity'],
                    'charts' => [
                        'inscriptions', 'publications_annonces', 'visites_creees',
                        'avis_crees', 'signalements_avis', 'tickets_support_crees',
                    ],
                    'distributions' => ['quartiers', 'types_logements', 'visites_par_statut'],
                    'recent_activity' => ['data', 'pagination'],
                    'unavailable_metrics' => [
                        'owners_pending_verification',
                        'visits_disputed',
                        'admin_notifications_pending',
                    ],
                ],
            ]);

        $firstPageIds = array_column($response->json('data.recent_activity.data'), 'id');
        $secondPageIds = array_column(
            $this->getJson('/api/v1/admin/dashboard?period=30d&timezone=Africa/Kinshasa&activity_page=2&activity_per_page=5')
                ->assertOk()
                ->json('data.recent_activity.data'),
            'id',
        );
        $this->assertSame([], array_values(array_intersect($firstPageIds, $secondPageIds)));
    }

    public function test_dashboard_rejects_invalid_or_excessive_custom_periods(): void
    {
        $admin = $this->createUserWithRole('admin');
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard?period=custom&from=2024-01-01&to=2025-02-02')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/v1/admin/dashboard?period=30d&timezone=Not/A_Timezone')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timezone');

        $future = now('Africa/Kinshasa')->addDay()->format('Y-m-d');
        $this->getJson("/api/v1/admin/dashboard?period=custom&from={$future}&to={$future}&timezone=Africa/Kinshasa")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $to = now('Africa/Kinshasa')->format('Y-m-d');
        $from = now('Africa/Kinshasa')->subDays(200)->format('Y-m-d');
        $this->getJson("/api/v1/admin/dashboard?period=custom&from={$from}&to={$to}&timezone=Africa/Kinshasa")
            ->assertOk()
            ->assertJsonPath('data.period.granularity', 'month');
    }

    public function test_staff_receives_only_dashboard_groups_allowed_by_permissions(): void
    {
        $role = Role::query()->firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'is_active' => true,
                'is_system' => true,
            ],
        );

        foreach (['admin.dashboard.view', 'admin.visits.view'] as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => str_contains($name, 'visits') ? 'visits' : 'dashboard',
                    'action' => 'read',
                    'is_active' => true,
                    'is_system' => true,
                ],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $staff = User::factory()->create();
        $staff->roles()->attach($role);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.permissions.users', false)
            ->assertJsonPath('data.permissions.listings', false)
            ->assertJsonPath('data.permissions.visits', true)
            ->assertJsonPath('data.statistics.total_utilisateurs', null)
            ->assertJsonPath('data.visits.created', 0)
            ->assertJsonPath(
                'data.unavailable_metrics.visits_disputed',
                'visit_dispute_workflow_not_available',
            )
            ->assertJsonMissingPath('data.unavailable_metrics.owners_pending_verification')
            ->assertJsonMissingPath('data.unavailable_metrics.admin_notifications_pending');
    }

    public function test_dashboard_query_count_and_latency_remain_bounded_with_sample_volume(): void
    {
        $admin = $this->createUserWithRole('admin');
        $owner = $this->createUserWithRole('owner');
        $tenant = $this->createUserWithRole('tenant');

        for ($index = 1; $index <= 100; $index++) {
            $listing = $this->createListing($owner, 'published', 'available', 'normal');
            Visit::query()->create([
                'reference' => 'VIS-PERF-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'listing_id' => $listing->id,
                'tenant_id' => $tenant->id,
                'owner_id' => $owner->id,
                'requested_for' => now()->addDays(2),
                'scheduled_at' => now()->addDays(2),
                'status' => 'pending',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $startedAt = hrtime(true);
        try {
            app(AdminDashboardService::class)->dashboard([
                'period' => '30d',
                'timezone' => 'Africa/Kinshasa',
                'activity_page' => 1,
                'activity_per_page' => 10,
            ], $admin);
            $elapsedMilliseconds = (hrtime(true) - $startedAt) / 1_000_000;
            $queryCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        $this->assertLessThanOrEqual(
            60,
            $queryCount,
            'Le dashboard doit conserver un nombre borné de requêtes agrégées.',
        );
        $this->assertLessThan(
            5000,
            $elapsedMilliseconds,
            'Le dashboard doit répondre en moins de cinq secondes sur le jeu synthétique de 100 annonces et 100 visites.',
        );
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            [
                'display_name' => ucfirst($roleName),
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    private function createListing(
        User $owner,
        string $status,
        string $availability,
        string $moderation,
    ): Listing {
        return Listing::query()->create([
            'owner_id' => $owner->id,
            'title' => 'Annonce de test du dashboard',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'province' => 'Nord-Kivu',
            'city' => 'Goma',
            'published_at' => $status === 'published' ? now() : null,
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce immobilière utilisée pour les tests du dashboard.',
            'status' => $status,
            'availability_status' => $availability,
            'moderation_status' => $moderation,
        ]);
    }
}
