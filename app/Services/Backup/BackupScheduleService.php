<?php

namespace App\Services\Backup;

use App\Jobs\Backup\CreateBackupJob;
use App\Models\Backup;
use App\Models\BackupScheduleSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BackupScheduleService
{
    public function dispatchIfDue(): bool
    {
        $now = now();
        $backup = DB::transaction(function () use ($now): ?Backup {
            $settings = BackupScheduleSetting::query()->whereKey(1)->lockForUpdate()->first();
            if ($settings === null || ! $settings->enabled) return null;
            $scheduledTime = Carbon::parse($settings->daily_at)->format('H:i');
            if ($now->format('H:i') < $scheduledTime) return null;
            if ($settings->last_dispatched_on?->isSameDay($now)) return null;
            if (Backup::query()->whereIn('status', ['pending', 'running'])->exists()
                || \App\Models\BackupRestoration::query()->whereIn('status', ['pending', 'running'])->exists()) return null;

            $group = $now->day === 1 ? 'monthly' : ($now->isSunday() ? 'weekly' : 'daily');
            $backup = Backup::query()->create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'name' => 'Sauvegarde automatique '.$now->format('Y-m-d'),
                'type' => 'automatic',
                'scope' => 'full',
                'retention_group' => $group,
                'status' => 'pending',
                'disk' => (string) config('backup.disk', 'local'),
                'encryption_status' => 'pending',
                'created_by' => null,
                'expires_at' => match ($group) {
                    'monthly' => $now->copy()->addMonths($settings->monthly_retention_months),
                    'weekly' => $now->copy()->addWeeks($settings->weekly_retention_weeks),
                    default => $now->copy()->addDays($settings->daily_retention_days),
                },
            ]);
            $settings->forceFill(['last_dispatched_on' => $now->toDateString()])->save();
            return $backup;
        });

        if ($backup === null) return false;
        try {
            CreateBackupJob::dispatch($backup->id)->onQueue('backups');
        } catch (\Throwable $exception) {
            report($exception);
            $backup->forceFill([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'La tâche automatique n’a pas pu être mise en file.',
            ])->save();
            BackupScheduleSetting::query()->whereKey(1)->whereDate('last_dispatched_on', $now->toDateString())
                ->update(['last_dispatched_on' => null, 'updated_at' => now()]);
            return false;
        }
        return true;
    }
}
