<?php

namespace App\Jobs\Notification;

use App\Models\Support\Notification;
use App\Models\Support\NotificationCampaign;
use App\Models\Support\NotificationCampaignDelivery;
use App\Models\User;
use App\Services\Notification\CampaignAudienceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendNotificationCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public readonly int $campaignId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('notification-campaign-'.$this->campaignId))->expireAfter(180)];
    }

    public function handle(CampaignAudienceService $audiences): void
    {
        if (! config('notifications.campaigns_enabled', true)) {
            return;
        }

        $campaign = NotificationCampaign::query()->find($this->campaignId);
        if (! $campaign || ! in_array($campaign->status, ['scheduled', 'processing', 'sending'], true)) {
            return;
        }
        if ($campaign->scheduled_at?->isFuture()) {
            return;
        }

        DB::transaction(function () use ($campaign, $audiences) {
            $locked = NotificationCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();
            if (! $locked || ! in_array($locked->status, ['scheduled', 'processing', 'sending'], true)) {
                return;
            }
            if (! $locked->audience_snapshot_at) {
                $audiences->snapshot($locked);
            }
            $locked->forceFill([
                'status' => 'sending',
                'started_at' => $locked->started_at ?? now(),
                'last_error' => null,
            ])->save();
        });

        // The audience snapshot updates total_recipients inside the transaction.
        // Refresh before calculating the final campaign state to avoid using the stale pre-snapshot value.
        $campaign->refresh();

        NotificationCampaignDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', ['pending', 'failed'])
            ->orderBy('id')
            ->chunkById(100, function ($deliveries) use ($campaign) {
                foreach ($deliveries as $delivery) {
                    if (! config('notifications.campaigns_enabled', true)) {
                        break;
                    }
                    $this->deliver($campaign, $delivery);
                }
            });

        $counts = $campaign->deliveries()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $sent = (int) ($counts['sent'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);
        $skipped = (int) ($counts['skipped'] ?? 0);
        $processed = $sent + $failed + $skipped;
        $pending = (int) ($counts['pending'] ?? 0) + (int) ($counts['processing'] ?? 0);

        $notSent = $failed + $skipped;
        $status = $pending > 0
            ? ($sent > 0 ? 'partially_sent' : 'failed')
            : ($campaign->total_recipients === 0 || ($notSent > 0 && $sent === 0)
                ? 'failed'
                : ($notSent > 0 ? 'partially_sent' : 'sent'));

        $campaign->forceFill([
            'status' => $status,
            'sent_count' => $sent,
            'failed_count' => $failed,
            'skipped_count' => $skipped,
            'processed_count' => $processed,
            'completed_at' => now(),
            'last_error' => $campaign->total_recipients === 0
                ? 'Aucun destinataire admissible au moment du lancement.'
                : ($pending > 0
                    ? 'Certaines livraisons restent en attente et nécessitent une reprise.'
                    : ($notSent > 0 ? 'Certains destinataires ont été exclus ou leur notification a échoué.' : null)),
        ])->save();
    }

    private function deliver(NotificationCampaign $campaign, NotificationCampaignDelivery $delivery): void
    {
        try {
            DB::transaction(function () use ($campaign, $delivery) {
                $locked = NotificationCampaignDelivery::query()
                    ->whereKey($delivery->id)
                    ->lockForUpdate()
                    ->first();
                if (! $locked || $locked->status === 'sent' || $locked->status === 'skipped') {
                    return;
                }

                $user = User::query()->whereKey($locked->user_id)->first();
                if (! $user || ! $user->is_active || $user->trashed()
                    || ! in_array($user->account_status ?? 'active', ['active'], true)) {
                    $locked->forceFill(['status' => 'skipped', 'processed_at' => now(), 'error_code' => 'RECIPIENT_INACTIVE'])->save();
                    return;
                }

                $global = DB::table('user_notification_preferences')
                    ->where('user_id', $user->id)
                    ->where('event_key', 'all_notifications')
                    ->value('in_app_enabled');
                $specific = DB::table('user_notification_preferences')
                    ->where('user_id', $user->id)
                    ->where('event_key', 'platform_announcements')
                    ->value('in_app_enabled');
                if (($global !== null && (int) $global === 0) || ($specific !== null && (int) $specific === 0)) {
                    $locked->forceFill(['status' => 'skipped', 'processed_at' => now(), 'error_code' => 'PREFERENCE_DISABLED'])->save();
                    return;
                }

                $locked->forceFill([
                    'status' => 'processing',
                    'attempts' => $locked->attempts + 1,
                    'error_code' => null,
                ])->save();

                $notification = Notification::withTrashed()->firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'deduplication_key' => 'campaign:'.$campaign->id.':user:'.$user->id.':in_app',
                    ],
                    [
                        'title' => $campaign->title,
                        'body' => $campaign->body,
                        'data' => ['campaign_id' => $campaign->id, 'category' => 'platform_announcement'],
                        'type' => 'system',
                        'target_type' => 'notification_campaign',
                        'target_id' => (string) $campaign->id,
                        'is_read' => false,
                        'is_active' => true,
                        'received_at' => now(),
                    ],
                );

                if ($notification->trashed()) {
                    $notification->restore();
                }

                $locked->forceFill([
                    'notification_id' => $notification->id,
                    'status' => 'sent',
                    'sent_at' => $locked->sent_at ?? now(),
                    'processed_at' => now(),
                    'error_code' => null,
                ])->save();
            });
        } catch (Throwable $exception) {
            report($exception);
            NotificationCampaignDelivery::query()->whereKey($delivery->id)->update([
                'status' => 'failed',
                'attempts' => DB::raw('attempts + 1'),
                'error_code' => 'DELIVERY_FAILED',
                'processed_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $campaign = NotificationCampaign::query()
            ->whereKey($this->campaignId)
            ->whereIn('status', ['scheduled', 'processing', 'sending'])
            ->first();

        if ($campaign) {
            $sentCount = $campaign->deliveries()->where('status', 'sent')->count();
            $campaign->forceFill([
                'sent_count' => $sentCount,
                'status' => $sentCount > 0 ? 'partially_sent' : 'failed',
                'last_error' => 'Le traitement de la campagne a échoué.',
                'completed_at' => now(),
            ])->save();
        }
        if ($exception) {
            report($exception);
        }
    }
}
