<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\Legal\LegalDocument;
use App\Models\Support\Faq;
use App\Models\Support\FaqCategory;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\UserNotificationPreference;
use App\Services\NotificationService;
use Database\Seeders\FaqCategoriesSeeder;
use Database\Seeders\FaqsSeeder;
use Database\Seeders\LegalDocumentsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogeFacilePreferencesAndFaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_preferences_are_scoped_to_the_authenticated_account(): void
    {
        $user = $this->createUserWithRole('tenant');
        $otherUser = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.theme_mode', 'system')
            ->assertJsonPath('data.locale', 'fr')
            ->assertJsonPath('data.notifications.favorite_availability', true);

        $this->putJson('/api/v1/me/preferences', [
            'user_id' => $otherUser->id,
            'theme_mode' => 'dark',
            'notifications' => [
                'favorite_availability' => false,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.theme_mode', 'dark')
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
        // Le jeu de démonstration contient 19 questions immobilières actives.
        $this->assertSame(
            19,
            Faq::query()->where('is_active', true)->count(),
        );

        (new FaqsSeeder)->run();
        $this->assertSame(
            19,
            Faq::query()->where('is_active', true)->count(),
        );
    }


    public function test_notification_preferences_are_limited_to_the_authenticated_role(): void
    {
        $tenant = $this->createUserWithRole('tenant');
        Sanctum::actingAs($tenant);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.notifications.favorite_availability', true)
            ->assertJsonPath('data.notifications.visit_updates', true)
            ->assertJsonMissingPath('data.notifications.listing_updates')
            ->assertJsonMissingPath('data.notifications.visit_requests');

        $this->putJson('/api/v1/me/preferences', [
            'notifications' => ['listing_updates' => false],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('notifications');

        $owner = $this->createUserWithRole('owner');
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.notifications.listing_updates', true)
            ->assertJsonPath('data.notifications.visit_requests', true)
            ->assertJsonPath('data.notifications.visit_updates', true)
            ->assertJsonMissingPath('data.notifications.favorite_availability');

        $this->putJson('/api/v1/me/preferences', [
            'notifications' => ['favorite_availability' => false],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('notifications');
    }

    public function test_public_about_exposes_only_published_application_information(): void
    {
        (new SettingsSeeder())->run();

        $this->getJson('/api/v1/app/about')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'LogeFacile')
            ->assertJsonPath('data.description', 'Plateforme de mise en relation immobilière entre propriétaires et locataires')
            ->assertJsonMissingPath('data.default_currency')
            ->assertJsonMissingPath('data.cash_on_delivery');
    }

    public function test_legal_documents_seeder_replaces_legacy_commerce_content(): void
    {
        (new LegalDocumentsSeeder())->run();

        $terms = LegalDocument::query()
            ->where('slug', 'conditions-utilisation')
            ->firstOrFail();
        $this->assertSame('2.0.0', $terms->version);
        $this->assertStringContainsString('visite', mb_strtolower($terms->content));
        $this->assertStringNotContainsString('ShopPro', $terms->content);
        $this->assertStringNotContainsString('livraison', mb_strtolower($terms->content));

        $this->assertDatabaseHas('legal_documents', [
            'slug' => 'politique-remboursement',
            'is_active' => false,
        ]);
    }


    public function test_support_ticket_list_is_private_and_returns_only_a_message_preview(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $otherUser = User::factory()->create(['is_active' => true]);

        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'subject' => 'Problème de visite',
            'description' => 'Je souhaite obtenir de l’aide concernant une visite.',
            'category' => 'visit_problem',
            'status' => 'open',
            'priority' => 'medium',
        ]);
        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $otherUser->id,
            'message' => 'Réponse confidentielle de support',
            'sender_type' => 'admin',
            'is_read' => false,
        ]);

        SupportTicket::create([
            'user_id' => $otherUser->id,
            'subject' => 'Autre demande',
            'description' => 'Cette demande appartient à un autre compte.',
            'category' => 'other',
            'status' => 'open',
            'priority' => 'medium',
        ]);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/support/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticket->id)
            ->assertJsonPath('data.0.last_message.message', 'Réponse confidentielle de support')
            ->assertJsonPath('data.0.unread_messages_count', 1)
            ->assertJsonMissingPath('data.0.messages');

        $this->getJson('/api/v1/support/tickets?per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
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
