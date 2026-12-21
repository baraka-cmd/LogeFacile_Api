<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendNotificationCampaignJob;
use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Services\Notification\AdminNotificationCampaignService;
use App\Services\Notification\CampaignAudienceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminNotificationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_permission_is_required_and_campaign_is_queued(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $staff = $this->createStaff(['admin.notifications.manage', 'admin.notifications.broadcast']);
        Sanctum::actingAs($staff);

        $response = $this->postJson('/api/v1/admin/notifications/campaigns', [
            'name' => 'Maintenance plateforme',
            'title' => 'Maintenance planifiée',
            'body' => 'Le service sera momentanément indisponible.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
        ])->assertCreated();

        $campaignId = $response->json('data.id');
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'processing');
        Queue::assertPushed(SendNotificationCampaignJob::class);

        Sanctum::actingAs($this->createStaff(['admin.notifications.manage']));
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertForbidden();
        Sanctum::actingAs($this->createStaff(['admin.notifications.campaigns.manage']));
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertForbidden();
    }

    public function test_campaign_audience_excludes_legacy_commerce_accounts(): void
    {
        foreach (['client', 'seller'] as $roleName) {
            $role = Role::firstOrCreate(
                ['name' => $roleName],
                [
                    'display_name' => ucfirst($roleName),
                    'level' => 10,
                    'is_active' => true,
                    'is_system' => true,
                ]
            );
            $user = User::create([
                'name' => 'Legacy '.$roleName,
                'email' => 'legacy-'.$roleName.'@logefacile.test',
                'password' => 'password',
                'is_active' => true,
                'account_status' => 'active',
            ]);
            $user->roles()->attach($role->id);
        }

        $audienceIds = app(CampaignAudienceService::class)
            ->query('all')
            ->pluck('users.id')
            ->all();

        $this->assertSame([], $audienceIds);
    }

    public function test_campaign_policy_separates_view_management_and_broadcast_permissions(): void
    {
        $manager = $this->createStaff(['admin.notifications.campaigns.manage']);
        $this->assertTrue($manager->can('viewAny', NotificationCampaign::class));
        $this->assertTrue($manager->can('manage', NotificationCampaign::class));
        $this->assertFalse($manager->can('broadcast', NotificationCampaign::class));

        $broadcaster = $this->createStaff(['admin.notifications.broadcast']);
        $this->assertTrue($broadcaster->can('broadcast', NotificationCampaign::class));
    }

    public function test_campaign_job_delivers_once_to_users_in_the_selected_audience(): void
    {
        $tenantRole = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'level' => 10,
            'is_active' => true,
            'is_system' => true,
        ]);
        $tenant = User::create([
            'name' => 'Locataire test',
            'email' => 'campaign-tenant@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $tenant->roles()->attach($tenantRole->id);
        $campaign = NotificationCampaign::create([
            'title' => 'Information importante',
            'body' => 'Message réservé aux locataires.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'processing',
        ]);

        $job = new SendNotificationCampaignJob($campaign->id);
        $job->handle(app(CampaignAudienceService::class));
        $job->handle(app(CampaignAudienceService::class));

        $this->assertSame(1, Notification::query()
            ->where('target_type', 'notification_campaign')
            ->where('target_id', (string) $campaign->id)
            ->where('user_id', $tenant->id)
            ->count());
        $this->assertSame(1, $campaign->deliveries()->where('status', 'sent')->count());
        $this->assertSame('sent', $campaign->fresh()->status);
    }


    public function test_owner_audience_delivers_to_owner_accounts(): void
    {
        $ownerRole = Role::create([
            'name' => 'owner',
            'display_name' => 'Propriétaire',
            'level' => 20,
            'is_active' => true,
            'is_system' => true,
        ]);
        $owner = User::create([
            'name' => 'Propriétaire test',
            'email' => 'campaign-owner@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $owner->roles()->attach($ownerRole->id);
        $campaign = NotificationCampaign::create([
            'title' => 'Information propriétaire',
            'body' => 'Message réservé aux propriétaires.',
            'audience' => 'owner',
            'channels' => ['in_app'],
            'status' => 'processing',
        ]);

        (new SendNotificationCampaignJob($campaign->id))
            ->handle(app(CampaignAudienceService::class));

        $this->assertSame(1, Notification::query()
            ->where('target_type', 'notification_campaign')
            ->where('target_id', (string) $campaign->id)
            ->where('user_id', $owner->id)
            ->count());
    }


    public function test_all_audience_requires_a_distinct_approver_before_dispatch(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $creator = $this->createStaff(['admin.notifications.manage', 'admin.notifications.broadcast']);
        Sanctum::actingAs($creator);

        $campaignId = $this->postJson('/api/v1/admin/notifications/campaigns', [
            'name' => 'Information générale 2026',
            'title' => 'Information générale',
            'body' => 'Une information importante pour les membres.',
            'audience' => 'all',
            'channels' => ['in_app'],
        ])->assertCreated()->assertJsonPath('data.requires_approval', true)->json('data.id');

        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertForbidden();

        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/preview")
            ->assertOk()
            ->assertJsonPath('data.requires_approval', true);

        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/submit-review")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'review_pending');

        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/approve")
            ->assertForbidden();

        Sanctum::actingAs($this->createStaff(['admin.notifications.manage', 'admin.notifications.broadcast']));
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        Sanctum::actingAs($creator);
        $this->putJson("/api/v1/admin/notifications/campaigns/{$campaignId}", [
            'name' => 'Information générale mise à jour',
            'title' => 'Information mise à jour',
            'body' => 'Le contenu a été modifié après approbation.',
            'audience' => 'all',
            'channels' => ['in_app'],
        ])->assertOk()->assertJsonPath('data.approved_at', null);
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertForbidden();
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/submit-review")
            ->assertAccepted();

        Sanctum::actingAs($this->createStaff(['admin.notifications.manage', 'admin.notifications.broadcast']));
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/approve")
            ->assertOk();
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaignId}/send")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'processing');
        Queue::assertPushed(SendNotificationCampaignJob::class);
    }


    public function test_campaign_distribution_respects_platform_announcement_preferences(): void
    {
        $role = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'level' => 10,
            'is_active' => true,
            'is_system' => true,
        ]);
        $tenant = User::create([
            'name' => 'Locataire sans campagne',
            'email' => 'campaign-optout@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $tenant->roles()->attach($role->id);
        DB::table('user_notification_preferences')->insert([
            'user_id' => $tenant->id,
            'event_key' => 'platform_announcements',
            'in_app_enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $campaign = NotificationCampaign::create([
            'name' => 'Campagne désactivée',
            'title' => 'Information',
            'body' => 'Ce compte a désactivé les annonces.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'processing',
        ]);

        app(AdminNotificationCampaignService::class)->snapshot($campaign);
        (new SendNotificationCampaignJob($campaign->id))
            ->handle(app(CampaignAudienceService::class));

        $this->assertDatabaseHas('notification_campaign_deliveries', [
            'campaign_id' => $campaign->id,
            'user_id' => $tenant->id,
            'status' => 'skipped',
            'error_code' => 'PREFERENCE_DISABLED',
        ]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $tenant->id]);
    }

    public function test_campaign_audience_is_frozen_before_new_users_register(): void
    {
        $role = Role::create([
            'name' => 'tenant',
            'display_name' => 'Locataire',
            'level' => 10,
            'is_active' => true,
            'is_system' => true,
        ]);
        $first = User::create([
            'name' => 'Premier locataire',
            'email' => 'snapshot-first@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $first->roles()->attach($role->id);
        $campaign = NotificationCampaign::create([
            'title' => 'Audience figée',
            'body' => 'Contenu de test.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'processing',
        ]);

        app(AdminNotificationCampaignService::class)->snapshot($campaign);

        $second = User::create([
            'name' => 'Deuxième locataire',
            'email' => 'snapshot-second@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $second->roles()->attach($role->id);

        (new SendNotificationCampaignJob($campaign->id))
            ->handle(app(CampaignAudienceService::class));

        $this->assertDatabaseHas('notification_campaign_deliveries', [
            'campaign_id' => $campaign->id,
            'user_id' => $first->id,
            'status' => 'sent',
        ]);
        $this->assertDatabaseMissing('notification_campaign_deliveries', [
            'campaign_id' => $campaign->id,
            'user_id' => $second->id,
        ]);
    }



    public function test_emergency_switch_blocks_campaign_dispatch(): void
    {
        Queue::fake();
        config(['queue.default' => 'database', 'notifications.campaigns_enabled' => false]);
        $staff = $this->createStaff(['admin.notifications.campaigns.manage', 'admin.notifications.broadcast']);
        Sanctum::actingAs($staff);
        $campaign = NotificationCampaign::create([
            'name' => 'Campagne stoppée',
            'title' => 'Information',
            'body' => 'Cette campagne ne doit pas partir.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'draft',
        ]);

        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaign->id}/send")
            ->assertStatus(503);
        Queue::assertNothingPushed();
        $this->assertSame('draft', $campaign->fresh()->status);
    }

    public function test_scheduler_dispatches_only_due_campaigns(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $campaign = NotificationCampaign::create([
            'name' => 'Rappel locataires',
            'title' => 'Information',
            'body' => 'Message planifié.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinute(),
        ]);
        $future = NotificationCampaign::create([
            'name' => 'Annonce future',
            'title' => 'Information future',
            'body' => 'Message futur.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'scheduled',
            'scheduled_at' => now()->addHour(),
        ]);

        Artisan::call('notifications:dispatch-scheduled-campaigns');

        Queue::assertPushed(SendNotificationCampaignJob::class, fn ($job) => $job->campaignId === $campaign->id);
        Queue::assertNotPushed(SendNotificationCampaignJob::class, fn ($job) => $job->campaignId === $future->id);
        $this->assertSame('processing', $campaign->fresh()->status);
        $this->assertSame('scheduled', $future->fresh()->status);
        $this->assertNotNull($campaign->fresh()->audience_snapshot_at);
    }

    public function test_scheduling_a_campaign_freezes_its_audience_only_when_the_scheduler_launches_it(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $staff = $this->createStaff(['admin.notifications.manage', 'admin.notifications.broadcast']);
        $campaign = NotificationCampaign::create([
            'name' => 'Rappel de visite',
            'title' => 'Rappel LogeFacile',
            'body' => 'Consultez vos visites dans votre espace.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'draft',
        ]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/admin/notifications/campaigns/'.$campaign->id.'/schedule', [
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertAccepted()->assertJsonPath('data.status', 'scheduled');

        $this->assertNull($campaign->fresh()->audience_snapshot_at);
        $this->assertDatabaseCount('notification_campaign_deliveries', 0);
    }


    public function test_notification_view_permission_is_read_only(): void
    {
        $viewer = $this->createStaff(['admin.notifications.view']);
        Notification::create([
            'user_id' => $viewer->id,
            'title' => 'Information interne',
            'body' => 'Lecture seule.',
            'type' => 'system',
            'is_read' => false,
            'is_active' => true,
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/v1/admin/notifications')->assertOk();
        $this->postJson('/api/v1/admin/notifications/1/read')->assertForbidden();
    }



    public function test_campaign_recipient_data_requires_dedicated_permission(): void
    {
        $viewer = $this->createStaff(['admin.notifications.campaigns.view']);
        $recipientViewer = $this->createStaff([
            'admin.notifications.campaigns.view',
            'admin.notifications.campaigns.view_recipients',
        ]);
        $tenant = User::create([
            'name' => 'Locataire destinataire',
            'email' => 'recipient-view@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $campaign = NotificationCampaign::create([
            'name' => 'Campagne destinataires',
            'title' => 'Information',
            'body' => 'Message.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'sent',
        ]);
        DB::table('notification_campaign_deliveries')->insert([
            'campaign_id' => $campaign->id,
            'user_id' => $tenant->id,
            'status' => 'sent',
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson("/api/v1/admin/notifications/campaigns/{$campaign->id}/recipients")
            ->assertForbidden();

        Sanctum::actingAs($recipientViewer);
        $this->getJson("/api/v1/admin/notifications/campaigns/{$campaign->id}/recipients?channel=in_app")
            ->assertOk()
            ->assertJsonPath('data.data.0.channel', 'in_app')
            ->assertJsonPath('data.data.0.user.name', 'Locataire destinataire');
    }

    public function test_campaign_list_uses_server_side_pagination_and_search(): void
    {
        $viewer = $this->createStaff(['admin.notifications.campaigns.view']);
        for ($index = 1; $index <= 30; $index++) {
            NotificationCampaign::create([
                'name' => 'Campagne de test '.$index,
                'title' => 'Information plateforme '.$index,
                'body' => 'Message de test.',
                'audience' => 'tenant',
                'channels' => ['in_app'],
                'status' => 'draft',
                'created_by' => $viewer->id,
            ]);
        }

        Sanctum::actingAs($viewer);
        $response = $this->getJson('/api/v1/admin/notifications/campaigns?per_page=10&page=2&search=Campagne')
            ->assertOk()
            ->assertJsonPath('data.current_page', 2)
            ->assertJsonPath('data.last_page', 3)
            ->assertJsonPath('data.total', 30);

        $this->assertCount(10, $response->json('data.data'));
    }

    public function test_campaign_view_permission_does_not_grant_campaign_management(): void
    {
        $viewer = $this->createStaff(['admin.notifications.campaigns.view']);
        $manager = $this->createStaff(['admin.notifications.campaigns.manage']);
        $campaign = NotificationCampaign::create([
            'name' => 'Campagne confidentielle',
            'title' => 'Information',
            'body' => 'Aperçu réservé aux gestionnaires.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'draft',
            'created_by' => $manager->id,
        ]);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/admin/notifications/campaigns')->assertOk();
        $this->postJson('/api/v1/admin/notifications/campaigns', [
            'name' => 'Campagne non autorisée',
            'title' => 'Information',
            'body' => 'Ce compte est en lecture seule.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
        ])->assertForbidden();
        $this->postJson("/api/v1/admin/notifications/campaigns/{$campaign->id}/preview")
            ->assertForbidden();
    }

    public function test_admin_notification_queries_cannot_read_another_staff_members_notifications(): void
    {
        $firstStaff = $this->createStaff(['admin.notifications.manage']);
        $secondStaff = $this->createStaff(['admin.notifications.manage']);
        $own = Notification::create([
            'user_id' => $firstStaff->id,
            'title' => 'Alerte interne',
            'body' => 'Alerte attribuée à cet agent.',
            'type' => 'system',
            'is_read' => false,
            'is_active' => true,
        ]);
        $other = Notification::create([
            'user_id' => $secondStaff->id,
            'title' => 'Alerte privée',
            'body' => 'Ne doit pas être visible par le premier agent.',
            'type' => 'system',
            'is_read' => false,
            'is_active' => true,
        ]);

        Sanctum::actingAs($firstStaff);
        $this->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonFragment(['id' => $own->id])
            ->assertJsonMissing(['id' => $other->id]);
        $this->getJson("/api/v1/admin/notifications/{$other->id}")->assertNotFound();
        $this->postJson("/api/v1/admin/notifications/{$other->id}/read")->assertNotFound();
    }

    private function createStaff(array $permissionNames): User
    {
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        // Keep the middleware's staff role marker, but do not inherit its
        // global seeded permissions; each fixture receives a scoped role below.
        $staffRole->forceFill(['is_active' => true])->save();
        $staffRole->permissions()->detach();

        $permissionIds = collect($permissionNames)->map(function (string $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'notifications',
                    'action' => 'manage',
                    'is_active' => true,
                    'is_system' => true,
                ]
            );

            return $permission->id;
        });
        // Each fixture gets only its own explicit permissions.
        $permissionRole = Role::create([
            'name' => 'admin_staff_test_' . uniqid(),
            'display_name' => 'Personnel test permissions',
            'level' => 80,
            'is_active' => true,
            'is_system' => true,
        ]);
        $permissionRole->permissions()->sync($permissionIds->all());
        $staff = User::create([
            'name' => 'Personnel test',
            'email' => uniqid('campaign-staff-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $staff->roles()->attach($staffRole->id);
        $staff->roles()->attach($permissionRole->id);
        $staff->refresh();
        $this->assertTrue($staff->hasRole('admin_staff'));
        $this->assertTrue($staff->hasAnyPermission($permissionNames));

        return $staff;
    }
}
