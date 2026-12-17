<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendNotificationCampaignJob;
use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Models\User\UserNotificationPreference;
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
        $clientRole = Role::create([
            'name' => 'client',
            'display_name' => 'Client',
            'level' => 10,
            'is_active' => true,
            'is_system' => true,
        ]);
        $client = User::create([
            'name' => 'Client test',
            'email' => 'campaign-client@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $client->roles()->attach($clientRole->id);
        $optedOutClient = User::create([
            'name' => 'Client sans notifications',
            'email' => 'campaign-optout@shoppro.test',
            'password' => 'password',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $optedOutClient->roles()->attach($clientRole->id);
        UserNotificationPreference::create([
            'user_id' => $optedOutClient->id,
            'event_key' => 'all_notifications',
            'in_app_enabled' => false,
        ]);
        $campaign = NotificationCampaign::create([
            'title' => 'Information importante',
            'body' => 'Message réservé aux clients.',
            'audience' => 'client',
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
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $optedOutClient->id,
            'target_type' => 'notification_campaign',
            'target_id' => (string) $campaign->id,
        ]);
        $this->assertSame(1, $campaign->deliveries()->where('status', 'sent')->count());
        $this->assertSame('sent', $campaign->fresh()->status);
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