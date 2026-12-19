<?php

namespace Tests\Feature;

use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\OwnerVerification\OwnerVerificationCase;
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

        OwnerVerificationCase::create([
            'owner_id' => $this->owner->id,
            'reference' => 'OV-TEST-' . $this->owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $clientRole = Role::firstOrCreate(['name' => 'client'], ['display_name' => 'Client']);
        $this->legacyClient = User::factory()->create(['is_active' => true]);
        $this->legacyClient->roles()->attach($clientRole);
    }

    public function test_suspended_verified_owner_listings_are_hidden_from_the_public_catalog(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison propriétaire suspendu',
            'property_type' => 'house',
            'neighborhood' => 'Mabanga',
            'monthly_rent' => 190,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce d’un compte suspendu.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->owner->update(['account_status' => 'suspended']);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonMissing(['id' => $listing->id]);
    }

    public function test_new_pending_reverification_supersedes_the_previous_public_approval(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison approuvée avant réexamen',
            'property_type' => 'house',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Cette annonce doit être masquée pendant le nouveau contrôle.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonFragment(['id' => $listing->id]);

        OwnerVerificationCase::create([
            'owner_id' => $this->owner->id,
            'reference' => 'OV-RECHECK-' . $this->owner->id,
            'representation_type' => 'owner',
            'status' => 'draft',
            'identity_status' => 'pending',
            'authority_status' => 'pending',
        ]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonMissing(['id' => $listing->id]);
    }

    public function test_public_catalog_only_returns_published_listings(): void
    {
        $unverifiedOwner = User::factory()->create(['is_active' => true]);
        $unverifiedOwner->roles()->attach(Role::where('name', 'owner')->firstOrFail()->id);
        Listing::create([
            'owner_id' => $unverifiedOwner->id,
            'title' => 'Annonce publiée par un propriétaire non vérifié',
            'property_type' => 'house',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 160,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Cette annonce ne doit pas apparaître au public.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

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
            ->assertJsonMissingPath('data.0.proprietaire')
            ->assertJsonMissingPath('data.0.owner_id')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.has_more', false);
    }


    public function test_legacy_seller_role_is_treated_as_owner_for_public_listing_visibility(): void
    {
        $sellerRole = Role::firstOrCreate(
            ['name' => 'seller'],
            ['display_name' => 'Propriétaire historique', 'is_active' => true],
        );
        $legacyOwner = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $legacyOwner->roles()->attach($sellerRole);

        OwnerVerificationCase::create([
            'owner_id' => $legacyOwner->id,
            'reference' => 'OV-LEGACY-' . $legacyOwner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);

        Listing::create([
            'owner_id' => $legacyOwner->id,
            'title' => 'Maison propriétaire historique',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce d’un ancien compte vendeur.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Maison propriétaire historique');
    }


    public function test_admin_deactivation_hides_owner_listings_without_unpublishing_them(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison du propriétaire',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement publié avant la désactivation.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'is_active' => true],
        );
        $admin = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $admin->roles()->attach($adminRole);

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/users/'.$this->owner->id.'/deactivate')
            ->assertOk();

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->postJson('/api/v1/admin/users/'.$this->owner->id.'/activate')
            ->assertOk();

        $this->getJson('/api/v1/annonces')
            ->assertOk()
            ->assertJsonCount(1, 'data');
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

        $this->getJson('/api/v1/annonces?quartier=Himbi&loyer_max=200&currency=USD&chambres=3&property_type=house')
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

        $this->getJson('/api/v1/annonces?neighborhood=Himbi&monthly_rent_max=200&currency=USD&bedrooms=3')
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

        $this->getJson('/api/v1/annonces?sort=rent_asc&currency=USD')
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
        $this->getJson('/api/v1/annonces?quartier='.str_repeat('a', 151).'&loyer_max=0&currency=USD&chambres=0&property_type=castle&page=0&per_page=51')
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
            ->assertJsonPath('data.is_favorite', true)
            ->assertJsonPath('data.created', true);
        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.created', false);

        $this->assertDatabaseCount('listing_favorites', 1);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id);

        Sanctum::actingAs($this->owner);
        $this->patchJson('/api/v1/owner/listings/'.$listing->id.'/availability', [
            'availability_status' => 'rented',
        ])
            ->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.created', false);
        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.availability_status', 'rented')
            ->assertJsonPath('data.0.proprietaire.telephone', null)
            ->assertJsonFragment(['favorite_ids' => [$listing->id]]);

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


    public function test_favorites_are_paginated_and_bulk_delete_is_scoped_to_authenticated_tenant(): void
    {
        $first = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Premier logement',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement public.',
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
            'description' => 'Autre logement public.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $this->tenant->listingFavorites()->create(['listing_id' => $first->id]);
        $this->tenant->listingFavorites()->create(['listing_id' => $second->id]);
        $this->otherTenant->listingFavorites()->create(['listing_id' => $first->id]);

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/me/favoris?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('pagination.has_more', true)
            ->assertJsonCount(2, 'pagination.favorite_ids')
            ->assertJsonMissingPath('data.0.owner_id')
            ->assertJsonMissingPath('data.0.moderation_status')
            ->assertJsonMissingPath('data.0.moderation_reason')
            ->assertJsonMissingPath('data.0.archived_at')
            ->assertJsonStructure(['data' => [['favorited_at']]]);

        $this->getJson('/api/v1/me/favoris?page=0')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 1);

        $this->deleteJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseCount('listing_favorites', 1);
        $this->assertDatabaseHas('listing_favorites', [
            'user_id' => $this->otherTenant->id,
            'listing_id' => $first->id,
        ]);
    }


    public function test_favorites_support_server_side_status_filters_sorting_and_counts(): void
    {
        $expensive = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement cher',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $affordable = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement abordable',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 100,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $cdf = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement en francs congolais',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 500000,
            'currency' => 'CDF',
            'bedrooms' => 2,
            'description' => 'Logement avec loyer en francs congolais.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $rented = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement loué',
            'neighborhood' => 'Mabanga',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement déjà loué.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        foreach ([$expensive, $affordable, $rented, $cdf] as $listing) {
            $this->tenant->listingFavorites()->create(['listing_id' => $listing->id]);
        }

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/me/favoris?sort=rent_asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $cdf->id)
            ->assertJsonPath('data.1.id', $affordable->id);

        $this->getJson('/api/v1/me/favoris?sort=rent_desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $cdf->id)
            ->assertJsonPath('data.1.id', $expensive->id);

        $this->getJson('/api/v1/me/favoris?availability_status=rented')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rented->id)
            ->assertJsonPath('pagination.filter_counts.all', 4)
            ->assertJsonPath('pagination.filter_counts.available', 3)
            ->assertJsonPath('pagination.filter_counts.rented', 1);

        $this->getJson('/api/v1/me/favoris?sort=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);
    }

    public function test_favorite_addition_rejects_hidden_or_inactive_owner_listings(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Annonce en modération',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce non visible.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'pending',
        ]);

        Sanctum::actingAs($this->tenant);

        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertUnprocessable();
        $this->assertDatabaseCount('listing_favorites', 0);

        $listing->update(['moderation_status' => 'normal']);
        $this->owner->update(['is_active' => false]);

        $this->putJson('/api/v1/me/favoris/'.$listing->id)
            ->assertUnprocessable();
        $this->assertDatabaseCount('listing_favorites', 0);

        $this->owner->update(['is_active' => true]);
        $rentedListing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement déjà loué',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 220,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce déjà louée.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        $this->putJson('/api/v1/me/favoris/'.$rentedListing->id)
            ->assertUnprocessable();
        $this->assertDatabaseCount('listing_favorites', 0);
    }


    public function test_hidden_existing_favorite_is_not_exposed_but_can_be_removed_after_soft_delete(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Logement devenu privé',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce retirée.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $this->tenant->listingFavorites()->create(['listing_id' => $listing->id]);

        $this->owner->update(['is_active' => false]);
        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_unavailable', true)
            ->assertJsonPath('data.0.title', 'Annonce momentanément indisponible')
            ->assertJsonPath('pagination.favorite_ids', [])
            ->assertJsonPath('pagination.filter_counts.all', 1)
            ->assertJsonPath('pagination.filter_counts.available', 0)
            ->assertJsonPath('pagination.filter_counts.rented', 0)
            ->assertJsonMissingPath('data.0.owner_id')
            ->assertJsonMissingPath('data.0.moderation_reason');
        $this->assertDatabaseHas('listing_favorites', [
            'user_id' => $this->tenant->id,
            'listing_id' => $listing->id,
        ]);

        $this->owner->update(['is_active' => true]);
        $listing->delete();

        $this->getJson('/api/v1/me/favoris')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_unavailable', true);

        $this->deleteJson('/api/v1/me/favoris/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('data.is_favorite', false);
        $this->assertDatabaseMissing('listing_favorites', [
            'user_id' => $this->tenant->id,
            'listing_id' => $listing->id,
        ]);
    }

    public function test_favorites_endpoint_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/v1/me/favoris')->assertUnauthorized();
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
    public function test_public_text_search_and_currency_filter_only_return_matching_available_listings(): void
    {
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison moderne à Himbi',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Grande terrasse et jardin.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison moderne en CDF',
            'property_type' => 'house',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180000,
            'currency' => 'CDF',
            'bedrooms' => 3,
            'description' => 'Maison avec terrasse.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison moderne déjà louée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce indisponible.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        $this->getJson('/api/v1/annonces?q=moderne&currency=USD&loyer_max=200')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Maison moderne à Himbi')
            ->assertJsonMissingPath('data.0.proprietaire')
            ->assertJsonPath('pagination.total', 1);

        $this->getJson('/api/v1/annonces?q=terrasse&currency=CDF')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.currency', 'CDF');
    }


    public function test_public_text_search_recognizes_property_type_labels(): void
    {
        $apartment = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Bien locatif lumineux',
            'property_type' => 'apartment',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 210,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Un logement calme et bien entretenu.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces?q=Appartement')
            ->assertOk()
            ->assertJsonPath('data.0.id', $apartment->id);

        $this->getJson('/api/v1/annonces/suggestions?q=App')
            ->assertOk()
            ->assertJsonPath('data.property_types.0.value', 'apartment')
            ->assertJsonPath('data.listings.0.id', $apartment->id);
    }

    public function test_public_search_interprets_property_type_and_neighborhood_phrase(): void
    {
        $villaInHimbi = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Bien locatif moderne',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 280,
            'currency' => 'USD',
            'bedrooms' => 4,
            'description' => 'Maison spacieuse avec terrasse.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Villa à Katindo',
            'property_type' => 'villa',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 260,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces?q=Villa%20%C3%A0%20Himbi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $villaInHimbi->id);

        $this->getJson('/api/v1/annonces/suggestions?q=Villa%20%C3%A0%20Himbi')
            ->assertOk()
            ->assertJsonPath('data.neighborhoods.0.label', 'Himbi')
            ->assertJsonPath('data.property_types.0.value', 'villa')
            ->assertJsonPath('data.listings.0.id', $villaInHimbi->id);

        $this->getJson('/api/v1/annonces?q=Villa%20a%20Himbi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $villaInHimbi->id);

        $this->getJson('/api/v1/annonces?q=Je%20cherche%20une%20villa%20%C3%A0%20Himbi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $villaInHimbi->id);
    }

    public function test_public_catalog_prioritizes_title_matches_for_relevance_sort(): void
    {
        $neighborhoodMatch = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison familiale',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $titleMatch = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement à Himbi',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 220,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Logement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $this->getJson('/api/v1/annonces?q=Himbi&sort=relevance')
            ->assertOk()
            ->assertJsonPath('data.0.id', $titleMatch->id)
            ->assertJsonPath('data.1.id', $neighborhoodMatch->id);
    }

    public function test_public_catalog_supports_minimum_bedroom_mode_and_requires_currency_for_rent_filters(): void
    {
        foreach ([2, 3, 4] as $bedrooms) {
            Listing::create([
                'owner_id' => $this->owner->id,
                'title' => 'Maison '.$bedrooms.' chambres',
                'property_type' => 'house',
                'neighborhood' => 'Himbi',
                'monthly_rent' => 180 + $bedrooms,
                'currency' => 'USD',
                'bedrooms' => $bedrooms,
                'description' => 'Logement disponible.',
                'status' => 'published',
                'availability_status' => 'available',
            ]);
        }

        $this->getJson('/api/v1/annonces?chambres=3&bedrooms_mode=minimum')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.total', 2);

        $this->getJson('/api/v1/annonces?loyer_max=250')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency']);

        $this->getJson('/api/v1/annonces?sort=rent_asc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency']);
    }

    public function test_public_suggestions_only_include_catalog_visible_listings(): void
    {
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement moderne à Himbi',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 220,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement avec balcon.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement moderne loué',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement indisponible.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        $this->getJson('/api/v1/annonces/suggestions?q=Him')
            ->assertOk()
            ->assertJsonPath('data.neighborhoods.0.label', 'Himbi')
            ->assertJsonCount(1, 'data.listings')
            ->assertJsonPath('data.listings.0.title', 'Appartement moderne à Himbi')
            ->assertJsonMissingPath('data.listings.0.owner_id')
            ->assertJsonMissingPath('data.listings.0.owner_phone');

        $this->getJson('/api/v1/annonces/suggestions')
            ->assertOk()
            ->assertJsonPath('data.popular_searches.0.query', 'Himbi')
            ->assertJsonPath('data.popular_searches.0.count', 1);

        $this->getJson('/api/v1/annonces/suggestions?q=H')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);
    }

}
