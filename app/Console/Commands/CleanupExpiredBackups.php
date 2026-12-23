<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupRestorationService;
use App\Services\Backup\BackupRetentionService;
use Illuminate\Console\Command;

class CleanupExpiredBackups extends Command
{
    protected $signature = 'backups:cleanup-expired';
    protected $description = 'Supprime les archives expirées et les bases de test abandonnées.';

    public function handle(BackupRetentionService $retention, BackupRestorationService $restoration): int
    {
        $deleted = $retention->cleanupExpired();
        $sandboxes = $restoration->cleanupAbandonedSandboxes();
        $this->info("Archives supprimées : {$deleted}; bases isolées nettoyées : {$sandboxes}.");
        return self::SUCCESS;
    }
}
