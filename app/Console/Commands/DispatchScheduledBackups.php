<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupScheduleService;
use Illuminate\Console\Command;

class DispatchScheduledBackups extends Command
{
    protected $signature = 'backups:dispatch-scheduled';
    protected $description = 'Place la sauvegarde LogeFacile quotidienne dans la file de travaux.';

    public function handle(BackupScheduleService $schedule): int
    {
        if ($schedule->dispatchIfDue()) $this->info('Sauvegarde automatique mise en file.');
        return self::SUCCESS;
    }
}
