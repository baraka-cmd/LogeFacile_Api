<?php

namespace App\Jobs\Notification;

use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Services\Notification\AdminNotificationCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendNotificationCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $campaignId) {}

    public function handle(AdminNotificationCampaignService $campaignService): void
    {
        $campaign = NotificationCampaign::query()->find($this->campaignId);
        if (! $campaign || ! in_array($campaign->status, ['scheduled', 'processing'], true)) {
            return;
        }
        if ($campaign->scheduled_at?->isFuture()) {
            return;
        }

        $campaign->update([
            'status' => 'processing',
            'started_at' => $campaign->started_at ?? now(),
            'last_error' => null,
        ]);
        $recipients = $campaignService->audienceQuery($campaign->audience);
        $recipients->whereNotIn('users.id', DB::table('user_notification_preferences')
            ->select('user_id')
            ->where('event_key', 'platform_announcements')
            ->where('in_app_enabled', false));
        $recipients->whereNotIn('users.id', DB::table('user_notification_preferences')
            ->select('user_id')
            ->where('event_key', 'all_notifications')
            ->where('in_app_enabled', false));
        $campaign->update(['total_recipients' => (clone $recipients)->count()]);

        $recipients->select('users.id as id')->chunkById(200, function ($users) use ($campaign) {
            foreach ($users as $user) {
                try {
                    DB::transaction(function () use ($campaign, $user) {
                        DB::table('notification_campaign_deliveries')->insertOrIgnore([
                            'campaign_id' => $campaign->id,
                            'user_id' => $user->id,
                            'status' => 'pending',
                            'attempts' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $delivery = $campaign->deliveries()
                            ->where('user_id', $user->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($delivery->status === 'sent') {
                            return;
                        }

                        $delivery->update([
                            'status' => 'processing',
                            'attempts' => $delivery->attempts + 1,
                            'error_code' => null,
                        ]);
                        $notification = Notification::create([
                            'user_id' => $user->id,
                            'title' => $campaign->title,
                            'body' => $campaign->body,
                            'type' => 'system',
                            'target_type' => 'notification_campaign',
                            'target_id' => (string) $campaign->id,
                            'sent_at' => now(),
                            'is_active' => true,
                        ]);
                        $delivery->update([
                            'notification_id' => $notification->id,
                            'status' => 'sent',
                            'sent_at' => now(),
                        ]);
                    });
                } catch (Throwable $exception) {
                    report($exception);
                    DB::table('notification_campaign_deliveries')->insertOrIgnore([
                        'campaign_id' => $campaign->id,
                        'user_id' => $user->id,
                        'status' => 'pending',
                        'attempts' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('notification_campaign_deliveries')
                        ->where('campaign_id', $campaign->id)
                        ->where('user_id', $user->id)
                        ->increment('attempts', 1, [
                            'status' => 'failed',
                            'error_code' => 'DELIVERY_FAILED',
                            'updated_at' => now(),
                        ]);
                }
            }
        });

        $sent = $campaign->deliveries()->where('status', 'sent')->count();
        $failed = $campaign->deliveries()->where('status', 'failed')->count();
        $campaign->update([
            'status' => $failed > 0
                ? ($sent > 0 ? 'partial' : 'failed')
                : 'sent',
            'sent_count' => $sent,
            'failed_count' => $failed,
            'completed_at' => now(),
            'last_error' => $failed > 0 ? 'Certaines livraisons ont échoué.' : null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        NotificationCampaign::query()
            ->whereKey($this->campaignId)
            ->whereIn('status', ['scheduled', 'processing'])
            ->update([
                'status' => 'failed',
                'last_error' => 'Le traitement de la campagne a échoué.',
                'completed_at' => now(),
            ]);

        if ($exception) {
            report($exception);
        }
    }
}
