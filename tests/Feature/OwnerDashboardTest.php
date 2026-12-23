<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\AnnonceImage;
use App\Models\ListingReview;
use App\Models\User;
use App\Models\Visit;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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
        $removed = $this->createListing($ownerA, 'published', 'available');
        $removed->update([
            'moderation_status' => 'removed',
            'moderation_reason' => 'Annonce non conforme aux règles de publication.',
        ]);
        $this->createListing($ownerB, 'published', 'available');

        Sanctum::actingAs($ownerA);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.total_annonces', 5)
            ->assertJsonPath('data.statistics.logements_disponibles', 1)
            ->assertJsonPath('data.statistics.annonces_brouillon', 1)
            ->assertJsonPath('data.statistics.annonces_a_corriger', 2)
            ->assertJsonPath('data.statistics.logements_loues', 1)
            ->assertJsonCount(5, 'data.dernieres_annonces')
            ->assertJsonPath('data.dernieres_annonces.0.owner_id', $ownerA->id)
            ->assertJsonFragment(['status' => 'draft'])
            ->assertJsonFragment(['moderation_status' => 'flagged'])
            ->assertJsonFragment(['moderation_status' => 'removed']);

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
        Storage::fake('public');
        $photoPath = 'annonces/test/maison-visite.jpg';
        Storage::disk('public')->put($photoPath, 'demo-image-content');
        AnnonceImage::create([
            'annonce_id' => $listing->id,
            'position' => 0,
            'image_path' => $photoPath,
            'mime_type' => 'image/jpeg',
            'file_size' => Storage::disk('public')->size($photoPath),
        ]);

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
        $listing->delete();

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.visites_en_attente', 2)
            ->assertJsonPath('data.statistics.visites_aujourdhui', 1)
            ->assertJsonPath('data.statistics.visites_a_venir', 1)
            ->assertJsonCount(2, 'data.demandes_en_attente')
            ->assertJsonCount(1, 'data.visites_aujourdhui')
            ->assertJsonCount(1, 'data.prochaines_visites')
            ->assertJsonCount(1, 'data.visites_recentes')
            ->assertJsonCount(7, 'data.evolution_visites')
            ->assertJsonPath('data.evolution_visites.6.count', 5)
            ->assertJsonPath('data.demandes_en_attente.0.tenant.name', $tenant->name)
            ->assertJsonPath('data.demandes_en_attente.0.listing.title', 'Annonce de test')
            ->assertJsonPath(
                'data.demandes_en_attente.0.listing.photo_url',
                Storage::disk('public')->url($photoPath),
            )
            ->assertJsonPath(
                'data.visites_recentes.0.listing.photo_url',
                Storage::disk('public')->url($photoPath),
            )
            ->assertJsonMissingPath('data.demandes_en_attente.0.tenant.phone')
            ->assertJsonMissingPath('data.demandes_en_attente.0.message')
            ->assertJsonMissingPath('data.demandes_en_attente.0.owner_id');
    }


    public function test_review_statistics_include_only_published_reviews_for_owned_listings(): void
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
        $otherOwner = User::factory()->create();
        $otherOwner->roles()->attach($ownerRole);
        $tenantA = User::factory()->create();
        $tenantA->roles()->attach($tenantRole);
        $tenantB = User::factory()->create();
        $tenantB->roles()->attach($tenantRole);
        $tenantC = User::factory()->create();
        $tenantC->roles()->attach($tenantRole);

        $ownedListing = $this->createListing($owner, 'published', 'available');
        $otherListing = $this->createListing($otherOwner, 'published', 'available');

        $publishedVisit = $this->createVisit($ownedListing, $tenantA, $owner, 'completed');
        ListingReview::create([
            'listing_id' => $ownedListing->id,
            'tenant_id' => $tenantA->id,
            'visit_id' => $publishedVisit->id,
            'rating' => 4,
            'content' => 'Avis publié.',
            'status' => 'published',
        ]);

        $hiddenVisit = $this->createVisit($ownedListing, $tenantB, $owner, 'completed');
        ListingReview::create([
            'listing_id' => $ownedListing->id,
            'tenant_id' => $tenantB->id,
            'visit_id' => $hiddenVisit->id,
            'rating' => 1,
            'content' => 'Avis non publié.',
            'status' => 'hidden',
        ]);

        $otherVisit = $this->createVisit($otherListing, $tenantC, $otherOwner, 'completed');
        ListingReview::create([
            'listing_id' => $otherListing->id,
            'tenant_id' => $tenantC->id,
            'visit_id' => $otherVisit->id,
            'rating' => 5,
            'content' => 'Avis autre propriétaire.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistics.avis_total', 2)
            ->assertJsonPath('data.statistics.avis_publies', 1)
            ->assertJsonPath('data.statistics.note_moyenne', 4)
            ->assertJsonPath('data.statistics.avis_sans_reponse', 1)
            ->assertJsonCount(1, 'data.avis_recents');
    }

    public function test_inactive_owner_cannot_open_owner_dashboard(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $owner->forceFill(['is_active' => false])->save();

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')->assertForbidden();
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


    public function test_inactive_owner_cannot_access_dashboard(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $owner = User::factory()->create(['is_active' => false]);
        $owner->roles()->attach($ownerRole);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')->assertForbidden();
    }



    public function test_quality_checklist_action_always_has_a_real_destination(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $ownerWithoutListings = User::factory()->create();
        $ownerWithoutListings->roles()->attach($ownerRole);
        $ownerWithDraft = User::factory()->create();
        $ownerWithDraft->roles()->attach($ownerRole);
        $draft = $this->createListing($ownerWithDraft, 'draft', 'available');

        Sanctum::actingAs($ownerWithoutListings);
        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.steps.1.action', 'create_listing')
            ->assertJsonPath('data.onboarding.steps.1.listing_id', null)
            ->assertJsonPath('data.onboarding.steps.3.action', 'create_listing')
            ->assertJsonPath('data.onboarding.steps.3.listing_id', null);

        Sanctum::actingAs($ownerWithDraft);
        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.steps.1.action', 'listing_detail')
            ->assertJsonPath('data.onboarding.steps.1.listing_id', $draft->id)
            ->assertJsonPath('data.onboarding.steps.3.action', 'listing_detail')
            ->assertJsonPath('data.onboarding.steps.3.listing_id', $draft->id);
    }

    public function test_dashboard_does_not_advertise_an_unimplemented_owner_verification_action(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $owner = User::factory()->create(['email_verified_at' => null]);
        $owner->roles()->attach($ownerRole);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonMissing(['id' => 'email_verified'])
            ->assertJsonMissing(['id' => 'owner_email_unverified']);
    }

    public function test_onboarding_dismissal_and_reopening_are_persisted(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Proprietaire',
            'is_active' => true,
        ]);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $owner->profile()->create([]);

        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/proprietaire/onboarding/dismiss')->assertOk();
        $this->assertNotNull($owner->fresh()->profile?->owner_onboarding_dismissed_at);
        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.dismissed', true);

        $this->postJson('/api/v1/proprietaire/onboarding/reopen')->assertOk();
        $this->assertNull($owner->fresh()->profile?->owner_onboarding_dismissed_at);
        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.dismissed', false);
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
