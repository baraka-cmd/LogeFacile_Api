<?php

namespace App\Services\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class BackupVerificationService
{
    public function __construct(
        private readonly BackupStorageService $storage,
        private readonly BackupEncryptionService $encryption,
    ) {
    }

    public function verify(Backup $backup, bool $allowInProgress = false): array
    {
        if ((! $allowInProgress && $backup->status !== 'completed')
            || ($allowInProgress && ! in_array($backup->status, ['running', 'completed'], true))
            || ! $backup->checksum || ! $backup->file_path) {
            throw new RuntimeException('Seule une sauvegarde terminée peut être vérifiée.');
        }
        $root = rtrim((string) config('backup.work_directory'), DIRECTORY_SEPARATOR);
        $workspace = $root.DIRECTORY_SEPARATOR.'verify-'.$backup->uuid.'-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($workspace, 0700, true);
        $encryptedPath = $workspace.DIRECTORY_SEPARATOR.'backup.lfbackup';
        $archivePath = $workspace.DIRECTORY_SEPARATOR.'archive.zip';

        try {
            $this->storage->copyToLocal($backup, $encryptedPath);
            if (! hash_equals($backup->checksum, (string) hash_file('sha256', $encryptedPath))) {
                throw new RuntimeException('L’empreinte SHA-256 de la sauvegarde ne correspond pas.');
            }
            $this->encryption->decryptFile($encryptedPath, $archivePath);
            if (! class_exists(ZipArchive::class)) throw new RuntimeException('L’extension PHP zip n’est pas disponible.');

            $zip = new ZipArchive();
            if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('Le conteneur de sauvegarde est illisible.');
            }
            try {
                $this->verifyZipEntries($zip);
                $manifestRaw = $zip->getFromName('manifest.json');
                $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
                if (! is_array($manifest)
                    || ($manifest['format'] ?? null) !== 'logefacile-backup'
                    || ($manifest['backup_uuid'] ?? null) !== $backup->uuid
                    || ($manifest['scope'] ?? null) !== $backup->scope) {
                    throw new RuntimeException('Le manifeste de sauvegarde est absent ou incohérent.');
                }
                if (in_array($backup->scope, ['database', 'full'], true)) {
                    $sqlIndex = $zip->locateName('database.sql');
                    if ($sqlIndex === false || $zip->statIndex($sqlIndex)['size'] < 32) {
                        throw new RuntimeException('Le dump de la base est absent ou vide.');
                    }
                    if (empty($manifest['database']['tables']) || ! is_array($manifest['database']['tables'])) {
                        throw new RuntimeException('Le manifeste ne contient pas les tables de la base.');
                    }
                }

                $filesVerified = 0;
                foreach (($manifest['files'] ?? []) as $entry) {
                    $path = 'files/'.($entry['disk'] ?? '').'/'.($entry['path'] ?? '');
                    if (! is_string($entry['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/', $entry['sha256'])) {
                        throw new RuntimeException('Une empreinte de média est invalide.');
                    }
                    $stream = $zip->getStream($path);
                    if (! is_resource($stream)) throw new RuntimeException('Un média déclaré manque dans l’archive.');
                    try {
                        $hash = hash_init('sha256');
                        $size = 0;
                        while (! feof($stream)) {
                            $chunk = fread($stream, 1024 * 1024);
                            if ($chunk === false) throw new RuntimeException('Lecture d’un média archivé impossible.');
                            $size += strlen($chunk);
                            hash_update($hash, $chunk);
                        }
                        if (! hash_equals($entry['sha256'], hash_final($hash)) || $size !== (int) ($entry['size'] ?? -1)) {
                            throw new RuntimeException('L’intégrité d’un média archivé a échoué.');
                        }
                    } finally {
                        fclose($stream);
                    }
                    $filesVerified++;
                }
            } finally {
                $zip->close();
            }

            return [
                'checksum_valid' => true,
                'encryption_valid' => true,
                'archive_valid' => true,
                'files_verified' => $filesVerified,
                'database_tables' => count($manifest['database']['tables'] ?? []),
            ];
        } finally {
            $this->removeWorkspace($root, $workspace);
        }
    }

    private function verifyZipEntries(ZipArchive $zip): void
    {
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $metadata = $zip->statIndex($index);
            $name = $zip->getNameIndex($index);
            $stream = $zip->getStreamIndex($index);
            if (! is_array($metadata) || ! is_string($name) || ! is_resource($stream)) {
                throw new RuntimeException('Un élément de l’archive est inaccessible.');
            }

            $size = 0;
            try {
                while (! feof($stream)) {
                    $chunk = @fread($stream, 1024 * 1024);
                    if ($chunk === false) throw new RuntimeException('Le contrôle de l’archive a échoué.');
                    $size += strlen($chunk);
                }
            } finally {
                fclose($stream);
            }
            if ($size !== (int) ($metadata['size'] ?? -1)) {
                throw new RuntimeException('La taille d’un élément archivé ne correspond pas.');
            }
        }
    }

    private function removeWorkspace(string $root, string $workspace): void
    {
        $realRoot = realpath($root);
        $realWorkspace = realpath($workspace);
        if ($realRoot !== false && $realWorkspace !== false
            && str_starts_with($realWorkspace, rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            File::deleteDirectory($realWorkspace);
        }
    }
}
