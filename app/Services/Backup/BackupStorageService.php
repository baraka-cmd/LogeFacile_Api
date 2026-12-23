<?php

namespace App\Services\Backup;

use App\Models\Backup;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BackupStorageService
{
    public function diskName(): string
    {
        return (string) config('backup.disk', 'local');
    }

    public function assertReady(): void
    {
        $name = $this->diskName();
        $diskConfig = config("filesystems.disks.{$name}");
        if (! is_array($diskConfig)) {
            throw new RuntimeException('Le disque privé des sauvegardes n’est pas configuré.');
        }
        if (($diskConfig['visibility'] ?? null) === 'public') {
            throw new RuntimeException('Le disque de sauvegarde doit rester privé.');
        }
        if (app()->environment('production')
            && ($diskConfig['driver'] ?? null) === 'local'
            && ! config('backup.allow_local_disk_in_production')) {
            throw new RuntimeException('Un stockage distant privé doit être configuré en production.');
        }

        try {
            Storage::disk($name)->makeDirectory('backups');
        } catch (\Throwable $exception) {
            report($exception);
            throw new RuntimeException('Le stockage privé des sauvegardes est indisponible.');
        }
    }

    public function store(Backup $backup, string $encryptedFile): array
    {
        $this->assertReady();
        $path = 'backups/'.now()->format('Y/m').'/'.$backup->uuid.'.lfbackup';
        $stream = @fopen($encryptedFile, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('Le fichier chiffré ne peut pas être lu.');
        }
        try {
            $stored = Storage::disk($this->diskName())->put($path, $stream, ['visibility' => 'private']);
        } finally {
            fclose($stream);
        }
        if (! $stored || ! Storage::disk($this->diskName())->exists($path)) {
            throw new RuntimeException('Le stockage n’a pas confirmé l’archive chiffrée.');
        }

        return [
            'disk' => $this->diskName(),
            'path' => $path,
            'size' => (int) filesize($encryptedFile),
            'checksum' => hash_file('sha256', $encryptedFile),
        ];
    }

    public function copyToLocal(Backup $backup, string $destination): void
    {
        $this->assertStoredPath($backup);
        $source = Storage::disk($backup->disk)->readStream($backup->file_path);
        $target = @fopen($destination, 'wb');
        if (! is_resource($source) || ! is_resource($target)) {
            if (is_resource($source)) fclose($source);
            if (is_resource($target)) fclose($target);
            throw new RuntimeException('La sauvegarde ne peut pas être lue depuis le stockage privé.');
        }
        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new RuntimeException('La copie temporaire de la sauvegarde a échoué.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    public function downloadResponse(Backup $backup)
    {
        $this->assertStoredPath($backup);
        $disk = Storage::disk($backup->disk);
        $hashStream = $disk->readStream($backup->file_path);
        if (! is_resource($hashStream)) throw new RuntimeException('La sauvegarde n’est pas disponible.');
        try {
            $hash = hash_init('sha256');
            while (! feof($hashStream)) {
                $chunk = fread($hashStream, 1024 * 1024);
                if ($chunk === false) throw new RuntimeException('La sauvegarde ne peut pas être vérifiée.');
                hash_update($hash, $chunk);
            }
            if (! is_string($backup->checksum) || ! hash_equals($backup->checksum, hash_final($hash))) {
                throw new RuntimeException('L’empreinte de la sauvegarde ne correspond pas.');
            }
        } finally {
            fclose($hashStream);
        }
        $stream = $disk->readStream($backup->file_path);
        if (! is_resource($stream)) throw new RuntimeException('La sauvegarde n’est pas disponible.');

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $backup->uuid.'.lfbackup', [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(Backup $backup): void
    {
        $this->assertStoredPath($backup);
        $disk = Storage::disk($backup->disk);
        $disk->delete($backup->file_path);
        if ($disk->exists($backup->file_path)) {
            throw new RuntimeException('L’archive chiffrée n’a pas pu être supprimée du stockage.');
        }
    }

    private function assertStoredPath(Backup $backup): void
    {
        $diskConfig = is_string($backup->disk) ? config('filesystems.disks.'.$backup->disk) : null;
        if (! is_array($diskConfig)
            || ($diskConfig['visibility'] ?? null) === 'public'
            || ! is_string($backup->file_path)
            || ! preg_match('#^backups/[0-9]{4}/[0-9]{2}/[a-f0-9-]{36}\.lfbackup$#', $backup->file_path)) {
            throw new RuntimeException('Le chemin de sauvegarde est invalide.');
        }
    }
}
