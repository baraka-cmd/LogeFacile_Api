<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\User\Role;
use App\Models\User\UserNotificationPreference;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserPreferencesSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_default_preferences_does_not_create_database_rows(): void
    {
        $owner = $this->userWithRole('owner');
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.theme_mode', 'system')
            ->assertJsonPath('data.locale', 'fr')
            ->assertJsonPath('data.notifications.visit_requests', true)
            ->assertJsonPath('data.notifications.listing_updates', true)
            ->assertJsonPath('data.notifications.platform_announcements', true);

        $this->assertDatabaseMissing('user_preferences', ['user_id' => $owner->id]);
        $this->assertDatabaseMissing('user_notification_preferences', ['user_id' => $owner->id]);
    }

    public function test_preference_registry_exposes_only_the_authenticated_role_events(): void
    {
        $tenant = $this->userWithRole('tenant');
        Sanctum::actingAs($tenant);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.notifications.favorite_availability', true)
            ->assertJsonPath('data.notifications.visit_updates', true)
            ->assertJsonPath('data.notifications.platform_announcements', true)
            ->assertJsonMissingPath('data.notifications.visit_requests')
            ->assertJsonMissingPath('data.notifications.listing_updates');

        $owner = $this->userWithRole('owner');
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/me/preferences')
            ->assertOk()
            ->assertJsonPath('data.notifications.visit_requests', true)
            ->assertJsonPath('data.notifications.listing_updates', true)
            ->assertJsonPath('data.notifications.platform_announcements', true)
            ->assertJsonMissingPath('data.notifications.favorite_availability');
    }

    public function test_listing_moderation_notification_respects_owner_preference(): void
    {
        $owner = $this->userWithRole('owner');
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison de test',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison de test pour les préférences.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        UserNotificationPreference::create([
            'user_id' => $owner->id,
            'event_key' => 'listing_updates',
            'in_app_enabled' => false,
        ]);

        app(NotificationService::class)->notifyOwnerListingModerated($listing, 'hidden');

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'deduplication_key' => 'listing:'.$listing->id.':moderation:hidden',
        ]);
    }

    public function test_listing_moderation_notification_is_created_when_enabled_by_default(): void
    {
        $owner = $this->userWithRole('owner');
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison publiée',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison de test pour la notification.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        app(NotificationService::class)->notifyOwnerListingModerated($listing, 'published');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'deduplication_key' => 'listing:'.$listing->id.':moderation:published',
        ]);
    }

    private function userWithRole(string $roleName): User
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
