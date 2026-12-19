<?php

namespace Tests\\Feature;

use App\\Models\\Listing;
use App\\Models\\ListingModerationEvent;
use App\\Models\\ListingReport;
use App\\Models\\User;
use App\\Models\\User\\Permission;
use App\\Models\\User\\Role;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Laravel\\Sanctum\\Sanctum;
use Tests\\TestCase;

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
            ->assertJsonPath('statistics.legacy_unreviewed', 2)
            ->assertJsonPath('pagination.total', 1);

        $this->getJson('/api/v1/admin/annonces?sort=monthly_rent')
            ->assertUnprocessable();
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
    }

    public function test_tenant_listing_report_is_separate_from_moderation_and_can_be_resolved(): void
    {
        [$admin, $owner] = $this->createAdminAndOwner();
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'is_active' => true,
        ]);
        $tenant = User::factory()->create();
        $tenant->roles()->attach($tenantRole);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        Sanctum::actingAs($tenant);

        $response = $this->postJson("/api/v1/annonces/{$listing->id}/reports", [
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

        $this->postJson("/api/v1/annonces/{$listing->id}/reports", [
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
        $this->assertSame('normal', $listing->fresh()->moderation_status);
    }

    public function test_admin_staff_needs_the_specific_permission_to_remove_a_listing(): void
    {
        $staffRole = Role::create([
            'name' => 'admin_staff',
            'display_name' => 'Personnel administratif',
            'is_active' => true,
        ]);
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);
        $staff = User::factory()->create();
        $staff->roles()->attach($staffRole);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);
        $listing = $this->createListing($owner, 'published', 'available', 'normal');

        $view = Permission::create([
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

    private function createAdminAndOwner(): array
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'is_active' => true,
        ]);

        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $owner = User::factory()->create();
        $owner->roles()->attach($ownerRole);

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
