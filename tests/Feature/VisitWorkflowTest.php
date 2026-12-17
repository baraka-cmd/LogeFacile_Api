<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Models\User\Role;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VisitWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $tenant;

    private User $otherTenant;

    private Listing $listing;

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
            'phone' => '+243810000001',
        ]);

        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);
        $this->tenant->profile()->create([
            'first_name' => 'Aline',
            'last_name' => 'Mubenga',
            'phone' => '+243810000002',
        ]);

        $this->otherTenant = User::factory()->create(['is_active' => true]);
        $this->otherTenant->roles()->attach($tenantRole);

        $this->listing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Maison de test',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Maison disponible pour visite.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
    }

    public function test_tenant_request_requires_owner_and_tenant_confirmation(): void
    {
        $requestedFor = now()->addDays(2)->setTime(14, 0);
        Sanctum::actingAs($this->tenant);

        $response = $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $requestedFor->toISOString(),
            'message' => 'Je peux venir après 14 heures.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.listing.title', 'Maison de test')
            ->assertJsonPath('data.tenant.name', 'Aline Mubenga')
            ->assertJsonCount(1, 'data.history');

        $visitId = $response->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->owner->id,
            'type' => 'system',
            'target_id' => (string) $visitId,
        ]);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visitId}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_tenant_confirmation');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visitId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $requestedFor->toISOString());

        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visitId,
            'action' => 'confirmed',
            'new_status' => 'confirmed',
        ]);
    }

    public function test_overlapping_confirmed_slots_are_rejected_for_the_same_owner(): void
    {
        $firstTime = now()->addDays(3)->setTime(10, 0);
        $firstVisit = $this->requestVisit($firstTime);
        $this->confirmVisit($firstVisit);

        $secondVisit = $this->requestVisit($firstTime->copy()->addMinutes(30));
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$secondVisit->id}/accept")
            ->assertOk();

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$secondVisit->id}/confirm")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proposed_for');

        $this->assertDatabaseHas('visits', [
            'id' => $secondVisit->id,
            'status' => 'awaiting_tenant_confirmation',
        ]);
    }

    public function test_visit_lists_and_details_are_scoped_to_the_participants(): void
    {
        $visit = $this->requestVisit(now()->addDays(4));

        Sanctum::actingAs($this->otherTenant);
        $this->getJson("/api/v1/me/visits/{$visit->id}")->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/owner/visits/{$visit->id}")
            ->assertOk()
            ->assertJsonPath('data.tenant.name', 'Aline Mubenga');
    }

    public function test_both_participants_must_accept_a_proposed_new_time(): void
    {
        $visit = $this->requestVisit(now()->addDays(2)->setTime(14, 0));
        $ownerProposal = now()->addDays(2)->setTime(16, 0);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $ownerProposal->toISOString(),
            'reason' => 'Le logement est libre à 16 h.',
        ])->assertOk()->assertJsonPath('data.status', 'reschedule_pending');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $ownerProposal->toISOString());

        $tenantProposal = $ownerProposal->copy()->addDay();
        $this->postJson("/api/v1/me/visits/{$visit->id}/propose-time", [
            'proposed_for' => $tenantProposal->toISOString(),
        ])->assertOk()->assertJsonPath('data.status', 'reschedule_pending');

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.scheduled_at', $tenantProposal->toISOString());

        $this->assertDatabaseCount('visit_status_histories', 5);
    }

    public function test_owner_can_reject_a_request_and_tenant_can_cancel_another(): void
    {
        $rejectedVisit = $this->requestVisit(now()->addDays(2));
        $cancelledVisit = $this->requestVisit(now()->addDays(3));

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$rejectedVisit->id}/reject", [
            'reason' => 'Le logement est en rénovation.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Le logement est en rénovation.');

        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$cancelledVisit->id}/cancel", [
            'reason' => 'Mon emploi du temps a changé.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Mon emploi du temps a changé.');
    }

    public function test_visits_are_not_auto_completed_and_only_owner_can_complete_after_schedule(): void
    {
        $visit = $this->requestVisit(now()->addDay());
        $this->confirmVisit($visit);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertUnprocessable();
        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'confirmed',
        ]);
        $visit->update(['scheduled_at' => now()->subMinute()]);
        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_a_visit_cannot_be_requested_for_an_unavailable_listing(): void
    {
        $this->listing->update(['availability_status' => 'rented']);
        Sanctum::actingAs($this->tenant);

        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => now()->addDay()->toISOString(),
        ])->assertNotFound();

        $this->assertDatabaseCount('visits', 0);
    }

    public function test_marking_a_listing_rented_cancels_active_and_future_visits(): void
    {
        $pending = $this->requestVisit(now()->addDays(2));
        $confirmed = $this->requestVisit(now()->addDays(3));
        $this->confirmVisit($confirmed);

        Sanctum::actingAs($this->owner);
        $this->patchJson(
            "/api/v1/owner/listings/{$this->listing->id}/availability",
            ['availability_status' => 'rented'],
        )
            ->assertOk()
            ->assertJsonPath('data.availability_status', 'rented');

        foreach ([$pending, $confirmed] as $visit) {
            $this->assertDatabaseHas('visits', [
                'id' => $visit->id,
                'status' => 'cancelled',
                'cancellation_reason' => 'Le logement a été marqué comme loué et n’est plus disponible.',
            ]);
            $this->assertDatabaseHas('visit_status_histories', [
                'visit_id' => $visit->id,
                'action' => 'cancelled',
                'new_status' => 'cancelled',
            ]);
            $this->assertDatabaseHas('notifications', [
                'user_id' => $this->tenant->id,
                'target_type' => 'visit',
                'target_id' => (string) $visit->id,
                'title' => 'Visite annulée',
            ]);
        }
    }

    public function test_owner_can_filter_visits_by_listing(): void
    {
        $this->requestVisit(now()->addDays(2));
        $otherListing = Listing::create([
            'owner_id' => $this->owner->id,
            'title' => 'Appartement de Katindo',
            'property_type' => 'apartment',
            'neighborhood' => 'Katindo',
            'monthly_rent' => 180,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Appartement disponible pour visite.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $otherListing->id,
            'requested_for' => now()->addDays(3)->toISOString(),
        ])->assertCreated();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits?listing_id='.$this->listing->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing.title', 'Maison de test');
    }

    public function test_repeated_active_request_for_same_listing_and_slot_is_rejected(): void
    {
        $slot = now()->addDays(2)->setTime(14, 0);
        $this->requestVisit($slot);

        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $slot->toISOString(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('requested_for');

        $this->assertDatabaseCount('visits', 1);
    }

    public function test_proposing_a_new_time_clears_the_old_confirmed_slot_until_accepted(): void
    {
        $visit = $this->requestVisit(now()->addDays(2)->setTime(10, 0));
        $this->confirmVisit($visit);
        $oldScheduledAt = $visit->fresh()->scheduled_at;
        $newSlot = now()->addDays(3)->setTime(15, 0);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/propose-time", [
            'proposed_for' => $newSlot->toISOString(),
            'reason' => 'Indisponibilité exceptionnelle.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'reschedule_pending')
            ->assertJsonPath('data.scheduled_at', null)
            ->assertJsonPath('data.proposed_for', $newSlot->toISOString());

        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visit->id,
            'action' => 'time_proposed',
        ]);
        $history = $visit->histories()->where('action', 'time_proposed')->firstOrFail();
        $this->assertSame(
            $oldScheduledAt->toISOString(),
            $history->metadata['previous_scheduled_at'],
        );
    }

    public function test_owner_cannot_accept_a_request_after_its_requested_slot_has_passed(): void
    {
        $requestedFor = now()->addMinute();
        $visit = $this->requestVisit($requestedFor);

        Carbon::setTestNow($requestedFor->copy()->addMinute());
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/accept")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('requested_for');

        $this->assertDatabaseHas('visits', [
            'id' => $visit->id,
            'status' => 'pending',
        ]);
        Carbon::setTestNow();
    }

    public function test_visit_lists_return_server_side_pagination_and_role_aware_counts(): void
    {
        $this->requestVisit(now()->addDays(2));
        $this->requestVisit(now()->addDays(3));

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/owner/visits?per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.has_more', true)
            ->assertJsonPath('counts.action_required', 2)
            ->assertJsonPath('counts.statuses.pending', 2);
    }

    public function test_only_overdue_pending_requests_expire_when_sla_is_configured(): void
    {
        config()->set('visits.pending_response_hours', 2);

        $pending = $this->requestVisit(now()->addDays(2));
        $pending->forceFill(['created_at' => now()->subHours(3)])->save();

        $confirmed = $this->requestVisit(now()->addDays(3));
        $this->confirmVisit($confirmed);
        $confirmed->forceFill(['created_at' => now()->subHours(3)])->save();

        $this->artisan('visits:expire-pending')->assertExitCode(0);

        $this->assertDatabaseHas('visits', [
            'id' => $pending->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('visits', [
            'id' => $confirmed->id,
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $pending->id,
            'action' => 'expired',
            'new_status' => 'expired',
            'changed_by' => null,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'target_type' => 'visit',
            'target_id' => (string) $pending->id,
            'title' => 'Demande de visite expirée',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->owner->id,
            'target_type' => 'visit',
            'target_id' => (string) $pending->id,
            'title' => 'Demande de visite expirée',
        ]);
    }

    public function test_no_show_records_who_was_absent_and_the_reporting_owner(): void
    {
        $visit = $this->requestVisit(now()->addDays(2));
        $this->confirmVisit($visit);
        $visit->update(['scheduled_at' => now()->subMinute()]);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/no-show", [
            'no_show_by' => 'tenant',
            'reason' => 'Le locataire ne s’est pas présenté.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'no_show')
            ->assertJsonPath('data.no_show_by', 'tenant')
            ->assertJsonPath('data.no_show_reason', 'Le locataire ne s’est pas présenté.')
            ->assertJsonPath('data.no_show_reported_by', $this->owner->id);

        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $visit->id,
            'action' => 'no_show',
            'reason' => 'Le locataire ne s’est pas présenté.',
        ]);
    }

    private function requestVisit(Carbon $requestedFor): Visit
    {
        Sanctum::actingAs($this->tenant);
        $response = $this->postJson('/api/v1/me/visits', [
            'listing_id' => $this->listing->id,
            'requested_for' => $requestedFor->toISOString(),
        ])->assertCreated();

        return Visit::findOrFail($response->json('data.id'));
    }

    private function confirmVisit(Visit $visit): void
    {
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/owner/visits/{$visit->id}/accept")->assertOk();
        Sanctum::actingAs($this->tenant);
        $this->postJson("/api/v1/me/visits/{$visit->id}/confirm")->assertOk();
    }
}
