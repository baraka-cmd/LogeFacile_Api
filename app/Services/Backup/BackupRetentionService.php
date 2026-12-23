<?php

namespace App\Services\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\Log;

class BackupRetentionService
{
    public function expiryFor(string $type, string $group): ?\Illuminate\Support\Carbon
    {
        $schedule = \App\Models\BackupScheduleSetting::current();
        return match ($group) {
            'daily' => now()->addDays($schedule->daily_retention_days),
            'weekly' => now()->addWeeks($schedule->weekly_retention_weeks),
            'monthly' => now()->addMonths($schedule->monthly_retention_months),
            default => now()->addDays($type === 'manual'
                ? $schedule->manual_retention_days
                : $schedule->daily_retention_days),
        };
    }

    public function cleanupExpired(): int
    {
        $deleted = 0;
        Backup::query()->where('status', 'completed')->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereDoesntHave('restorations', fn ($query) => $query->whereIn('status', ['pending', 'running']))
            ->orderBy('id')->chunkById(100, function ($backups) use (&$deleted): void {
                foreach ($backups as $backup) {
                    try {
                        app(BackupStorageService::class)->delete($backup);
                        $backup->delete();
                        $deleted++;
                    } catch (\Throwable $exception) {
                        Log::warning('Expired LogeFacile backup could not be removed.', [
                            'backup_uuid' => $backup->uuid,
                            'exception_class' => $exception::class,
                        ]);
                    }
                }
            });
        return $deleted;
    }
}
