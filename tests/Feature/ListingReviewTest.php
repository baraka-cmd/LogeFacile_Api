<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewImage;
use App\Models\ListingReviewReport;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\Permission;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ListingReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $otherOwner;

    private User $tenant;

    private User $otherTenant;

    private Listing $listing;

    private Listing $otherListing;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);
        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);
        $this->otherOwner = User::factory()->create(['is_active' => true]);
        $this->otherOwner->roles()->attach($ownerRole);
        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);
        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $this->listing = $this->makeListing($this->owner, 'Maison Himbi');
        $this->otherListing = $this->makeListing($this->otherOwner, 'Appartement Katindo');
        Storage::fake('public');
    }

    public function test_review_requires_a_completed_visit_and_is_unique_per_tenant_listing(): void
    {
        Sanctum::actingAs($this->tenant);
        $this->getJson("/api/v1/me/annonces/{$this->listing->id}/reviews/eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.review_status', 'not_eligible');

        $this->postJson("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 5,
            'content' => 'Logement très propre et fidèle aux photos.',
        ])->assertForbidden();

        $visit = $this->completedVisit($this->tenant, $this->listing);
        $this->getJson("/api/v1/me/annonces/{$this->listing->id}/reviews/eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', true)
            ->assertJsonPath('data.review_experience_type', 'visit');

        // A completed visit remains reviewable even if the owner rents
        // the listing before the tenant publishes the review.
        $this->listing->update(['availability_status' => 'rented']);

        $this->postJson("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 5,
            'condition_rating' => 4,
            'listing_accuracy_rating' => 5,
            'content' => 'Logement très propre et fidèle aux photos.',
        ])->assertCreated()
            ->assertJsonPath('data.experience_type', 'visit')
            ->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('listing_reviews', [
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
        ]);
        $this->postJson("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 4,
            'content' => 'Un autre avis pour cette maison.',
        ])->assertUnprocessable();
    }

    public function test_public_reviews_and_aggregates_are_scoped_to_one_listing(): void
    {
        $firstVisit = $this->completedVisit($this->tenant, $this->listing);
        $secondVisit = $this->completedVisit($this->otherTenant, $this->otherListing);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $firstVisit->id,
            'rating' => 4,
            'content' => 'Très bonne visite et belle maison.',
            'status' => 'published',
        ]);
        ListingReview::create([
            'listing_id' => $this->otherListing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->otherOwner->id,
            'visit_id' => $secondVisit->id,
            'rating' => 2,
            'content' => 'Avis relatif à un autre logement.',
            'status' => 'published',
        ]);

        $this->getJson("/api/v1/annonces/{$this->listing->id}/reviews")
            ->assertOk()
            ->assertJsonPath('stats.total_reviews', 1)
            ->assertJsonPath('stats.average_rating', 4)
            ->assertJsonPath('data.0.listing_id', $this->listing->id)
            ->assertJsonMissing(['content' => 'Avis relatif à un autre logement.']);
    }

    public function test_owner_reviews_are_listing_scoped_and_only_owner_can_respond(): void
    {
        $ownedVisit = $this->completedVisit($this->tenant, $this->listing);
        $foreignVisit = $this->completedVisit($this->otherTenant, $this->otherListing);
        $ownedReview = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $ownedVisit->id,
            'rating' => 5,
            'content' => 'Le logement correspond à la description.',
            'status' => 'published',
        ]);
        ListingReview::create([
            'listing_id' => $this->otherListing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->otherOwner->id,
            'visit_id' => $foreignVisit->id,
            'rating' => 1,
            'content' => 'Ce logement appartient à une autre personne.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/owner/reviews?listing_id={$this->listing->id}&has_response=0&with_photos=0")
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/owner/reviews/listings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.title', 'Maison Himbi');
        $this->getJson('/api/v1/owner/reviews?listing_id='.$this->otherListing->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/owner/reviews/{$ownedReview->id}/response", [
            'content' => 'Merci pour votre retour.',
        ])->assertOk();

        Sanctum::actingAs($this->otherOwner);
        $this->postJson("/api/v1/owner/reviews/{$ownedReview->id}/response", [
            'content' => 'Tentative de réponse non autorisée.',
        ])->assertNotFound();

        $this->assertDatabaseHas('listing_review_responses', [
            'listing_review_id' => $ownedReview->id,
            'owner_id' => $this->owner->id,
            'content' => 'Merci pour votre retour.',
        ]);
    }

    public function test_listing_review_photos_are_stored_and_visible(): void
    {
        $this->completedVisit($this->tenant, $this->listing);
        Sanctum::actingAs($this->tenant);

        $response = $this->post("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 4,
            'content' => 'Belle maison, visite agréable.',
            'images' => [UploadedFile::fake()->image('salon.jpg')],
        ]);

        $response->assertCreated()->assertJsonCount(1, 'data.images');
        $this->assertDatabaseCount('listing_review_images', 1);
        $path = $response->json('data.images.0.url');
        $this->assertStringContainsString('/storage/listing-reviews/', $path);
        Storage::disk('public')->assertExists(
            'listing-reviews/'.basename(parse_url($path, PHP_URL_PATH)),
        );
    }

    public function test_a_tenant_cannot_use_another_tenants_completed_visit(): void
    {
        $this->completedVisit($this->otherTenant, $this->listing);
        Sanctum::actingAs($this->tenant);

        $this->getJson("/api/v1/me/annonces/{$this->listing->id}/reviews/eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.review_status', 'not_eligible');

        $this->postJson("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 5,
            'content' => 'Je tente de publier sans ma propre visite.',
        ])->assertForbidden();
    }

    public function test_owner_cannot_publish_a_tenant_review(): void
    {
        // Even if an owner is mistakenly assigned a tenant role as well,
        // the owner account must not publish tenant reviews.
        $tenantRole = Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire'],
        );
        $this->owner->roles()->attach($tenantRole);
        $this->completedVisit($this->owner, $this->listing);
        Sanctum::actingAs($this->owner);

        $this->postJson("/api/v1/me/annonces/{$this->listing->id}/reviews", [
            'rating' => 5,
            'content' => 'Avis publié par le propriétaire.',
        ])->assertForbidden();
    }

    public function test_public_review_statistics_ignore_non_published_reviews(): void
    {
        $publishedVisit = $this->completedVisit($this->tenant, $this->listing);
        $hiddenVisit = $this->completedVisit($this->otherTenant, $this->listing);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $publishedVisit->id,
            'rating' => 5,
            'content' => 'Avis public du logement.',
            'status' => 'published',
        ]);
        // A second tenant is used because the database guarantees one review
        // per tenant/listing, independently from the visit count.
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $hiddenVisit->id,
            'rating' => 1,
            'content' => 'Avis masqué non visible publiquement.',
            'status' => 'hidden',
        ]);

        $this->getJson("/api/v1/annonces/{$this->listing->id}/reviews")
            ->assertOk()
            ->assertJsonPath('stats.total_reviews', 1)
            ->assertJsonPath('stats.average_rating', 5)
            ->assertJsonCount(1, 'data');
    }

    public function test_public_filters_do_not_change_the_global_listing_summary(): void
    {
        $firstVisit = $this->completedVisit($this->tenant, $this->listing);
        $secondVisit = $this->completedVisit($this->otherTenant, $this->listing);
        $fiveStarReview = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $firstVisit->id,
            'rating' => 5,
            'content' => 'Très bonne expérience de visite.',
            'status' => 'published',
        ]);
        ListingReviewImage::create([
            'listing_review_id' => $fiveStarReview->id,
            'image_path' => 'listing-reviews/test-photo.jpg',
            'position' => 0,
        ]);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $secondVisit->id,
            'rating' => 3,
            'content' => 'Expérience moyenne pendant la visite.',
            'status' => 'published',
        ]);

        $this->getJson("/api/v1/annonces/{$this->listing->id}/reviews?rating=5&with_photos=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('stats.total_reviews', 2)
            ->assertJsonPath('stats.average_rating', 4)
            ->assertJsonPath('stats.rating_distribution.5', 1)
            ->assertJsonPath('stats.rating_distribution.3', 1);
    }

    public function test_archived_listing_reviews_remain_available_only_in_owner_history(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 4,
            'content' => 'Avis conservé dans l’historique du logement.',
            'status' => 'published',
        ]);

        $this->listing->delete();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/reviews/listings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.id', $this->listing->id)
            ->assertJsonPath('data.0.reviews_count', 1);

        $this->getJson('/api/v1/owner/reviews?listing_id='.$this->listing->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.title', 'Maison Himbi');

        $this->getJson("/api/v1/annonces/{$this->listing->id}/reviews")
            ->assertNotFound();

        $this->postJson("/api/v1/owner/reviews/{$review->id}/response", [
            'content' => 'Merci pour votre retour, même après archivage.',
        ])->assertOk();
    }

    public function test_legacy_seller_role_cannot_access_owner_review_workspace(): void
    {
        $sellerRole = Role::firstOrCreate(['name' => 'seller'], ['display_name' => 'Vendeur']);
        $seller = User::factory()->create(['is_active' => true]);
        $seller->roles()->attach($sellerRole);

        Sanctum::actingAs($seller);
        $this->getJson('/api/v1/owner/reviews/summary')->assertForbidden();
        $this->getJson('/api/v1/owner/reviews')->assertForbidden();
    }

    public function test_owner_can_read_only_the_full_detail_of_an_owned_review(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 4,
            'condition_rating' => 3,
            'listing_accuracy_rating' => 4,
            'location_rating' => 5,
            'owner_behavior_rating' => 4,
            'value_rating' => 3,
            'title' => 'Bonne visite',
            'content' => 'Le logement est agréable.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/owner/reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $review->id)
            ->assertJsonPath('data.condition_rating', 3)
            ->assertJsonPath('data.listing_accuracy_rating', 4)
            ->assertJsonPath('data.visit.status', 'completed')
            ->assertJsonPath('data.visit.reference', $visit->reference)
            ->assertJsonPath('data.listing.title', 'Maison Himbi');

        Sanctum::actingAs($this->otherOwner);
        $this->getJson("/api/v1/owner/reviews/{$review->id}")->assertNotFound();
    }

    public function test_owner_report_is_audited_without_hiding_the_review(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 2,
            'content' => 'Contenu à examiner par la plateforme.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/reviews/{$review->id}/reports", [
            'reason' => 'unrelated_content',
            'details' => 'Le commentaire ne concerne pas cette annonce.',
        ])->assertCreated()->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('listing_review_reports', [
            'listing_review_id' => $review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'unrelated_content',
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('listing_reviews', [
            'id' => $review->id,
            'status' => 'published',
        ]);
    }

    public function test_owner_response_edits_keep_the_previous_version(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 5,
            'content' => 'Très bonne expérience.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/reviews/{$review->id}/response", [
            'content' => 'Merci pour votre avis.',
        ])->assertOk();
        $this->putJson("/api/v1/owner/reviews/{$review->id}/response", [
            'content' => 'Merci pour ce retour détaillé.',
        ])->assertOk();

        $this->assertDatabaseHas('listing_review_response_revisions', [
            'owner_id' => $this->owner->id,
            'content' => 'Merci pour votre avis.',
        ]);
        $this->assertDatabaseHas('listing_review_responses', [
            'listing_review_id' => $review->id,
            'content' => 'Merci pour ce retour détaillé.',
        ]);
    }

    public function test_owner_can_filter_reviews_by_rating_range_and_listing_search(): void
    {
        $firstVisit = $this->completedVisit($this->tenant, $this->listing);
        $secondVisit = $this->completedVisit($this->otherTenant, $this->listing);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $firstVisit->id,
            'rating' => 5,
            'content' => 'Très bonne expérience.',
            'status' => 'published',
        ]);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $secondVisit->id,
            'rating' => 2,
            'content' => 'Le logement mérite des améliorations.',
            'status' => 'published',
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/reviews?rating_min=1&rating_max=2&search=Himbi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rating', 2)
            ->assertJsonPath('data.0.listing.title', 'Maison Himbi');
    }

    public function test_admin_staff_with_review_permission_can_moderate_a_report(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 1,
            'content' => 'Avis à examiner.',
            'status' => 'published',
        ]);
        $report = ListingReviewReport::create([
            'listing_review_id' => $review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'unrelated_content',
            'details' => 'Le contenu est hors sujet.',
            'status' => 'open',
        ]);

        $permission = Permission::firstOrCreate(
            ['name' => 'moderate-review'],
            ['display_name' => 'Modérer un avis', 'group' => 'reviews', 'action' => 'manage'],
        );
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_system' => true],
        );
        $staffRole->givePermissionTo($permission->name);
        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach($staffRole);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/listing-review-reports')
            ->assertOk()
            ->assertJsonPath('data.0.id', $report->id);

        $this->postJson("/api/v1/admin/listing-review-reports/{$report->id}/resolve", [
            'decision' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Le contenu ne respecte pas les règles.',
        ])->assertOk()->assertJsonPath('data.review_status', 'hidden');

        $this->assertDatabaseHas('listing_reviews', [
            'id' => $review->id,
            'status' => 'hidden',
        ]);
        $this->assertDatabaseHas('listing_review_reports', [
            'id' => $report->id,
            'status' => 'resolved',
        ]);

        $this->getJson('/api/v1/admin/listing-review-reports?status=resolved')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('statistics.open_reports', 0)
            ->assertJsonPath('statistics.new_reports', 0)
            ->assertJsonPath('statistics.resolved_reports', 1);
    }

    public function test_owner_summary_distinguishes_all_persisted_and_public_reviews(): void
    {
        $publishedVisit = $this->completedVisit($this->tenant, $this->listing);
        $hiddenVisit = $this->completedVisit($this->otherTenant, $this->listing);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $publishedVisit->id,
            'rating' => 5,
            'content' => 'Avis publié.',
            'status' => 'published',
        ]);
        ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->otherTenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $hiddenVisit->id,
            'rating' => 1,
            'content' => 'Avis masqué.',
            'status' => 'hidden',
        ]);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/reviews/summary')
            ->assertOk()
            ->assertJsonPath('data.total_reviews', 2)
            ->assertJsonPath('data.published_reviews', 1)
            ->assertJsonPath('data.hidden_reviews', 1)
            ->assertJsonPath('data.average_rating', 5)
            ->assertJsonPath('data.rating_distribution.5', 1);
    }

    public function test_admin_can_list_filter_hide_and_audit_listing_reviews(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 2,
            'content' => 'Le logement était sale, mais cette critique reste factuelle.',
            'status' => 'published',
        ]);
        $report = ListingReviewReport::create([
            'listing_review_id' => $review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'misleading_information',
            'details' => 'Le propriétaire conteste cette expérience.',
            'status' => 'open',
        ]);

        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_system' => true],
        );
        foreach ([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
            'admin.listing_reviews.view_reports',
            'admin.listing_reviews.view_history',
            'admin.listing_reviews.moderate',
            'admin.listing_reviews.hide',
            'admin.listing_reviews.restore',
        ] as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => $permissionName, 'group' => 'listing_reviews', 'action' => 'manage'],
            );
            $staffRole->givePermissionTo($permission->name);
        }
        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach($staffRole);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/listing-reviews?publication_status=published&rating_bucket=negative&reported=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.id', $review->id)
            ->assertJsonPath('data.0.listing.id', $this->listing->id)
            ->assertJsonPath('data.0.owner.id', $this->owner->id)
            ->assertJsonPath('data.0.reports_count', 1)
            ->assertJsonPath('statistics.total_reviews', 1)
            ->assertJsonPath('statistics.reported_reviews', 1);

        $this->getJson('/api/v1/admin/listing-review-reports?status=open')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('statistics.open_reports', 1)
            ->assertJsonPath('statistics.new_reports', 1)
            ->assertJsonPath('statistics.under_review_reports', 0)
            ->assertJsonPath('statistics.resolved_reports', 0);

        // A negative but factual review is not automatically hidden.
        $this->getJson('/api/v1/admin/listing-reviews/'.$review->id)
            ->assertOk()
            ->assertJsonPath('data.publication_status', 'published');

        $this->patchJson('/api/v1/admin/listing-reviews/'.$review->id.'/moderation', [
            'action' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Décision de test avec justification explicite.',
        ])->assertOk()->assertJsonPath('data.publication_status', 'hidden');

        $this->assertDatabaseHas('listing_review_reports', [
            'id' => $report->id,
            'status' => 'resolved',
        ]);
        $this->assertDatabaseHas('listing_review_moderation_events', [
            'listing_review_id' => $review->id,
            'actor_id' => $staff->id,
            'action' => 'hide',
            'old_status' => 'published',
            'new_status' => 'hidden',
        ]);

        $this->getJson('/api/v1/admin/listing-reviews/'.$review->id.'/history')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->patchJson('/api/v1/admin/listing-reviews/'.$review->id.'/moderation', [
            'action' => 'restore',
            'reason_code' => 'previous_decision_reversed',
            'admin_note' => 'Le nouvel examen permet de rétablir cet avis.',
        ])->assertOk()->assertJsonPath('data.publication_status', 'published');

        $this->getJson('/api/v1/admin/listing-reviews/'.$review->id.'/history')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.action', 'hide')
            ->assertJsonPath('data.2.action', 'restore');
    }

    public function test_admin_review_moderation_rejects_repeated_hide_and_missing_reason(): void
    {
        $visit = $this->completedVisit($this->tenant, $this->listing);
        $review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 5,
            'content' => 'Avis positif.',
            'status' => 'published',
        ]);

        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_system' => true],
        );
        foreach (['admin.listing_reviews.moderate', 'admin.listing_reviews.hide'] as $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'group' => 'listing_reviews', 'action' => 'manage'],
            );
            $role->givePermissionTo($permission->name);
        }
        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach($role);

        Sanctum::actingAs($staff);
        $this->patchJson('/api/v1/admin/listing-reviews/'.$review->id.'/moderation', [
            'action' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Masquage justifié.',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/listing-reviews/'.$review->id.'/moderation', [
            'action' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Tentative répétée.',
        ])->assertStatus(409);

        $this->patchJson('/api/v1/admin/listing-reviews/'.$review->id.'/moderation', [
            'action' => 'restore',
            'reason_code' => 'previous_decision_reversed',
        ])->assertUnprocessable();
    }

    private function makeListing(User $owner, string $title): Listing
    {
        return Listing::create([
            'owner_id' => $owner->id,
            'title' => $title,
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison publiée pour tester les avis.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
    }

    private function completedVisit(User $tenant, Listing $listing): Visit
    {
        return Visit::create([
            'reference' => 'VIS-'.uniqid(),
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $listing->owner_id,
            'requested_for' => now()->subDays(2),
            'scheduled_at' => now()->subDay(),
            'status' => 'completed',
            'completed_at' => now()->subDay(),
        ]);
    }
}
