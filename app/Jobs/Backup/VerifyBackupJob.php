<?php

namespace App\Jobs\Backup;

use App\Models\Backup;
use App\Services\Backup\BackupVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class VerifyBackupJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 3600;

    public function __construct(public readonly int $backupId)
    {
        $this->onQueue('backups');
    }

    public function handle(BackupVerificationService $verification): void
    {
        $backup = Backup::query()->find($this->backupId);
        if ($backup === null || $backup->status !== 'completed') return;
        $backup->forceFill(['verification_status' => 'running', 'verification_error' => null])->save();

        try {
            $result = $verification->verify($backup);
            $backup->forceFill([
                'verification_status' => 'valid',
                'last_verified_at' => now(),
                'verification_error' => null,
            ])->save();
            Log::info('LogeFacile backup integrity verification passed.', [
                'backup_uuid' => $backup->uuid,
                'files_verified' => $result['files_verified'],
            ]);
        } catch (\Throwable $exception) {
            report($exception);
            $backup->forceFill([
                'verification_status' => 'invalid',
                'last_verified_at' => now(),
                'verification_error' => 'La vérification a échoué. Consultez les journaux protégés du serveur.',
            ])->save();
        }
    }
}
