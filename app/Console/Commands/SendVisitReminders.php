<?php

namespace App\Console\Commands;

use App\Models\Support\Notification;
use App\Models\User\UserNotificationPreference;
use App\Models\Visit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendVisitReminders extends Command
{
    protected $signature = 'visits:send-reminders';

    protected $description = 'Send scheduled reminders for confirmed visits';

    public function handle(): int
    {
        $now = now()->startOfMinute();
        $reminderWindows = [
            [
                'label' => '24h',
                'from' => $now->copy()->addHours(24)->subMinute(),
                'to' => $now->copy()->addHours(24)->addMinute(),
                'title' => 'Visite prévue demain',
                'body' => 'Rappel : votre visite est prévue dans environ 24 heures.',
            ],
            [
                'label' => '1h',
                'from' => $now->copy()->addHour()->subMinute(),
                'to' => $now->copy()->addHour()->addMinute(),
                'title' => 'Visite prévue bientôt',
                'body' => 'Rappel : votre visite est prévue dans environ une heure.',
            ],
        ];

        $sent = 0;
        foreach ($reminderWindows as $window) {
            Visit::query()
                ->where('status', 'confirmed')
                ->whereBetween('scheduled_at', [$window['from'], $window['to']])
                ->with(['listing:id,title'])
                ->orderBy('id')
                ->chunkById(100, function ($visits) use ($window, &$sent) {
                    foreach ($visits as $visit) {
                        foreach ([$visit->tenant_id, $visit->owner_id] as $userId) {
                            $key = "visit:{$visit->id}:reminder:{$window['label']}:user:{$userId}";
                            $created = DB::transaction(function () use (
                                $visit,
                                $window,
                                $userId,
                                $key,
                            ) {
                                $globalEnabled = UserNotificationPreference::query()
                                    ->where('user_id', $userId)
                                    ->where('event_key', 'all_notifications')
                                    ->value('in_app_enabled');
                                if ($globalEnabled !== null && ! (bool) $globalEnabled) {
                                    return false;
                                }

                                $enabled = UserNotificationPreference::query()
                                    ->where('user_id', $userId)
                                    ->where('event_key', 'visit_updates')
                                    ->value('in_app_enabled');
                                if ($enabled !== null && ! (bool) $enabled) {
                                    return false;
                                }

                                $existing = Notification::withTrashed()
                                    ->where('user_id', $userId)
                                    ->where('deduplication_key', $key)
                                    ->exists();
                                if ($existing) {
                                    if ($existing->trashed()) {
                                        $existing->restore();
                                    }
                                    return false;
                                }

                                Notification::create([
                                    'user_id' => $userId,
                                    'title' => $window['title'],
                                    'body' => $window['body'].' Logement : '.$visit->listing->title.'.',
                                    'data' => [
                                        'visit_id' => $visit->id,
                                        'action' => 'reminder',
                                        'reminder' => $window['label'],
                                    ],
                                    'deduplication_key' => $key,
                                    'type' => 'system',
                                    'target_type' => 'visit',
                                    'target_id' => (string) $visit->id,
                                    'is_read' => false,
                                    'is_active' => true,
                                    'received_at' => now(),
                                ]);

                                return true;
                            });

                            if ($created) {
                                $sent++;
                            }
                        }
                    }
                });
        }

        $this->info("Sent {$sent} visit reminder(s).");

        return self::SUCCESS;
    }
}
