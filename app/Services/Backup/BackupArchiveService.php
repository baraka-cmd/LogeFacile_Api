<?php

namespace App\Services\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BackupArchiveService
{
    public function __construct(private readonly DatabaseBackupService $database)
    {
    }

    public function build(Backup $backup, string $workspace, string $archivePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('L’extension PHP zip est nécessaire pour créer une sauvegarde.');
        }

        $manifest = [
            'format' => 'logefacile-backup',
            'format_version' => 1,
            'backup_uuid' => $backup->uuid,
            'scope' => $backup->scope,
            'created_at' => now()->toISOString(),
            'application' => 'LogeFacile',
            'database' => null,
            'files' => [],
        ];

        if (in_array($backup->scope, ['database', 'full'], true)) {
            $sqlPath = $workspace.DIRECTORY_SEPARATOR.'database.sql';
            $manifest['database'] = $this->database->dumpTo($sqlPath);
        }

        $zip = new ZipArchive();
        $opened = $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) throw new RuntimeException('L’archive temporaire ne peut pas être créée.');

        try {
            if (isset($sqlPath)) $zip->addFile($sqlPath, 'database.sql');
            if (in_array($backup->scope, ['files', 'full'], true)) {
                $manifest['files'] = $this->addFiles($zip, $workspace);
            }
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } finally {
            if (! $zip->close()) throw new RuntimeException('L’archive temporaire n’a pas pu être finalisée.');
        }

        if (! is_file($archivePath) || filesize($archivePath) < 100) {
            throw new RuntimeException('L’archive temporaire est vide ou incomplète.');
        }

        return $manifest;
    }

    private function addFiles(ZipArchive $zip, string $workspace): array
    {
        $entries = [];
        $disks = array_unique((array) config('backup.file_disks', ['public', 'local']));
        foreach ($disks as $diskName) {
            if (! is_string($diskName) || ! is_array(config("filesystems.disks.{$diskName}"))) {
                throw new RuntimeException('Un disque média sélectionné pour la sauvegarde n’est pas configuré.');
            }
            $disk = Storage::disk($diskName);
            $diskConfig = config("filesystems.disks.{$diskName}");
            $localRoot = ($diskConfig['driver'] ?? null) === 'local' ? realpath($diskConfig['root']) : false;

            foreach ($disk->allFiles() as $path) {
                $path = str_replace('\\', '/', (string) $path);
                if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path)) continue;
                if ($diskName === 'local' && (str_starts_with($path, 'backups/') || str_starts_with($path, 'backup-work/'))) continue;

                $source = null;
                if ($localRoot !== false && method_exists($disk, 'path')) {
                    $candidate = $disk->path($path);
                    $real = realpath($candidate);
                    if ($real === false || ! is_file($real)
                        || ! str_starts_with($real, rtrim($localRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) continue;
                    $source = $real;
                } else {
                    $source = $this->copyDiskFileToWorkspace($diskName, $path, $workspace);
                }

                if (! $zip->addFile($source, 'files/'.$diskName.'/'.$path)) {
                    throw new RuntimeException('Un fichier média n’a pas pu être ajouté à l’archive.');
                }
                $entries[] = [
                    'disk' => $diskName,
                    'path' => $path,
                    'size' => (int) filesize($source),
                    'sha256' => hash_file('sha256', $source),
                ];
            }
        }

        return $entries;
    }

    private function copyDiskFileToWorkspace(string $diskName, string $path, string $workspace): string
    {
        $name = hash('sha256', $diskName."\0".$path).'.file';
        $targetPath = $workspace.DIRECTORY_SEPARATOR.'remote-'.$name;
        $source = Storage::disk($diskName)->readStream($path);
        $target = @fopen($targetPath, 'wb');
        if (! is_resource($source) || ! is_resource($target)) {
            if (is_resource($source)) fclose($source);
            if (is_resource($target)) fclose($target);
            throw new RuntimeException('Un fichier média ne peut pas être copié temporairement.');
        }
        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new RuntimeException('La copie temporaire d’un média a échoué.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
        return $targetPath;
    }
}
