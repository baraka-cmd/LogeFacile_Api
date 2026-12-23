<?php

namespace App\Jobs\Backup;

use App\Models\Backup;
use App\Services\Backup\BackupManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreateBackupJob implements ShouldQueue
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

    public function handle(BackupManager $manager): void
    {
        $backup = Backup::query()->find($this->backupId);
        if ($backup === null || $backup->status !== 'pending') return;
        $manager->create($backup);
    }
}
