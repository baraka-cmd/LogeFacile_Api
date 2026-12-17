<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\Visit;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_dashboard_uses_authenticated_owner_and_aggregates_only_his_listings(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);

        $ownerA = User::factory()->create();
        $ownerA->roles()->attach($ownerRole);
        $ownerB = User::factory()->create();
        $ownerB->roles()->attach($ownerRole);
        $tenant = User::factory()->create();
        $tenant->roles()->attach($tenantRole);

        $this->createListing($ownerA, 'published', 'available');
        $this->createListing($ownerA, 'published', 'rented');
        $this->createListing($ownerA, 'draft', 'available');
        $flagged = $this->createListing($ownerA, 'published', 'available');
        $flagged->update(['moderation_status' => 'flagged']);
        $this->createListing($ownerB, 'published', 'available');

        Sanctum::actingAs($ownerA);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.total_annonces', 4)
            ->assertJsonPath('data.statistics.logements_disponibles', 1)
            ->assertJsonPath('data.statistics.annonces_brouillon', 1)
            ->assertJsonPath('data.statistics.annonces_a_corriger', 1)
            ->assertJsonPath('data.statistics.logements_loues', 1)
            ->assertJsonCount(4, 'data.dernieres_annonces')
            ->assertJsonPath('data.dernieres_annonces.0.owner_id', $ownerA->id)
            ->assertJsonFragment(['status' => 'draft'])
            ->assertJsonFragment(['moderation_status' => 'flagged']);

        Sanctum::actingAs($tenant);
        $this->getJson('/api/v1/proprietaire/dashboard')->assertForbidden();
    }



    public function test_dashboard_separates_pending_today_upcoming_and_recent_visits(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);

        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $tenant = User::factory()->create();
        $tenant->roles()->attach($tenantRole);
        $listing = $this->createListing($owner, 'published', 'available');

        $this->createVisit($listing, $tenant, $owner, 'pending');
        $this->createVisit(
            $listing,
            $tenant,
            $owner,
            'reschedule_pending',
            proposedBy: $tenant->id,
        );
        $this->createVisit(
            $listing,
            $tenant,
            $owner,
            'confirmed',
            scheduledAt: now()->startOfDay()->addHours(10),
        );
        $this->createVisit(
            $listing,
            $tenant,
            $owner,
            'confirmed',
            scheduledAt: now()->startOfDay()->addDay()->addHours(10),
        );
        $this->createVisit(
            $listing,
            $tenant,
            $owner,
            'completed',
            scheduledAt: now()->subDay(),
        );

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.visites_en_attente', 2)
            ->assertJsonPath('data.statistics.visites_aujourdhui', 1)
            ->assertJsonPath('data.statistics.visites_a_venir', 1)
            ->assertJsonCount(2, 'data.demandes_en_attente')
            ->assertJsonCount(1, 'data.visites_aujourdhui')
            ->assertJsonCount(1, 'data.prochaines_visites')
            ->assertJsonCount(1, 'data.visites_recentes');
    }

    public function test_seller_only_account_cannot_use_owner_dashboard(): void
    {
        $sellerRole = Role::create([
            'name' => 'seller',
            'display_name' => 'Vendeur',
            'is_active' => true,
        ]);
        $seller = User::factory()->create();
        $seller->roles()->attach($sellerRole);

        Sanctum::actingAs($seller);

        $this->getJson('/api/v1/proprietaire/dashboard')->assertForbidden();
    }

    public function test_owner_onboarding_reopen_route_is_registered_once(): void
    {
        $matchingRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => $route->uri() === 'api/v1/proprietaire/onboarding/reopen'
                && in_array('POST', $route->methods(), true));

        $this->assertCount(1, $matchingRoutes);
    }


    private function createVisit(
        Listing $listing,
        User $tenant,
        User $owner,
        string $status,
        ?int $proposedBy = null,
        $scheduledAt = null,
    ): Visit {
        return Visit::create([
            'reference' => strtoupper(bin2hex(random_bytes(8))),
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDay(),
            'proposed_by' => $proposedBy,
            'scheduled_at' => $scheduledAt,
            'status' => $status,
        ]);
    }

    private function createListing(
        User $owner,
        string $status,
        string $availability,
    ): Listing {
        return Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Annonce de test',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce immobilière de test.',
            'status' => $status,
            'availability_status' => $availability,
            'moderation_status' => 'normal',
        ]);
    }
}
