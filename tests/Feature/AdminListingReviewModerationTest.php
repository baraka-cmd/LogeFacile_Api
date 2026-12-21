<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewImage;
use App\Models\ListingReviewModerationEvent;
use App\Models\ListingReviewReport;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminListingReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $tenant;
    private User $otherTenant;
    private Listing $listing;
    private ListingReview $review;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);
        OwnerVerificationCase::create([
            'owner_id' => $this->owner->id,
            'reference' => 'OV-ADMIN-REVIEW-' . $this->owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);
        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);
        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison de test',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Annonce de test.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        $visit = Visit::create([
            'reference' => 'VIS-'.uniqid(),
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->subDays(2),
            'scheduled_at' => now()->subDay(),
            'status' => 'completed',
            'completed_at' => now()->subDay(),
        ]);

        $this->review = ListingReview::create([
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'visit_id' => $visit->id,
            'rating' => 1,
            'title' => 'Expérience difficile',
            'content' => 'Le logement était sale et les installations ne fonctionnaient pas.',
            'status' => 'published',
        ]);
    }

    public function test_general_admin_list_includes_unreported_negative_reviews_and_distinct_report_counts(): void
    {
        ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'misleading_information',
            'details' => 'Le propriétaire conteste le commentaire.',
            'status' => 'open',
        ]);
        ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->otherTenant->id,
            'reason' => 'insulting_content',
            'details' => 'Un second signalement.',
            'status' => 'under_review',
        ]);

        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
            'admin.listing_reviews.view_reports',
        ]);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/listing-reviews?rating_bucket=negative')
            ->assertOk()
            ->assertJsonPath('statistics.total_reviews', 1)
            ->assertJsonPath('statistics.reported_reviews', 1)
            ->assertJsonPath('statistics.open_reports', 2)
            ->assertJsonPath('data.0.id', $this->review->id)
            ->assertJsonPath('data.0.rating', 1)
            ->assertJsonPath('data.0.publication_status', 'published')
            ->assertJsonPath('data.0.reports_count', 2)
            ->assertJsonPath('data.0.open_reports_count', 2);
    }

    public function test_report_queue_returns_reporter_review_and_owner_context(): void
    {
        $report = ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->otherTenant->id,
            'reason' => 'misleading_information',
            'details' => 'Le commentaire doit être examiné.',
            'status' => 'open',
        ]);

        $staff = $this->staffWith(['admin.listing_reviews.view_reports']);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/listing-review-reports?status=open')
            ->assertOk()
            ->assertJsonPath('data.0.id', $report->id)
            ->assertJsonPath('data.0.reporter.name', $this->otherTenant->name)
            ->assertJsonPath('data.0.review.id', $this->review->id)
            ->assertJsonPath('data.0.review.owner_name', $this->owner->name)
            ->assertJsonPath('data.0.review.listing.title', 'Maison de test');
    }

    public function test_review_keeps_the_owner_who_owned_the_listing_when_the_review_was_created(): void
    {
        $newOwner = User::factory()->create(['is_active' => true]);
        $this->listing->update(['owner_id' => $newOwner->id]);

        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
        ]);
        Sanctum::actingAs($staff);

        $this->getJson("/api/v1/admin/listing-reviews/{$this->review->id}")
            ->assertOk()
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.listing.owner_id', $newOwner->id)
            ->assertJsonPath('data.listing_id', $this->listing->id);
    }

    public function test_review_details_respect_report_permission_and_return_correct_open_report_count(): void
    {
        ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'misleading_information',
            'status' => 'open',
        ]);

        Sanctum::actingAs($this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
        ]));

        $this->getJson("/api/v1/admin/listing-reviews/{$this->review->id}")
            ->assertOk()
            ->assertJsonPath('data.reports_count', 1)
            ->assertJsonPath('data.open_reports_count', 1)
            ->assertJsonMissingPath('data.reports');
    }

    public function test_authenticated_user_can_report_a_published_review_but_author_cannot_report_own_review(): void
    {
        Sanctum::actingAs($this->otherTenant);
        $this->postJson("/api/v1/listing-reviews/{$this->review->id}/reports", [
            'reason' => 'misleading_information',
            'details' => 'Je demande un examen de cette affirmation.',
        ])->assertCreated()->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('listing_review_reports', [
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->otherTenant->id,
            'status' => 'open',
        ]);

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/listing-reviews/{$this->review->id}/reports", [
            'reason' => 'other',
        ])->assertForbidden();
    }

    public function test_new_review_reports_notify_authorized_administrative_recipients(): void
    {
        $moderator = $this->staffWith(['admin.listing_reviews.view_reports']);
        Sanctum::actingAs($this->otherTenant);

        $this->postJson("/api/v1/listing-reviews/{$this->review->id}/reports", [
            'reason' => 'insulting_content',
            'details' => 'Le contenu doit être examiné par la modération.',
        ])->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $moderator->id,
            'type' => 'system',
            'target_type' => 'listing_review_report',
        ]);
    }

    public function test_moderation_is_justified_append_only_and_restoration_keeps_previous_decision(): void
    {
        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
            'admin.listing_reviews.view_history',
            'admin.listing_reviews.moderate',
            'admin.listing_reviews.hide',
            'admin.listing_reviews.restore',
        ]);
        Sanctum::actingAs($staff);

        $this->patchJson("/api/v1/admin/listing-reviews/{$this->review->id}/moderation", [
            'action' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Violation vérifiée après examen du contenu et du contexte.',
        ])->assertOk()->assertJsonPath('data.publication_status', 'hidden');

        $this->assertDatabaseHas('listing_reviews', [
            'id' => $this->review->id,
            'content' => 'Le logement était sale et les installations ne fonctionnaient pas.',
            'status' => 'hidden',
        ]);
        $this->assertDatabaseHas('listing_review_moderation_events', [
            'listing_review_id' => $this->review->id,
            'actor_id' => $staff->id,
            'action' => 'hide',
            'old_status' => 'published',
            'new_status' => 'hidden',
            'reason_code' => 'insulting_content',
        ]);

        $this->patchJson("/api/v1/admin/listing-reviews/{$this->review->id}/moderation", [
            'action' => 'restore',
            'reason_code' => 'previous_decision_reversed',
            'admin_note' => 'Le nouvel examen confirme que le commentaire est une critique légitime.',
        ])->assertOk()->assertJsonPath('data.publication_status', 'published');

        $this->assertSame(2, ListingReviewModerationEvent::query()
            ->where('listing_review_id', $this->review->id)
            ->count());

        $this->getJson("/api/v1/admin/listing-reviews/{$this->review->id}/history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'hide')
            ->assertJsonPath('data.1.action', 'restore');
    }

    public function test_review_media_requires_the_separate_sensitive_data_permission(): void
    {
        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
        ]);
        Sanctum::actingAs($staff);

        $this->getJson("/api/v1/admin/listing-reviews/{$this->review->id}")
            ->assertOk()
            ->assertJsonPath('data.media_access_allowed', false)
            ->assertJsonPath('data.images', []);

        $sensitiveStaff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
            'admin.listing_reviews.view_sensitive_data',
        ]);
        Sanctum::actingAs($sensitiveStaff);

        $this->getJson("/api/v1/admin/listing-reviews/{$this->review->id}")
            ->assertOk()
            ->assertJsonPath('data.media_access_allowed', true);
    }

    public function test_review_images_are_private_and_hidden_review_media_requires_sensitive_permission(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('listing-reviews/review-proof.jpg', 'review-proof');

        $image = ListingReviewImage::create([
            'listing_review_id' => $this->review->id,
            'image_path' => 'listing-reviews/review-proof.jpg',
            'position' => 0,
        ]);

        $url = route('listing-review-images.show', ['image' => $image->id]);

        $this->get($url)->assertOk();

        $this->review->update(['status' => 'hidden']);
        $this->get($url)->assertNotFound();

        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_details',
            'admin.listing_reviews.view_sensitive_data',
        ]);
        Sanctum::actingAs($staff);

        $this->get($url)->assertOk();
    }

    public function test_staff_without_hide_permission_cannot_hide_a_review(): void
    {
        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.moderate',
        ]);
        Sanctum::actingAs($staff);

        $this->patchJson("/api/v1/admin/listing-reviews/{$this->review->id}/moderation", [
            'action' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'Motif de test suffisamment long.',
        ])->assertForbidden();

        $this->assertDatabaseHas('listing_reviews', [
            'id' => $this->review->id,
            'status' => 'published',
        ]);
    }

    public function test_report_decision_closes_related_reports_without_counting_one_review_twice(): void
    {
        $first = ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->owner->id,
            'reason' => 'insulting_content',
            'status' => 'open',
        ]);
        $second = ListingReviewReport::create([
            'listing_review_id' => $this->review->id,
            'owner_id' => $this->otherTenant->id,
            'reason' => 'spam',
            'status' => 'under_review',
        ]);

        $staff = $this->staffWith([
            'admin.listing_reviews.view',
            'admin.listing_reviews.view_reports',
            'admin.listing_reviews.moderate',
            'admin.listing_reviews.hide',
        ]);
        Sanctum::actingAs($staff);

        $this->postJson("/api/v1/admin/listing-review-reports/{$first->id}/resolve", [
            'decision' => 'hide',
            'reason_code' => 'insulting_content',
            'admin_note' => 'La violation des règles est confirmée.',
        ])->assertOk()->assertJsonPath('data.review_status', 'hidden');

        $this->assertDatabaseHas('listing_review_reports', ['id' => $first->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('listing_review_reports', ['id' => $second->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('listing_reviews', ['id' => $this->review->id, 'status' => 'hidden']);
    }

    private function staffWith(array $permissions): User
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_system' => true],
        );
        $permissionRole = Role::firstOrCreate(
            ['name' => 'admin_review_test_'.substr(sha1(implode('|', $permissions)), 0, 8)],
            ['display_name' => 'Permissions de test avis', 'level' => 50, 'is_active' => true, 'is_system' => false],
        );

        foreach ($permissions as $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'group' => 'listing_reviews', 'action' => 'manage'],
            );
            $permissionRole->givePermissionTo($permission->name);
        }

        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach([$staffRole->id, $permissionRole->id]);

        return $staff;
    }
}
