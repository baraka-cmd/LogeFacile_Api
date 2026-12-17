<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\ListingReview;
use App\Models\Support\Faq;
use App\Models\Support\FaqCategory;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\UserNotificationPreference;
use App\Services\NotificationService;
use App\Services\VisitService;
use App\Models\Visit;
use Database\Seeders\FaqCategoriesSeeder;
use Database\Seeders\FaqsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogeFacilePreferencesAndFaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_preferences_are_scoped_to_the_authenticated_account(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $otherUser = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.theme_mode', 'system')
            ->assertJsonPath('data.locale', 'fr')
            ->assertJsonPath('data.notifications.all_notifications', true)
            ->assertJsonPath('data.notifications.visit_updates', true)
            ->assertJsonPath('data.notifications.review_updates', true)
            ->assertJsonPath('data.notifications.favorite_availability', true);

        $this->putJson('/api/v1/me/preferences', [
            'user_id' => $otherUser->id,
            'theme_mode' => 'dark',
            'notifications' => [
                'all_notifications' => false,
                'visit_updates' => false,
                'review_updates' => false,
                'favorite_availability' => false,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.theme_mode', 'dark')
            ->assertJsonPath('data.notifications.all_notifications', false)
            ->assertJsonPath('data.notifications.visit_updates', false)
            ->assertJsonPath('data.notifications.review_updates', false)
            ->assertJsonPath('data.notifications.favorite_availability', false);

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $user->id,
            'theme_mode' => 'dark',
        ]);
        $this->assertDatabaseMissing('user_preferences', [
            'user_id' => $otherUser->id,
        ]);
        $this->assertDatabaseHas('user_notification_preferences', [
            'user_id' => $user->id,
            'event_key' => 'favorite_availability',
            'in_app_enabled' => false,
        ]);
        $this->assertDatabaseHas('user_notification_preferences', [
            'user_id' => $user->id,
            'event_key' => 'all_notifications',
            'in_app_enabled' => false,
        ]);
        $this->assertDatabaseHas('user_notification_preferences', [
            'user_id' => $user->id,
            'event_key' => 'visit_updates',
            'in_app_enabled' => false,
        ]);
        $this->assertDatabaseHas('user_notification_preferences', [
            'user_id' => $user->id,
            'event_key' => 'review_updates',
            'in_app_enabled' => false,
        ]);
    }

    public function test_preferences_reject_unsupported_values_and_notification_keys(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_active' => true]));

        $this->putJson('/api/v1/me/preferences', ['theme_mode' => 'sepia'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_mode');
        $this->putJson('/api/v1/me/preferences', ['locale' => 'en'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale');
        $this->putJson('/api/v1/me/preferences', [
            'notifications' => ['security_alerts' => false],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notifications');
    }

    public function test_global_notification_preference_suppresses_non_essential_events(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $this->attachOwnerRole($owner);
        $tenant = User::factory()->create(['is_active' => true]);
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison sans alertes',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 1,
            'description' => 'Logement pour tester la préférence globale.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);
        UserNotificationPreference::create([
            'user_id' => $owner->id,
            'event_key' => 'all_notifications',
            'in_app_enabled' => false,
        ]);

        app(NotificationService::class)->notifyListingPublished($listing);
        app(VisitService::class)->request($tenant, [
            'listing_id' => $listing->id,
            'requested_for' => now()->addDay()->toDateTimeString(),
        ]);

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'type' => 'listing_published',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'target_type' => 'visit',
        ]);
    }

    public function test_visit_and_review_notifications_respect_their_preferences(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $this->attachOwnerRole($owner);
        $tenant = User::factory()->create(['is_active' => true]);
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison notifications',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Logement de test pour les préférences.',
            'status' => 'published',
            'availability_status' => 'available',
            'moderation_status' => 'normal',
        ]);

        UserNotificationPreference::create([
            'user_id' => $owner->id,
            'event_key' => 'visit_updates',
            'in_app_enabled' => false,
        ]);

        app(VisitService::class)->request($tenant, [
            'listing_id' => $listing->id,
            'requested_for' => now()->addDay()->toDateTimeString(),
        ]);

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'target_type' => 'visit',
        ]);

        $completedVisit = Visit::create([
            'reference' => 'VIS-REVIEW-PREFERENCE-001',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->subDay(),
            'scheduled_at' => now()->subDay(),
            'status' => 'completed',
            'completed_at' => now()->subDay(),
        ]);
        $review = ListingReview::create([
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'visit_id' => $completedVisit->id,
            'rating' => 5,
            'content' => 'Bonne expérience.',
            'status' => 'published',
        ]);

        UserNotificationPreference::create([
            'user_id' => $owner->id,
            'event_key' => 'review_updates',
            'in_app_enabled' => false,
        ]);
        UserNotificationPreference::create([
            'user_id' => $tenant->id,
            'event_key' => 'review_updates',
            'in_app_enabled' => false,
        ]);

        $notifications = app(NotificationService::class);
        $notifications->notifyListingReviewPublished($review);
        $notifications->notifyListingReviewResponded($review, 999);

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'deduplication_key' => 'review:'.$review->id.':published',
        ]);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $tenant->id,
            'deduplication_key' => 'review:'.$review->id.':response',
        ]);
    }

    private function attachOwnerRole(User $owner): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'owner'],
            [
                'display_name' => 'Propriétaire',
                'is_active' => true,
                'is_system' => true,
            ],
        );

        $owner->roles()->syncWithoutDetaching([$role->id]);
    }

    public function test_faq_catalog_filters_by_role_and_vote_is_unique(): void
    {
        $category = FaqCategory::create([
            'name' => 'Logements',
            'slug' => 'logements-test',
            'is_active' => true,
        ]);
        $publicFaq = $this->createFaq($category, 'all', 'Question publique');
        $tenantFaq = $this->createFaq($category, 'tenant', 'Question locataire');
        $ownerFaq = $this->createFaq($category, 'owner', 'Question propriétaire');
        $ownerCategory = FaqCategory::create([
            'name' => 'Espace propriétaire',
            'slug' => 'owner-only-test',
            'is_active' => true,
        ]);
        $this->createFaq($ownerCategory, 'owner', 'Question propriétaire privée');
        $this->createFaq($category, 'all', 'Question brouillon', false);

        $this->getJson('/api/faqs')
            ->assertOk()
            ->assertJsonFragment(['question' => $publicFaq->question])
            ->assertJsonMissing(['question' => $tenantFaq->question])
            ->assertJsonMissing(['question' => $ownerFaq->question]);
        $this->getJson('/api/faq-categories')
            ->assertOk()
            ->assertJsonMissing(['slug' => 'owner-only-test']);

        $tenant = $this->createUserWithRole('tenant');
        Sanctum::actingAs($tenant);
        $this->getJson('/api/faqs')
            ->assertOk()
            ->assertJsonFragment(['question' => $tenantFaq->question])
            ->assertJsonMissing(['question' => $ownerFaq->question]);

        Sanctum::actingAs($this->createUserWithRole('owner'));
        $this->getJson('/api/faqs')
            ->assertOk()
            ->assertJsonFragment(['question' => $ownerFaq->question])
            ->assertJsonMissing(['question' => $tenantFaq->question]);

        Sanctum::actingAs($tenant);
        $firstVote = $this->postJson('/api/faqs/'.$tenantFaq->id.'/helpful');
        $firstVote->assertOk()
            ->assertJsonPath('data.helpful_count', 1)
            ->assertJsonPath('data.already_voted', false);
        $this->postJson('/api/faqs/'.$tenantFaq->id.'/helpful')
            ->assertOk()
            ->assertJsonPath('data.helpful_count', 1)
            ->assertJsonPath('data.already_voted', true);

        $this->assertDatabaseCount('faq_helpful_votes', 1);
        $this->assertSame(0, $ownerFaq->fresh()->helpful_count);
    }

    public function test_favorite_availability_notifications_respect_account_preferences(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $tenant = User::factory()->create(['is_active' => true]);
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison favorite',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'published',
            'availability_status' => 'rented',
        ]);
        ListingFavorite::create([
            'user_id' => $tenant->id,
            'listing_id' => $listing->id,
        ]);
        UserNotificationPreference::create([
            'user_id' => $tenant->id,
            'event_key' => 'favorite_availability',
            'in_app_enabled' => false,
        ]);

        app(NotificationService::class)->notifyAvailabilityChanged(
            $listing,
            'available',
        );

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $tenant->id,
            'type' => 'favorite_listing_available',
        ]);
    }

    public function test_faq_seeders_publish_logefacile_content_and_disable_legacy_questions(): void
    {
        $legacyCategory = FaqCategory::create([
            'name' => 'Commandes',
            'slug' => 'commandes',
            'is_active' => true,
        ]);
        $legacyFaq = $this->createFaq(
            $legacyCategory,
            'all',
            'Comment suivre ma commande ?',
        );

        (new FaqCategoriesSeeder)->run();
        (new FaqsSeeder)->run();

        $this->assertDatabaseHas('faqs', [
            'id' => $legacyFaq->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('faq_categories', [
            'slug' => 'recherche-logements',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('faqs', [
            'slug' => 'trouver-un-logement-selon-mes-criteres',
            'is_active' => true,
            'audience' => 'all',
        ]);
        $this->assertSame(
            10,
            Faq::query()->where('is_active', true)->count(),
        );

        (new FaqsSeeder)->run();
        $this->assertSame(
            10,
            Faq::query()->where('is_active', true)->count(),
        );
    }

    private function createFaq(
        FaqCategory $category,
        string $audience,
        string $question,
        bool $active = true,
    ): Faq {
        return Faq::create([
            'faq_category_id' => $category->id,
            'audience' => $audience,
            'question' => $question,
            'answer' => 'Consultez les informations de l’annonce.',
            'slug' => str($question)->slug(),
            'is_active' => $active,
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['display_name' => ucfirst($roleName), 'is_active' => true],
        );
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role);

        return $user;
    }
}
