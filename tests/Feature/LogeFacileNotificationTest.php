<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\Support\Notification;
use App\Models\User;
use App\Models\User\Role;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogeFacileNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $tenant;

    private User $otherTenant;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Propriétaire'],
        );
        $tenantRole = Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire'],
        );

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);
        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);
        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);
    }


    public function test_registration_welcome_notification_is_idempotent(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $service = app(NotificationService::class);

        $service->notifyAccountRegistered($user);
        $service->notifyAccountRegistered($user);

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $user->id,
            'deduplication_key' => 'account:'.$user->id.':registered',
            'target_type' => 'account',
        ]);
    }

    public function test_notification_routes_are_isolated_by_account(): void
    {
        $own = Notification::create([
            'user_id' => $this->tenant->id,
            'title' => 'Favori loué',
            'body' => 'Votre logement est loué.',
            'type' => 'favorite_listing_rented',
            'is_active' => true,
        ]);
        Notification::create([
            'user_id' => $this->otherTenant->id,
            'title' => 'Favori loué',
            'body' => 'Votre logement est loué.',
            'type' => 'favorite_listing_rented',
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->tenant);

        $this->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);

        $this->patchJson('/api/v1/me/notifications/read-all')
            ->assertOk();

        $this->assertDatabaseHas('notifications', [
            'id' => $own->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->otherTenant->id,
            'is_read' => false,
        ]);
    }

    public function test_availability_change_notifies_favorites_once(): void
    {
        $listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison favorite',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison avec trois chambres.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        ListingFavorite::create([
            'user_id' => $this->tenant->id,
            'listing_id' => $listing->id,
        ]);

        Sanctum::actingAs($this->owner);

        $this->patchJson(
            '/api/v1/owner/listings/'.$listing->id.'/availability',
            ['availability_status' => 'rented'],
        )->assertOk();
        $this->patchJson(
            '/api/v1/owner/listings/'.$listing->id.'/availability',
            ['availability_status' => 'available'],
        )->assertOk();
        $this->patchJson(
            '/api/v1/owner/listings/'.$listing->id.'/availability',
            ['availability_status' => 'rented'],
        )->assertOk();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'type' => 'favorite_listing_rented',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'type' => 'favorite_listing_available',
        ]);
    }

    public function test_owner_dashboard_contains_server_calculated_owner_onboarding(): void
    {
        $this->owner->profile()->create([
            'first_name' => 'Jean',
            'last_name' => 'Kambale',
            'phone' => '+243810000000',
        ]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.completed_count', 1)
            ->assertJsonPath('data.onboarding.total_count', 4)
            ->assertJsonPath('data.onboarding.dismissed', false)
            ->assertJsonMissing(['id' => 'email_verified']);

        $this->postJson('/api/v1/proprietaire/onboarding/dismiss')
            ->assertOk()
            ->assertJsonPath('data.dismissed', true);

        $this->getJson('/api/v1/proprietaire/dashboard')
            ->assertOk()
            ->assertJsonPath('data.onboarding.dismissed', true);

        $this->postJson('/api/v1/proprietaire/onboarding/reopen')
            ->assertOk()
            ->assertJsonPath('data.dismissed', false);
    }
}
