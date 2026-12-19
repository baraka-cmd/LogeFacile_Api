<?php

namespace App\Console\Commands;

use App\Models\Support\NotificationCampaign;
use App\Services\Notification\AdminNotificationCampaignService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchScheduledNotificationCampaigns extends Command
{
    protected $signature = 'notifications:dispatch-scheduled-campaigns';

    protected $description = 'Dispatch due and approved LogeFacile notification campaigns';

    public function handle(AdminNotificationCampaignService $campaigns): int
    {
        if (! config('notifications.campaigns_enabled', true)) {
            $this->warn('La distribution des campagnes est désactivée par la configuration.');
            return self::SUCCESS;
        }

        $dispatched = 0;

        NotificationCampaign::query()
            ->where(function ($query) {
                $query->where(function ($scheduled) {
                    $scheduled->where('status', 'scheduled')
                        ->whereNotNull('scheduled_at')
                        ->where('scheduled_at', '<=', now());
                })->orWhere(function ($stalled) {
                    $stalled->whereIn('status', ['processing', 'sending'])
                        ->where('updated_at', '<=', now()->subMinutes(10));
                });
            })
            ->orderBy('id')
            ->chunkById(100, function ($items) use ($campaigns, &$dispatched) {
                foreach ($items as $item) {
                    DB::transaction(function () use ($item, $campaigns, &$dispatched) {
                        $campaign = NotificationCampaign::query()
                            ->whereKey($item->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $campaign) {
                            return;
                        }

                        $isDue = $campaign->status === 'scheduled'
                            && $campaign->scheduled_at !== null
                            && $campaign->scheduled_at->isPast();
                        $isStalled = in_array($campaign->status, ['processing', 'sending'], true)
                            && $campaign->updated_at?->lte(now()->subMinutes(10));

                        if (! $isDue && ! $isStalled) {
                            return;
                        }

                        if ($isDue && $campaign->requires_approval && ! $campaign->approved_at) {
                            $campaign->forceFill([
                                'status' => 'failed',
                                'last_error' => 'Campagne planifiée sans approbation valide.',
                                'completed_at' => now(),
                            ])->save();
                            return;
                        }

                        if ($isStalled) {
                            $campaign->deliveries()->where('status', 'processing')->update([
                                'status' => 'failed',
                                'error_code' => 'STALE_PROCESSING',
                                'processed_at' => null,
                                'updated_at' => now(),
                            ]);
                        }

                        if (! $campaign->audience_snapshot_at) {
                            $campaigns->snapshot($campaign);
                        }

                        $campaign->forceFill(['status' => 'processing'])->save();
                        $campaigns->dispatch($campaign);
                        $dispatched++;
                    });
                }
            });

        $this->info("{$dispatched} campagne(s) planifiée(s) envoyée(s) en file.");

        return self::SUCCESS;
    }
}
