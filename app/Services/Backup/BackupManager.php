<?php

namespace App\Services\Backup;

use App\Models\Admin\AdminLog;
use App\Models\Backup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BackupManager
{
    public function __construct(
        private readonly BackupArchiveService $archives,
        private readonly BackupEncryptionService $encryption,
        private readonly BackupStorageService $storage,
        private readonly BackupVerificationService $verification,
    ) {
    }

    public function create(Backup $backup): void
    {
        $root = rtrim((string) config('backup.work_directory'), DIRECTORY_SEPARATOR);
        $workspace = $root.DIRECTORY_SEPARATOR.$backup->uuid;
        $zipPath = $workspace.DIRECTORY_SEPARATOR.'archive.zip';
        $encryptedPath = $workspace.DIRECTORY_SEPARATOR.'archive.lfbackup';

        try {
            $this->storage->assertReady();
            if (! $this->encryption->keyIsConfigured()) {
                throw new RuntimeException('La clé de chiffrement des sauvegardes n’est pas configurée.');
            }
            File::ensureDirectoryExists($workspace, 0700, true);
            $backup->forceFill([
                'status' => 'running',
                'started_at' => now(),
                'error_message' => null,
            ])->save();

            $manifest = $this->archives->build($backup, $workspace, $zipPath);
            $keyId = $this->encryption->encryptFile($zipPath, $encryptedPath);
            $stored = $this->storage->store($backup, $encryptedPath);

            $backup->forceFill([
                'status' => 'running',
                'disk' => $stored['disk'],
                'file_path' => $stored['path'],
                'file_size' => $stored['size'],
                'checksum' => $stored['checksum'],
                'encryption_status' => 'aes-256-gcm:'.$keyId,
                'database_engine' => $manifest['database']['engine'] ?? null,
                'database_version' => $manifest['database']['version'] ?? null,
                'error_message' => null,
            ])->save();

            $this->verification->verify($backup->fresh(), allowInProgress: true);
            $backup->forceFill([
                'status' => 'completed',
                'verification_status' => 'valid',
                'last_verified_at' => now(),
                'completed_at' => now(),
            ])->save();

            $this->audit($backup, 'backup_completed', 'Sauvegarde chiffrée créée.', true);
        } catch (\Throwable $exception) {
            report($exception);
            if ($backup->file_path !== null) {
                try {
                    $this->storage->delete($backup);
                } catch (\Throwable $cleanupException) {
                    Log::critical('Incomplete LogeFacile backup archive could not be deleted.', [
                        'backup_uuid' => $backup->uuid,
                        'exception_class' => $cleanupException::class,
                    ]);
                }
            }
            $backup->forceFill([
                'status' => 'failed',
                'encryption_status' => 'failed',
                'file_path' => null,
                'file_size' => null,
                'checksum' => null,
                'completed_at' => now(),
                'error_message' => 'La tâche de sauvegarde a échoué. Consultez les journaux protégés du serveur.',
            ])->save();
            $this->audit($backup, 'backup_failed', 'La tâche de sauvegarde a échoué.', false);
            Log::error('LogeFacile backup job failed.', [
                'backup_uuid' => $backup->uuid,
                'exception_class' => $exception::class,
            ]);
        } finally {
            $this->removeWorkspace($root, $workspace);
        }
    }

    private function audit(Backup $backup, string $action, string $description, bool $success): void
    {
        try {
            AdminLog::create([
                'user_id' => $backup->created_by,
                'action' => $action,
                'module' => 'backups',
                'description' => $description,
                'target_type' => Backup::class,
                'target_id' => $backup->id,
                'new_data' => ['backup_uuid' => $backup->uuid, 'scope' => $backup->scope, 'status' => $backup->status],
                'is_successful' => $success,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('LogeFacile backup audit record could not be saved.', [
                'backup_uuid' => $backup->uuid,
                'exception_class' => $exception::class,
            ]);
        }
    }

    private function removeWorkspace(string $root, string $workspace): void
    {
        $realRoot = realpath($root);
        $realWorkspace = realpath($workspace);
        if ($realRoot === false || $realWorkspace === false) return;
        $rootPrefix = rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (str_starts_with($realWorkspace, $rootPrefix)) File::deleteDirectory($realWorkspace);
    }
}
