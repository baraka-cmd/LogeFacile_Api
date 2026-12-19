<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingModerationEvent;
use App\Models\ListingReport;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\Visit;
use App\Services\ListingService;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminListingModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_listings_and_read_server_statistics(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $this->createListing($owner, 'published', 'available', 'normal');
        $this->createListing($owner, 'published', 'rented', 'removed');

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/annonces?availability_status=available&moderation_status=normal&sort=monthly_rent&currency=USD&direction=asc')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('statistics.total', 2)
            ->assertJsonPath('statistics.legacy_unreviewed', 1)
            ->assertJsonPath('pagination.total', 1);

        $this->getJson('/api/v1/admin/annonces?sort=monthly_rent')
            ->assertUnprocessable();
    }

    public function test_admin_can_consult_archived_listings_but_cannot_moderate_them_as_active(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $listing = $this->createListing($owner, 'published', 'available', 'normal');
        $listing->delete();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/annonces?lifecycle_status=archived')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.lifecycle_status', 'archived');

        $this->getJson("/api/v1/admin/annonces/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'archived');

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'mark_compliant',
            'reason_code' => 'archived_listing',
            'reason' => 'Tentative de modération d’une annonce archivée.',
        ])->assertStatus(409);

        $this->assertSoftDeleted('annonces', ['id' => $listing->id]);
    }

    public function test_moderation_transitions_are_historized_without_republishing_or_unpublishing(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'mark_compliant',
            'reason_code' => 'initial_review',
            'reason' => 'Les informations et les photos ont été vérifiées.',
        ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'compliant')
            ->assertJsonPath('data.publication_status', 'published');

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'remove',
            'reason_code' => 'misleading_listing',
            'reason' => 'Les informations affichées ne correspondent pas aux éléments vérifiés.',
            'removal_scope' => 'temporary',
        ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'removed')
            ->assertJsonPath('data.publication_status', 'published');

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'remove',
            'reason_code' => 'duplicate_removal',
            'reason' => 'Cette annonce est déjà retirée.',
            'removal_scope' => 'temporary',
        ])->assertStatus(409);

        $this->assertDatabaseCount('listing_moderation_events', 2);

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'reinstate',
            'reason_code' => 'issue_corrected',
            'reason' => 'Les éléments ayant motivé le retrait ont été corrigés.',
        ])
            ->assertOk()
            ->assertJsonPath('data.moderation_status', 'reinstated')
            ->assertJsonPath('data.publication_status', 'published');

        $this->assertDatabaseCount('listing_moderation_events', 3);
        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'status' => 'published',
            'moderation_status' => 'reinstated',
        ]);
        $this->assertSame(3, ListingModerationEvent::query()->where('listing_id', $listing->id)->count());
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'type' => 'listing_moderation_compliant',
            'target_id' => (string) $listing->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'type' => 'listing_moderation_removed',
            'target_id' => (string) $listing->id,
        ]);
    }

    public function test_tenant_listing_report_is_separate_from_moderation_and_can_be_resolved(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $tenantRole = Role::firstOrCreate([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);
        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        Sanctum::actingAs($tenant);

        $response = $this->postJson("/api/v1/me/annonces/{$listing->id}/reports", [
            'reason_code' => 'photos_mismatch',
            'description' => 'Les photos ne semblent pas représenter ce logement.',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'open');

        $reportId = $response->json('data.id');
        $this->assertDatabaseHas('listing_reports', [
            'id' => $reportId,
            'listing_id' => $listing->id,
            'reporter_id' => $tenant->id,
            'status' => 'open',
        ]);

        $this->postJson("/api/v1/me/annonces/{$listing->id}/reports", [
            'reason_code' => 'photos_mismatch',
            'description' => 'Signalement répété.',
        ])->assertStatus(409);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/listing-reports?status=open')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reportId);

        $this->postJson("/api/v1/admin/listing-reports/{$reportId}/assign")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review')
            ->assertJsonPath('data.assigned_to', $admin->id);

        $this->postJson("/api/v1/admin/listing-reports/{$reportId}/resolve", [
            'resolution_code' => 'issue_confirmed',
            'resolution' => 'Le signalement a été vérifié et une correction a été demandée.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseHas('listing_reports', [
            'id' => $reportId,
            'status' => 'resolved',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'action' => 'report_assigned',
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'action' => 'report_resolved',
            'actor_id' => $admin->id,
        ]);
        $this->assertSame('normal', $listing->fresh()->moderation_status);
    }

    public function test_admin_staff_needs_the_specific_permission_to_remove_a_listing(): void
    {
        $staffRole = Role::firstOrCreate([
            'name' => 'admin_staff',
            'display_name' => 'Personnel administratif',
            'is_active' => true,
        ]);
        $ownerRole = Role::firstOrCreate([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->attach($staffRole);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);

        OwnerVerificationCase::create([
            'owner_id' => $owner->id,
            'reference' => 'OV-MOD-' . $owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        $view = Permission::firstOrCreate([
            'name' => 'admin.listings.view',
            'display_name' => 'Consulter les annonces',
            'group' => 'listings',
            'action' => 'read',
            'is_active' => true,
        ]);
        $review = Permission::create([
            'name' => 'admin.listings.review',
            'display_name' => 'Examiner les annonces',
            'group' => 'listings',
            'action' => 'review',
            'is_active' => true,
        ]);
        $staffRole->permissions()->attach([$view->id, $review->id]);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/annonces')
            ->assertOk();

        $this->patchJson("/api/v1/admin/annonces/{$listing->id}/moderation", [
            'action' => 'remove',
            'reason_code' => 'policy_violation',
            'reason' => 'Cette annonce enfreint les règles de la plateforme.',
            'removal_scope' => 'temporary',
        ])->assertForbidden();

        $this->assertSame('normal', $listing->fresh()->moderation_status);
    }

    public function test_owner_unpublishing_cancels_pending_visits_but_preserves_confirmed_visits(): void
    {
        [, $owner] = $this->createAdminAndOwner();
        $tenantRole = Role::firstOrCreate([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);
        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);
        $listing = $this->createListing($owner, 'published', 'available', 'compliant');

        $pending = Visit::create([
            'reference' => 'VST-OWNER-UNPUB-PENDING',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(2),
            'status' => 'pending',
        ]);
        $confirmed = Visit::create([
            'reference' => 'VST-OWNER-UNPUB-CONFIRMED',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(3),
            'scheduled_at' => now()->addDays(3),
            'status' => 'confirmed',
        ]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/owner/listings/{$listing->id}/unpublish")
            ->assertOk();

        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('listing_unpublished', $pending->fresh()->cancellation_reason);
        $this->assertSame('confirmed', $confirmed->fresh()->status);
        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $pending->id,
            'new_status' => 'cancelled',
            'changed_by' => $owner->id,
        ]);
    }

    public function test_temporary_removal_preserves_confirmed_visits_and_permanent_removal_cancels_future_visits(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $tenantRole = Role::firstOrCreate([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);
        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);

        $temporaryListing = $this->createListing($owner, 'published', 'available', 'normal');
        $pending = Visit::create([
            'reference' => 'VST-TEMP-PENDING-1',
            'listing_id' => $temporaryListing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(2),
            'status' => 'pending',
        ]);
        $confirmed = Visit::create([
            'reference' => 'VST-TEMP-CONFIRMED-1',
            'listing_id' => $temporaryListing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(3),
            'scheduled_at' => now()->addDays(3),
            'status' => 'confirmed',
        ]);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/annonces/{$temporaryListing->id}/moderation", [
            'action' => 'remove',
            'reason_code' => 'temporary_investigation',
            'reason' => 'Une vérification complémentaire est nécessaire.',
            'removal_scope' => 'temporary',
        ])->assertOk();

        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('confirmed', $confirmed->fresh()->status);

        $permanentListing = $this->createListing($owner, 'published', 'available', 'normal');
        $permanentConfirmed = Visit::create([
            'reference' => 'VST-PERM-CONFIRMED-1',
            'listing_id' => $permanentListing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addDays(4),
            'scheduled_at' => now()->addDays(4),
            'status' => 'confirmed',
        ]);

        $this->patchJson("/api/v1/admin/annonces/{$permanentListing->id}/moderation", [
            'action' => 'remove',
            'reason_code' => 'confirmed_policy_violation',
            'reason' => 'La non-conformité confirmée nécessite le retrait définitif.',
            'removal_scope' => 'permanent',
        ])->assertOk();

        $this->assertSame('cancelled', $permanentConfirmed->fresh()->status);
        $this->assertDatabaseHas('visit_status_histories', [
            'visit_id' => $permanentConfirmed->id,
            'new_status' => 'cancelled',
            'changed_by' => $admin->id,
        ]);
    }

    public function test_owner_archive_and_restore_are_preserved_in_listing_history(): void
    {
        [, $owner] = $this->createAdminAndOwner();
        $listing = $this->createListing($owner, 'published', 'available', 'compliant');

        Sanctum::actingAs($owner);

        $this->deleteJson("/api/v1/owner/listings/{$listing->id}")
            ->assertOk();
        $this->assertSoftDeleted('annonces', ['id' => $listing->id]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'actor_id' => $owner->id,
            'action' => 'owner_archived',
        ]);

        $this->postJson("/api/v1/owner/listings/{$listing->id}/restore")
            ->assertOk();
        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'actor_id' => $owner->id,
            'action' => 'owner_restored',
        ]);
    }

    public function test_owner_content_edit_sends_previously_approved_listing_back_to_review(): void
    {
        [, $owner] = $this->createAdminAndOwner();
        $listing = $this->createListing($owner, 'published', 'available', 'compliant');

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/owner/listings/{$listing->id}", [
            'title' => 'Titre immobilier corrigé',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 360,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Description corrigée après une modification du propriétaire.',
        ])->assertOk();

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'status' => 'published',
            'moderation_status' => 'pending',
        ]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'actor_id' => $owner->id,
            'action' => 'owner_content_updated',
            'reason_code' => 'owner_content_changed',
        ]);
        $this->assertFalse(Listing::visibleInCatalog()->whereKey($listing->id)->exists());
    }

    public function test_owner_cannot_set_moderation_or_publication_status_directly(): void
    {
        [, $owner] = $this->createAdminAndOwner();
        $listing = $this->createListing($owner, 'draft', 'available', 'pending');

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/owner/listings/{$listing->id}", [
            'title' => 'Titre modifié par le propriétaire',
            'moderation_status' => 'compliant',
            'moderated_by' => $owner->id,
        ])->assertOk();

        $this->putJson("/api/v1/owner/listings/{$listing->id}", [
            'status' => 'published',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('annonces', [
            'id' => $listing->id,
            'moderation_status' => 'pending',
            'status' => 'draft',
            'moderated_by' => null,
        ]);
    }

    public function test_new_owner_listing_starts_pending_moderation(): void
    {
        [, $owner] = $this->createAdminAndOwner();

        $listing = app(ListingService::class)->create([
            'title' => 'Maison neuve',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 2,
            'description' => 'Maison neuve avec deux chambres.',
        ], $owner->id);

        $this->assertSame('pending', $listing->moderation_status);
        $this->assertSame('draft', $listing->status);
        $this->assertDatabaseMissing('annonces', [
            'id' => $listing->id,
            'moderation_status' => 'compliant',
        ]);
        $this->assertDatabaseHas('listing_moderation_events', [
            'listing_id' => $listing->id,
            'actor_id' => $owner->id,
            'action' => 'owner_created',
        ]);
    }

    private function createAdminAndOwner(): array
    {
        $adminRole = Role::firstOrCreate([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $ownerRole = Role::firstOrCreate([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach($adminRole);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);
        OwnerVerificationCase::create([
            'owner_id' => $owner->id,
            'reference' => 'OV-MOD-HELPER-' . $owner->id,
            'representation_type' => 'owner',
            'status' => 'approved',
            'identity_status' => 'verified',
            'authority_status' => 'verified',
        ]);

        return [$admin, $owner];
    }

    private function createListing(
        User $owner,
        string $status,
        string $availability,
        string $moderation,
    ): Listing {
        return Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Villa de test',
            'property_type' => 'villa',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 350,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Logement de test avec trois chambres.',
            'status' => $status,
            'availability_status' => $availability,
            'moderation_status' => $moderation,
        ]);
    }
}
