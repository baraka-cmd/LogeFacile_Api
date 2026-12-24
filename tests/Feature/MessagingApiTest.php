<?php

namespace Tests\Feature;

use App\Mail\UserContactMail;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use App\Models\User\Role;
use App\Models\Visit;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class MessagingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $tenant;
    private User $otherTenant;
    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Propriétaire', 'is_active' => true],
        );
        $tenantRole = Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire', 'is_active' => true],
        );

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);

        $this->tenant = User::factory()->create([
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->tenant->roles()->attach($tenantRole);
        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement lumineux à Himbi',
            'property_type' => 'apartment',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 450,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement lumineux proche des commerces.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
    }

    public function test_conversation_is_unique_per_owner_tenant_pair_and_contact_is_contextual(): void
    {
        Sanctum::actingAs($this->tenant);

        $first = $this->postJson('/api/v1/conversations', [
            'listing_id' => $this->listing->id,
        ])->assertOk()
            ->assertJsonPath('data.participant.id', $this->owner->id)
            ->assertJsonPath('data.participant.role', 'owner');

        $secondListing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Studio à Katindo',
            'property_type' => 'studio',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 200,
            'currency' => 'USD',
            'bedrooms' => 0,
            'description' => 'Studio calme et bien entretenu.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $second = $this->postJson('/api/v1/conversations', [
            'listing_id' => $secondListing->id,
        ])->assertOk();

        $this->assertSame(
            $first->json('data.uuid'),
            $second->json('data.uuid'),
        );
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_participants', 2);
    }

    public function test_only_participants_can_read_and_send_and_idempotent_retry_does_not_duplicate(): void
    {
        $conversation = $this->conversationForPair();
        $uuid = $conversation->uuid;

        Sanctum::actingAs($this->otherTenant);
        $this->getJson("/api/v1/conversations/{$uuid}")->assertForbidden();
        $this->postJson("/api/v1/conversations/{$uuid}/messages", [
            'body' => 'Message usurpé.',
            'idempotency_key' => 'bc4d5b04-55ab-43a8-88ae-6e11ea4a6199',
        ])->assertForbidden();

        Sanctum::actingAs($this->tenant);
        $payload = [
            'body' => 'Bonjour, le logement est-il toujours disponible ?',
            'idempotency_key' => 'bc4d5b04-55ab-43a8-88ae-6e11ea4a6199',
            'listing_id' => $this->listing->id,
        ];
        $this->postJson("/api/v1/conversations/{$uuid}/messages", $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'sent');
        $this->postJson("/api/v1/conversations/{$uuid}/messages", $payload)
            ->assertCreated();

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('notifications', 1);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1);
        $this->postJson("/api/v1/conversations/{$uuid}/read")->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->getJson("/api/v1/conversations/{$uuid}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'read');
    }

    public function test_idempotent_retry_retries_a_notification_after_the_first_attempt_fails(): void
    {
        $conversation = $this->conversationForPair();
        $attempts = 0;

        $notificationService = \Mockery::mock(NotificationService::class);
        $notificationService->shouldReceive('notifyMessageReceived')
            ->twice()
            ->andReturnUsing(function () use (&$attempts): void {
                $attempts++;

                if ($attempts === 1) {
                    throw new RuntimeException('Temporary notification failure.');
                }
            });
        $this->app->instance(NotificationService::class, $notificationService);

        Sanctum::actingAs($this->tenant);
        $payload = [
            'body' => 'Message dont la notification sera retentée.',
            'idempotency_key' => '6c54f4d5-69b6-4b79-a5a2-44b1e9b95b41',
            'listing_id' => $this->listing->id,
        ];
        $url = "/api/v1/conversations/{$conversation->uuid}/messages";

        $this->postJson($url, $payload)->assertServerError();
        $this->assertDatabaseCount('messages', 1);

        $this->postJson($url, $payload)->assertCreated();
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(2, $attempts);
    }

    public function test_message_context_must_belong_to_conversation_participants(): void
    {
        $conversation = $this->conversationForPair();
        $otherOwner = User::factory()->create(['is_active' => true]);
        $ownerRole = Role::where('name', 'owner')->firstOrFail();
        $otherOwner->roles()->attach($ownerRole);
        $otherListing = Listing::create([
            'owner_id' => $otherOwner->id,
            'title' => 'Maison d’un autre propriétaire',
            'property_type' => 'house',
            'neighborhood' => 'Centre',
            'monthly_rent' => 300,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison appartenant à un autre propriétaire.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/conversations/{$conversation->uuid}/messages", [
            'body' => 'Bonjour, je pose une question.',
            'idempotency_key' => 'f7152018-a636-4c18-a8de-002c0976f224',
            'listing_id' => $otherListing->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['listing_id']);
    }

    public function test_visit_context_reuses_same_conversation_and_email_uses_verified_participant_address(): void
    {
        $visit = Visit::create([
            'reference' => 'VISIT-MSG-1001',
            'listing_id' => $this->listing->id,
            'tenant_id' => $this->tenant->id,
            'owner_id' => $this->owner->id,
            'requested_for' => now()->addDay(),
            'status' => 'pending',
        ]);
        $conversation = $this->conversationForPair();
        Mail::fake();

        Sanctum::actingAs($this->owner);
        $response = $this->postJson('/api/v1/conversations', [
            'visit_id' => $visit->id,
        ])->assertOk();
        $this->assertSame($conversation->uuid, $response->json('data.uuid'));

        $this->postJson("/api/v1/conversations/{$conversation->uuid}/email", [
            'subject' => 'À propos de la visite',
            'body' => 'Bonjour, je confirme les informations de la visite.',
        ])->assertAccepted()
            ->assertJsonPath('data.status', 'queued');

        Mail::assertQueued(UserContactMail::class, function (UserContactMail $mail): bool {
            return $mail->subjectLine === 'À propos de la visite'
                && $mail->senderEmail === $this->owner->email;
        });
    }

    public function test_conversation_archiving_is_private_to_the_current_participant(): void
    {
        $conversation = $this->conversationForPair();

        Sanctum::actingAs($this->tenant);
        $this->patchJson("/api/v1/conversations/{$conversation->uuid}/archive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', true);

        $this->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    private function conversationForPair(): Conversation
    {
        Sanctum::actingAs($this->tenant);
        $response = $this->postJson('/api/v1/conversations', [
            'listing_id' => $this->listing->id,
        ])->assertOk();

        return Conversation::query()
            ->where('uuid', $response->json('data.uuid'))
            ->firstOrFail();
    }
}
