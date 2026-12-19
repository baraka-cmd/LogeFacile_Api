<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\Visit;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ListingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;
    private User $ownerB;
    private User $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);

        $this->ownerA = User::factory()->create(['is_active' => true]);
        $this->ownerA->roles()->attach($ownerRole);

        OwnerVerificationCase::create([
            'owner_id' => $this->ownerA->id,
            'reference' => 'OV-TEST-' . $this->ownerA->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);


        $this->ownerB = User::factory()->create(['is_active' => true]);
        $this->ownerB->roles()->attach($ownerRole);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        Storage::fake('public');
    }

    public function test_owner_can_create_and_list_only_its_listings(): void
    {
        Sanctum::actingAs($this->ownerA);

        $response = $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison moderne à louer',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres, salon et cuisine.',
            'owner_id' => $this->ownerB->id,
            'status' => 'rented',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.owner_id', $this->ownerA->id)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.property_type', 'villa')
            ->assertJsonPath('data.currency', 'USD');

        $this->getJson('/api/v1/owner/listings')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_owner_can_partially_update_and_cannot_change_status_via_general_update(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison à modifier',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->putJson('/api/v1/owner/listings/' . $listing->id, [
            'monthly_rent' => 175,
        ])
            ->assertOk()
            ->assertJsonPath('data.monthly_rent', 175)
            ->assertJsonPath('data.status', 'draft');

        $this->putJson('/api/v1/owner/listings/' . $listing->id, [
            'status' => 'published',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'monthly_rent' => 175,
            'status' => 'draft',
        ]);
    }

    public function test_owner_can_filter_its_listings_by_availability(): void
    {
        Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison disponible',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison actuellement disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison louée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison déjà louée.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/owner/listings?availability_status=rented')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Maison louée');
    }

    public function test_owner_cannot_modify_another_owner_listing(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->ownerB->id,
            'title' => 'Appartement de test',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement correctement décrit.',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->putJson('/api/v1/owner/listings/' . $listing->id, [
            'monthly_rent' => 250,
        ])->assertForbidden();
    }

    public function test_owner_cannot_delete_or_upload_photo_for_another_owner_listing(): void
    {
        $listing = Listing::create([
        'owner_id' => $this->ownerB->id,
        'title' => 'Appartement protégé',
        'neighborhood' => 'Katindo',
        'monthly_rent' => 200,
        'currency' => 'USD',
        'bedrooms' => 2,
        'description' => 'Appartement appartenant à un autre propriétaire.',
        'status' => 'draft',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->deleteJson('/api/v1/owner/listings/' . $listing->id)
        ->assertForbidden();

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
        'photo' => UploadedFile::fake()->image('house.jpg', 800, 600),
        ])
        ->assertForbidden();

        $this->assertDatabaseHas('annonces', [
        'id' => $listing->id,
        'owner_id' => $this->ownerB->id,
        ]);
    }

    public function test_validation_rejects_invalid_listing(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->postJson('/api/v1/owner/listings', [
            'title' => '',
            'neighborhood' => '',
            'monthly_rent' => 0,
            'bedrooms' => -1,
            'description' => '',
        ])->assertUnprocessable();
    }

    public function test_owner_cannot_create_listing_with_unknown_property_type(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison moderne à louer',
            'property_type' => 'castle',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres, salon et cuisine.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['property_type']);
    }

    public function test_tenant_cannot_create_listing(): void
    {
        Sanctum::actingAs($this->tenant);

        $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison moderne à louer',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres, salon et cuisine.',
        ])->assertForbidden();
    }

    public function test_owner_can_upload_replace_and_delete_photo(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison moderne à louer',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres, salon et cuisine.',
            'status' => 'draft',
        ]);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->image('house.jpg', 800, 600),
        ])->assertCreated();

        $listing->refresh();
        $this->assertNotNull($listing->image);

        $oldPath = $listing->image->image_path;
        Storage::disk('public')->assertExists($oldPath);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->image('house.png', 800, 600),
        ])->assertCreated();

        $listing->refresh();
        $this->assertNotSame($oldPath, $listing->image->image_path);
        Storage::disk('public')->assertMissing($oldPath);

        $this->deleteJson('/api/v1/owner/listings/' . $listing->id . '/photo')
            ->assertOk();

        $this->assertDatabaseMissing('annonce_images', ['annonce_id' => $listing->id]);
    }

    public function test_unverified_owner_cannot_publish_even_a_complete_listing(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->ownerB->id,
            'title' => 'Maison non vérifiée',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison complète mais propriétaire non vérifié.',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($this->ownerB);
        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->image('house.jpg', 800, 600),
        ])->assertCreated();

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_verification']);

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'status' => 'draft',
        ]);
    }

    public function test_owner_must_add_photo_before_publishing(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison à publier',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison prête à être publiée.',
            'status' => 'draft',
            'moderation_status' => 'compliant',
        ]);

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos']);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->image('house.jpg', 800, 600),
        ])
            ->assertCreated();

        $this->approveListingModeration($listing, $this->ownerA);

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/unpublish')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_seller_role_cannot_manage_owner_listings(): void
    {
        $sellerRole = Role::firstOrCreate(
            ['name' => 'seller'],
            ['display_name' => 'Vendeur'],
        );
        $seller = User::factory()->create(['is_active' => true]);
        $seller->roles()->attach($sellerRole);

        Sanctum::actingAs($seller);

        $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison moderne à louer',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres, salon et cuisine.',
        ])
            ->assertForbidden();
    }

    public function test_owner_must_upload_photo_before_publish_and_can_unpublish(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison à publier',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'draft',
            'moderation_status' => 'compliant',
        ]);

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos']);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->image('house.jpg', 800, 600),
        ])
            ->assertCreated();

        $this->approveListingModeration($listing, $this->ownerA);

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/unpublish')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_owner_can_soft_delete_own_listing(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison à supprimer',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'draft',
        ]);

        $this->deleteJson('/api/v1/owner/listings/' . $listing->id)
            ->assertOk();

        $this->assertSoftDeleted('annonces', ['id' => $listing->id]);
    }

    public function test_owner_cannot_upload_non_image_file(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison avec fichier invalide',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'draft',
        ]);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()->create(
                'document.pdf',
                10,
                'application/pdf',
            ),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_owner_cannot_upload_photo_larger_than_five_megabytes(): void
    {
        Sanctum::actingAs($this->ownerA);

        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison avec photo volumineuse',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'draft',
        ]);

        $this->post('/api/v1/owner/listings/' . $listing->id . '/photo', [
            'photo' => UploadedFile::fake()
                ->image('house.jpg', 800, 600)
                ->size(6000),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_owner_can_add_up_to_eight_listing_photos_and_rejects_more(): void
    {
        Sanctum::actingAs($this->ownerA);
        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison avec une galerie photos',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec plusieurs photos.',
            'status' => 'draft',
        ]);

        $firstPhotoId = null;
        for ($position = 0; $position < Listing::MAX_PHOTOS; $position++) {
            $response = $this->post('/api/v1/owner/listings/'.$listing->id.'/photos', [
                'photo' => UploadedFile::fake()->image("photo-{$position}.jpg", 800, 600),
            ])->assertCreated();
            $firstPhotoId ??= $response->json('data.photos.0.id');
        }

        $this->post('/api/v1/owner/listings/'.$listing->id.'/photos', [
            'photo' => UploadedFile::fake()->image('ninth-photo.jpg', 800, 600),
        ])->assertUnprocessable()->assertJsonValidationErrors(['photo']);

        $this->getJson('/api/v1/owner/listings/'.$listing->id)
            ->assertOk()
            ->assertJsonCount(Listing::MAX_PHOTOS, 'data.photos')
            ->assertJsonPath('data.photos.0.id', $firstPhotoId)
            ->assertJsonPath('data.photos.0.position', 0)
            ->assertJsonPath('data.photos.7.position', 7);

        $this->assertDatabaseCount('annonce_images', Listing::MAX_PHOTOS);
        $this->assertDatabaseHas('annonce_images', [
            'id' => $firstPhotoId,
            'annonce_id' => $listing->id,
            'position' => 0,
        ]);
    }

    public function test_owner_listing_filters_and_archived_restore_are_scoped(): void
    {
        $available = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison disponible à Himbi',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible à louer avec jardin.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison louée à Katindo',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison déjà louée.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);
        Listing::create([
            'owner_id' => $this->ownerB->id,
            'title' => 'Maison disponible d’un autre propriétaire',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 120,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce hors du compte du propriétaire.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/owner/listings?filter=available&search=Himbi&sort=rent_desc&currency=USD')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id);

        $this->getJson('/api/v1/owner/listings?filter=available&search=jardin')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id);

        $this->getJson('/api/v1/owner/listings?filter=available&search=Villa')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id);

        $this->deleteJson('/api/v1/owner/listings/' . $available->id)->assertOk();
        $this->getJson('/api/v1/owner/listings?filter=archived')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.archived_at', fn ($value) => $value !== null);

        $this->postJson('/api/v1/owner/listings/' . $available->id . '/restore')
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);
    }


    public function test_owner_attention_filter_includes_flagged_and_removed_listings_only_for_that_owner(): void
    {
        $flagged = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Annonce signalée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce à vérifier.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'flagged',
        ]);
        $removed = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Annonce retirée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce retirée par la modération.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'removed',
            'moderation_reason' => 'Annonce non conforme.',
        ]);
        $otherOwnerFlagged = Listing::create([
            'owner_id' => $this->ownerB->id,
            'title' => 'Annonce signalée par un autre propriétaire',
            'neighborhood' => 'Mabanga',
            'monthly_rent' => 100,
            'currency' => 'USD',
            'bedrooms' => 1,
            'description' => 'Cette annonce ne doit pas apparaître.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'flagged',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/owner/listings?filter=flagged')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $flagged->id])
            ->assertJsonFragment(['id' => $removed->id])
            ->assertJsonMissing(['id' => $otherOwnerFlagged->id]);
    }

    public function test_owner_can_choose_supported_listing_currency(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison au loyer en francs',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150000,
            'currency' => 'CDF',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres et séjour.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.currency', 'CDF');
    }

    public function test_owner_cannot_restore_another_owners_archived_listing(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Annonce archivée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce archivée du propriétaire A.',
            'status' => 'draft',
        ]);
        $listing->delete();

        Sanctum::actingAs($this->ownerB);
        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/restore')
            ->assertForbidden();

        $this->assertSoftDeleted('annonces', ['id' => $listing->id]);
    }

    public function test_flagged_listing_cannot_be_published_by_its_owner(): void
    {
        Sanctum::actingAs($this->ownerA);
        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Annonce signalée',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce nécessitant une vérification.',
            'status' => 'draft',
            'moderation_status' => 'flagged',
        ]);

        $this->postJson('/api/v1/owner/listings/' . $listing->id . '/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['moderation_status']);

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'status' => 'draft',
            'moderation_status' => 'flagged',
        ]);
    }
    public function test_owner_can_save_an_incomplete_draft_and_publication_rejects_it(): void
    {
        Sanctum::actingAs($this->ownerA);

        $response = $this->postJson('/api/v1/owner/listings', [
            'title' => 'Maison en préparation',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.title', 'Maison en préparation');

        $listingId = $response->json('data.id');
        Listing::query()->whereKey($listingId)->update(['moderation_status' => 'compliant']);

        $this->assertDatabaseHas('annonces', [
            'id' => $listingId,
            'owner_id' => $this->ownerA->id,
            'status' => 'draft',
            'neighborhood' => null,
            'monthly_rent' => null,
            'description' => null,
        ]);

        $this->postJson('/api/v1/owner/listings/'.$listingId.'/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'neighborhood',
                'monthly_rent',
                'description',
            ]);
    }

    public function test_owner_rent_sort_requires_and_respects_currency(): void
    {
        Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison USD',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison facturée en dollars américains.',
            'status' => 'draft',
        ]);
        Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison CDF',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 100000,
            'currency' => 'CDF',
            'bedrooms' => 2,
            'description' => 'Maison facturée en francs congolais.',
            'status' => 'draft',
        ]);

        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/owner/listings?sort=rent_asc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency']);

        $this->getJson('/api/v1/owner/listings?sort=rent_asc&currency=USD')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('pagination.total', 1);
    }

    public function test_owner_listing_counters_distinguish_active_requests_confirmed_and_completed_visits(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->ownerA->id,
            'title' => 'Maison avec visites',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible pour des rendez-vous de visite.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        foreach ([
            ['pending', 'REQ-PENDING-01'],
            ['awaiting_tenant_confirmation', 'REQ-AWAITING-01'],
            ['confirmed', 'REQ-CONFIRMED-01'],
            ['completed', 'REQ-COMPLETED-01'],
            ['cancelled', 'REQ-CANCELLED-01'],
        ] as [$status, $reference]) {
            Visit::create([
                'reference' => $reference,
                'listing_id' => $listing->id,
                'tenant_id' => $this->tenant->id,
                'owner_id' => $this->ownerA->id,
                'requested_for' => now()->addDay(),
                'scheduled_at' => $status === 'confirmed' ? now()->addDay() : null,
                'status' => $status,
            ]);
        }

        Sanctum::actingAs($this->ownerA);

        $this->getJson('/api/v1/owner/listings')
            ->assertOk()
            ->assertJsonPath('data.0.visit_requests_count', 2)
            ->assertJsonPath('data.0.visits_count', 2)
            ->assertJsonPath('data.0.confirmed_visits_count', 1)
            ->assertJsonPath('data.0.completed_visits_count', 1);
    }
    private function approveOwnerVerification(User $owner): void
    {
        OwnerVerificationCase::create([
            'owner_id' => $owner->id,
            'reference' => 'OV-'.str()->uuid(),
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);
    }

    private function approveListingModeration(Listing $listing, User $owner): void
    {
        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrateur', 'is_active' => true],
        );
        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach($adminRole);

        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/annonces/'.$listing->id.'/moderation', [
            'action' => 'mark_compliant',
            'reason_code' => 'review_completed',
            'reason' => 'Les informations et les photos ont été vérifiées.',
        ])->assertOk();

        Sanctum::actingAs($owner);
    }

}
