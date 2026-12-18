<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendNotificationCampaignJob;
use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Services\Notification\AdminNotificationCampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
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
            'title' => 'Maintenance planifiée',
            'body' => 'Le service sera momentanément indisponible.',
            'audience' => 'all',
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
        $client = User::create([
            'name' => 'Locataire test',
            'email' => 'campaign-tenant@logefacile.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $client->roles()->attach($tenantRole->id);
        $campaign = NotificationCampaign::create([
            'title' => 'Information importante',
            'body' => 'Message réservé aux locataires.',
            'audience' => 'tenant',
            'channels' => ['in_app'],
            'status' => 'processing',
        ]);

        $job = new SendNotificationCampaignJob($campaign->id);
        $job->handle(app(AdminNotificationCampaignService::class));
        $job->handle(app(AdminNotificationCampaignService::class));

        $this->assertSame(1, Notification::query()
            ->where('target_type', 'notification_campaign')
            ->where('target_id', (string) $campaign->id)
            ->where('user_id', $client->id)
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
            ->handle(app(AdminNotificationCampaignService::class));

        $this->assertSame(1, Notification::query()
            ->where('target_type', 'notification_campaign')
            ->where('target_id', (string) $campaign->id)
            ->where('user_id', $owner->id)
            ->count());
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
        $staffRole->permissions()->sync($permissionIds);
        $staff = User::create([
            'name' => 'Personnel test',
            'email' => uniqid('campaign-staff-', true) . '@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $staff->roles()->attach($staffRole->id);

        return $staff;
    }
}