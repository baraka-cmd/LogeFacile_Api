<?php

namespace App\Jobs\Backup;

use App\Models\BackupRestoration;
use App\Services\Backup\BackupRestorationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RestoreBackupJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 7200;

    public function __construct(public readonly int $restorationId)
    {
        $this->onQueue('backups');
    }

    public function handle(BackupRestorationService $restorationService): void
    {
        $restoration = BackupRestoration::query()->find($this->restorationId);
        if ($restoration === null || $restoration->status !== 'pending') return;
        $restoration->forceFill(['status' => 'running', 'started_at' => now()])->save();

        try {
            $result = $restorationService->restoreForVerification($restoration);
            $restoration->forceFill([
                'status' => 'completed',
                'result' => $result,
                'completed_at' => now(),
                'error_message' => null,
                'sandbox_database' => null,
            ])->save();
        } catch (\Throwable $exception) {
            report($exception);
            Log::error('LogeFacile isolated restore verification failed.', [
                'operation_id' => $restoration->operation_id,
                'exception_class' => $exception::class,
            ]);
            $restoration->forceFill([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'Le test de restauration isolée a échoué. Consultez les journaux protégés du serveur.',
            ])->save();
        }
    }
}
