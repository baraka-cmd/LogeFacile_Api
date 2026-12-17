<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\User;
use App\Models\User\Role;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['tenant', 'owner'] as $roleName) {
            Role::create([
                'name' => $roleName,
                'display_name' => $roleName === 'tenant' ? 'Locataire' : 'Propriétaire',
                'is_active' => true,
                'is_system' => true,
            ]);
        }
    }

    public function test_profile_summary_requires_authentication(): void
    {
        $this->getJson('/api/v1/me/profile-summary')->assertUnauthorized();
    }

    public function test_tenant_summary_uses_authenticated_user_and_real_activity_counts(): void
    {
        $tenant = User::factory()->create();
        $otherTenant = User::factory()->create();
        $owner = User::factory()->create();
        $tenant->roles()->attach(Role::where('name', 'tenant')->value('id'));
        $otherTenant->roles()->attach(Role::where('name', 'tenant')->value('id'));
        $owner->roles()->attach(Role::where('name', 'owner')->value('id'));

        $listing = $this->createListing($owner);
        $otherListingA = $this->createListing($owner);
        $otherListingB = $this->createListing($owner);
        $tenant->listingFavorites()->create(['listing_id' => $listing->id]);
        $otherTenant->listingFavorites()->create(['listing_id' => $otherListingA->id]);
        $otherTenant->listingFavorites()->create(['listing_id' => $otherListingB->id]);

        Visit::create([
            'reference' => 'VIS-PROFILE-TENANT-001',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'pending',
        ]);
        foreach ([$otherListingA, $otherListingB] as $index => $otherListing) {
            Visit::create([
                'reference' => 'VIS-PROFILE-OTHER-'.($index + 1),
                'listing_id' => $otherListing->id,
                'tenant_id' => $otherTenant->id,
                'owner_id' => $owner->id,
                'requested_for' => now()->addDays($index + 2),
                'status' => 'pending',
            ]);
        }

        Sanctum::actingAs($tenant);

        $this->getJson('/api/v1/me/profile-summary?user_id='.$otherTenant->id)
            ->assertOk()
            ->assertJsonPath('data.role', 'tenant')
            ->assertJsonPath('data.activity.visits_total', 1)
            ->assertJsonPath('data.activity.visits_pending', 1)
            ->assertJsonPath('data.activity.favorites_total', 1)
            ->assertJsonMissingPath('data.activity.listings_total')
            ->assertJsonMissingPath('data.activity.reviews_received');
    }

    public function test_owner_summary_counts_only_his_listings_visits_and_published_reviews(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $tenant = User::factory()->create();
        $owner->roles()->attach(Role::where('name', 'owner')->value('id'));
        $otherOwner->roles()->attach(Role::where('name', 'owner')->value('id'));
        $tenant->roles()->attach(Role::where('name', 'tenant')->value('id'));

        $listing = $this->createListing($owner);
        $this->createListing($otherOwner);
        $otherListing = $this->createListing($otherOwner);
        $visit = Visit::create([
            'reference' => 'VIS-PROFILE-OWNER-001',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'completed',
            'completed_at' => now(),
        ]);
        ListingReview::create([
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'visit_id' => $visit->id,
            'rating' => 5,
            'content' => 'Visite conforme à la description.',
            'status' => 'published',
        ]);

        $otherVisit = Visit::create([
            'reference' => 'VIS-PROFILE-OTHER-OWNER-001',
            'listing_id' => $otherListing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $otherOwner->id,
            'requested_for' => now()->addDay(),
            'status' => 'completed',
            'completed_at' => now(),
        ]);
        ListingReview::create([
            'listing_id' => $otherListing->id,
            'tenant_id' => $tenant->id,
            'visit_id' => $otherVisit->id,
            'rating' => 4,
            'content' => 'Avis associé à un autre propriétaire.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/me/profile-summary')
            ->assertOk()
            ->assertJsonPath('data.role', 'owner')
            ->assertJsonPath('data.activity.listings_total', 1)
            ->assertJsonPath('data.activity.visits_received', 1)
            ->assertJsonPath('data.activity.reviews_received', 1)
            ->assertJsonMissingPath('data.activity.favorites_total');
    }

    public function test_profile_update_can_clear_an_optional_private_field(): void
    {
        $user = User::factory()->create();
        $user->profile()->create(['address' => 'Adresse privée à effacer']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/profile', ['address' => null])
            ->assertOk()
            ->assertJsonPath('data.profile.address', null);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'address' => null,
        ]);
    }

    private function createListing(User $owner): Listing
    {
        return Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison de test',
            'property_type' => 'house',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement de test pour le résumé du profil.',
            'status' => 'published',
            'moderation_status' => 'normal',
            'availability_status' => 'available',
        ]);
    }
}
