<?php

namespace Tests\Feature;

use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ListingFavoriteAndPublicApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $tenant;

    private User $otherTenant;

    private User $legacyClient;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);
        $this->owner->profile()->create([
            'first_name' => 'Jean',
            'last_name' => 'Kambale',
            'phone' => '+243810000000',
            'public_phone' => '+243810000000',
            'contact_phone_visible' => true,
        ]);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $clientRole = Role::firstOrCreate(['name' => 'client'], ['display_name' => 'Client']);
        $this->legacyClient = User::factory()->create(['is_active' => true]);
        $this->legacyClient->roles()->attach($clientRole);
    }

    public function test_public_catalog_only_returns_published_listings(): void
    {
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement publié',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible.',
            'status' => 'published',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement loué',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Appartement déjà loué.',
            'status' => 'rented',
        ]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Appartement publié')
            ->assertJsonPath('data.0.proprietaire.nom', 'Jean Kambale')
            ->assertJsonPath('data.0.proprietaire.telephone', '+243810000000')
            ->assertJsonMissingPath('data.0.owner_id')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.has_more', false);
    }

    public function test_public_owners_group_visible_homes_and_hide_owners_without_available_listings(): void
    {
        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Propriétaire'],
        );
        $ownerWithoutAvailableListings = User::factory()->create(['is_active' => true]);
        $ownerWithoutAvailableListings->roles()->attach($ownerRole);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement du propriétaire',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison du même propriétaire',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $ownerWithoutAvailableListings->id,
            'title' => 'Annonce louée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce non disponible.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        $this->getJson('/api/v1/proprietaires')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Jean Kambale')
            ->assertJsonPath('data.0.listings_count', 2)
            ->assertJsonPath('pagination.total', 1);

        $this->getJson('/api/v1/proprietaires/'.$this->owner->id)
            ->assertOk()
            ->assertJsonPath('data.proprietaire.id', $this->owner->id)
            ->assertJsonPath('data.proprietaire.listings_count', 2)
            ->assertJsonCount(2, 'data.annonces');

        $this->getJson('/api/v1/proprietaires/'.$ownerWithoutAvailableListings->id)
            ->assertNotFound();
    }

    public function test_public_catalog_combines_filters_and_excludes_rented_listings(): void
    {
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison correspondant aux filtres',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison correspondant aux trois filtres.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison trop chère',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 260,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison ne correspondant pas au loyer.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison louée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison déjà louée.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement correspondant aux autres filtres',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Appartement correspondant aux filtres sauf au type.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces?quartier=Himbi&loyer_max=200&chambres=3&property_type=house')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Maison correspondant aux filtres');
    }

    public function test_public_catalog_preserves_legacy_filter_parameter_names(): void
    {
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison compatible',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces?neighborhood=Himbi&monthly_rent_max=200&bedrooms=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Maison compatible');
    }

    public function test_public_catalog_sorts_results_for_home_sections(): void
    {
        $affordable = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Loyer abordable',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 100,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison abordable.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $popular = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison populaire',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison populaire.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $newest = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Nouvelle maison',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 500,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison publiée récemment.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $this->tenant->listingFavorites()->create(['listing_id' => $popular->id]);
        $this->otherTenant->listingFavorites()->create(['listing_id' => $popular->id]);

        $this->getJson('/api/v1/annonces?sort=rent_asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $affordable->id);

        $this->getJson('/api/v1/annonces?sort=popular')
            ->assertOk()
            ->assertJsonPath('data.0.id', $popular->id);

        $this->getJson('/api/v1/annonces?sort=recent')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newest->id);
    }

    public function test_public_catalog_rejects_invalid_filters_and_pagination(): void
    {
        $this->getJson('/api/v1/annonces?quartier='.str_repeat('a', 151).'&loyer_max=0&chambres=0&property_type=castle&page=0&per_page=51')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'quartier',
                'loyer_max',
                'chambres',
                'property_type',
                'page',
                'per_page',
            ]);

        $this->getJson('/api/v1/annonces?sort=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);
    }

    public function test_public_catalog_excludes_listings_from_inactive_owners(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison propriétaire désactivé',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Cette annonce ne doit plus être publique.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->owner->update(['is_active' => false]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/annonces/'.$listing->id)
            ->assertNotFound();
    }

    public function test_published_detail_exposes_owner_contact_but_rented_detail_is_not_found(): void
    {
        $published = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison disponible',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/annonces/'.$published->id)
            ->assertOk()
            ->assertJsonPath('data.proprietaire.nom', 'Jean Kambale')
            ->assertJsonPath('data.proprietaire.telephone', '+243810000000');

        $this->owner->profile()->update(['contact_phone_visible' => false]);
        $this->getJson('/api/v1/annonces/'.$published->id)
            ->assertOk()
            ->assertJsonPath('data.proprietaire.telephone', null);

        $published->update(['availability_status' => 'rented']);

        $this->getJson('/api/v1/annonces/'.$published->id)
            ->assertNotFound();
    }

    public function test_public_listing_detail_includes_ordered_gallery_and_favorite_count(): void
    {
        Storage::fake('public');
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Villa avec plusieurs photos',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 450,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Villa disponible avec plusieurs pièces.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        AnnonceImage::create([
            'annonce_id' => $listing->id,
            'position' => 1,
            'image_path' => 'listings/'.$listing->id.'/second.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 10,
        ]);
        AnnonceImage::create([
            'annonce_id' => $listing->id,
            'position' => 0,
            'image_path' => 'listings/'.$listing->id.'/cover.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 10,
        ]);
        ListingFavorite::create([
            'user_id' => $this->tenant->id,
            'listing_id' => $listing->id,
        ]);

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/annonces/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.property_type', 'villa')
            ->assertJsonPath('data.photo.url', Storage::disk('public')->url('listings/'.$listing->id.'/cover.jpg'))
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonPath('data.photos.0.url', Storage::disk('public')->url('listings/'.$listing->id.'/cover.jpg'))
            ->assertJsonPath('data.favorites_count', 1);
    }

    public function test_tenant_favorite_is_idempotent_and_isolated(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison favorite',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison familiale.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->tenant);

        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.is_favorite', true);
        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk();

        $this->assertDatabaseCount('listing_favorites', 1);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id)
            ->assertJsonMissingPath('data.0.owner_id')
            ->assertJsonPath('data.0.proprietaire', null)
            ->assertJsonMissingPath('data.0.moderation_status');

        Sanctum::actingAs($this->owner);
        $this->patchJson('/api/v1/owner/listings/'.$listing->id.'/availability', [
            'availability_status' => 'rented',
        ])
            ->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.availability_status', 'rented');

        Sanctum::actingAs($this->otherTenant);
        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->tenant);
        $this->deleteJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.is_favorite', false);
        $this->assertDatabaseCount('listing_favorites', 0);
    }

    public function test_favorites_hide_unpublished_and_removed_listings(): void
    {
        $visible = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Annonce publiée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce publiée.',
            'status' => 'published',
        ]);
        $draft = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Brouillon',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Brouillon privé.',
            'status' => 'draft',
        ]);
        $removed = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Annonce retirée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce retirée de la publication.',
            'status' => 'published',
            'moderation_status' => 'removed',
        ]);

        $this->tenant->listingFavorites()->createMany([
            ['listing_id' => $visible->id],
            ['listing_id' => $draft->id],
            ['listing_id' => $removed->id],
        ]);

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_tenant_can_clear_all_favorites_without_affecting_another_tenant(): void
    {
        $first = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Premier logement',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Premier logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $second = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Deuxième logement',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 220,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Deuxième logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->tenant->listingFavorites()->createMany([
            ['listing_id' => $first->id],
            ['listing_id' => $second->id],
        ]);
        $this->otherTenant->listingFavorites()->create([
            'listing_id' => $first->id,
        ]);

        Sanctum::actingAs($this->tenant);

        $this->deleteJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 2)
            ->assertJsonPath('data.is_empty', true);

        $this->assertDatabaseMissing('listing_favorites', [
            'user_id' => $this->tenant->id,
        ]);
        $this->assertDatabaseHas('listing_favorites', [
            'user_id' => $this->otherTenant->id,
            'listing_id' => $first->id,
        ]);

        $this->deleteJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 0);
    }

    public function test_tenant_cannot_favorite_a_listing_that_is_not_publicly_available(): void
    {
        $unavailable = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement déjà loué',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement déjà loué.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        Sanctum::actingAs($this->tenant);

        $this->putJson('/api/v1/me/favoris/'.$unavailable->id)
            ->assertUnprocessable();

        $this->assertDatabaseMissing('listing_favorites', [
            'user_id' => $this->tenant->id,
            'listing_id' => $unavailable->id,
        ]);
    }

    public function test_legacy_client_role_can_list_and_manage_listing_favorites(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement pour client historique',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible pour un client.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->legacyClient);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.is_favorite', true);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id);
    }

    public function test_owner_cannot_manage_tenant_favorites(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison protégée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison familiale.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/me/favoris')->assertForbidden();
        $this->putJson('/api/v1/me/favoris/'.$listing->id)->assertForbidden();
        $this->deleteJson('/api/v1/me/favoris/'.$listing->id)->assertForbidden();
        $this->deleteJson('/api/v1/me/favoris')->assertForbidden();
    }

    public function test_favorite_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/me/favoris')->assertUnauthorized();
        $this->putJson('/api/v1/me/favoris/1')->assertUnauthorized();
        $this->deleteJson('/api/v1/me/favoris/1')->assertUnauthorized();
        $this->deleteJson('/api/v1/me/favoris')->assertUnauthorized();
    }

    public function test_owner_can_change_only_its_listing_availability(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison disponible',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison familiale.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/owner/listings/'.$listing->id.'/availability', [
            'availability_status' => 'rented',
        ])
            ->assertOk()
            ->assertJsonPath('data.availability_status', 'rented');

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->patchJson('/api/v1/owner/listings/'.$listing->id.'/availability', [
            'availability_status' => 'available',
        ])
            ->assertOk()
            ->assertJsonPath('data.availability_status', 'available');
    }
}
