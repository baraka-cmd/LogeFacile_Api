<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportTicketApiTest extends TestCase
{
    use RefreshDatabase;

    private User $tenant;
    private User $owner;
    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        $this->owner = User::factory()->create(['is_active' => true]);
        $this->owner->roles()->attach($ownerRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Annonce à signaler',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 150,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Annonce immobilière de test.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);

        Storage::fake('local');
    }

    public function test_tenant_can_create_listing_support_ticket_and_attachment_is_private(): void
    {
        Sanctum::actingAs($this->tenant);

        $response = $this->post('/api/v1/support/tickets', [
            'subject' => 'Annonce suspecte',
            'description' => 'Cette annonce semble contenir des informations trompeuses.',
            'category' => 'fraud_suspicion',
            'annonce_id' => $this->listing->id,
            'attachment' => UploadedFile::fake()->image('proof.jpg', 800, 600),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.category', 'fraud_suspicion')
            ->assertJsonPath('data.annonce_id', $this->listing->id)
            ->assertJsonPath('data.priority', 'urgent');

        $ticket = SupportTicket::query()->firstOrFail();
        Storage::disk('local')->assertExists($ticket->attachment);
        $this->assertStringNotContainsString('storage/', $ticket->attachment);
    }

    public function test_user_cannot_create_ticket_for_another_type_of_reference_or_reject_invalid_category(): void
    {
        Sanctum::actingAs($this->tenant);

        $this->postJson('/api/v1/support/tickets', [
            'subject' => 'Commande ancienne',
            'description' => 'Cette catégorie doit être refusée.',
            'category' => 'order',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/support/tickets', [
            'subject' => 'Annonce inexistante',
            'description' => 'Le serveur doit vérifier la référence.',
            'category' => 'listing_problem',
            'annonce_id' => 999999,
        ])->assertUnprocessable();
    }

    public function test_tenant_can_only_access_own_ticket_and_closed_ticket_rejects_messages(): void
    {
        Sanctum::actingAs($this->tenant);

        $ticket = SupportTicket::create([
            'user_id' => $this->tenant->id,
            'annonce_id' => $this->listing->id,
            'subject' => 'Demande de test',
            'description' => 'Demande de test pour vérifier les accès.',
            'category' => 'technical_problem',
            'status' => 'closed',
            'priority' => 'medium',
        ]);

        $this->getJson('/api/v1/support/tickets/' . $ticket->id)
            ->assertOk();

        $other = User::factory()->create(['is_active' => true]);
        $other->roles()->attach(Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire'],
        ));
        Sanctum::actingAs($other);

        $this->getJson('/api/v1/support/tickets/' . $ticket->id)
            ->assertNotFound();

        Sanctum::actingAs($this->tenant);

        $this->postJson('/api/v1/support/tickets/' . $ticket->id . '/messages', [
            'message' => 'Un message après fermeture doit être refusé.',
        ])
            ->assertUnprocessable();
    }

    public function test_owner_cannot_create_a_ticket_category_from_commerce(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/support/tickets', [
            'subject' => 'Commande liée',
            'description' => 'Ancienne fonctionnalité commerciale.',
            'category' => 'delivery',
        ])->assertUnprocessable();
    }
}
