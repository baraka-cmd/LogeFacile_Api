<?php

namespace Tests\Unit;

use App\Services\Backup\BackupEncryptionService;
use RuntimeException;
use Tests\TestCase;

class BackupEncryptionServiceTest extends TestCase
{
    public function test_it_round_trips_large_archives_with_authenticated_chunks(): void
    {
        config([
            'backup.key_id' => 'test-v1',
            'backup.key' => base64_encode(random_bytes(32)),
            'backup.key_ring' => [],
            'backup.chunk_bytes' => 65536,
        ]);

        $source = tempnam(sys_get_temp_dir(), 'lf-backup-source-');
        $encrypted = tempnam(sys_get_temp_dir(), 'lf-backup-cipher-');
        $decrypted = tempnam(sys_get_temp_dir(), 'lf-backup-plain-');
        $plain = random_bytes(180_000);

        try {
            file_put_contents($source, $plain);
            $service = app(BackupEncryptionService::class);

            self::assertSame('test-v1', $service->encryptFile($source, $encrypted));
            self::assertSame('test-v1', $service->decryptFile($encrypted, $decrypted));
            self::assertSame(hash('sha256', $plain), hash_file('sha256', $decrypted));
        } finally {
            @unlink($source);
            @unlink($encrypted);
            @unlink($decrypted);
        }
    }

    public function test_it_rejects_truncated_and_tampered_archives(): void
    {
        config([
            'backup.key_id' => 'test-v1',
            'backup.key' => base64_encode(random_bytes(32)),
            'backup.key_ring' => [],
            'backup.chunk_bytes' => 65536,
        ]);

        $source = tempnam(sys_get_temp_dir(), 'lf-backup-source-');
        $encrypted = tempnam(sys_get_temp_dir(), 'lf-backup-cipher-');
        $decrypted = tempnam(sys_get_temp_dir(), 'lf-backup-plain-');

        try {
            file_put_contents($source, random_bytes(90_000));
            $service = app(BackupEncryptionService::class);
            $service->encryptFile($source, $encrypted);

            $bytes = file_get_contents($encrypted);
            self::assertIsString($bytes);
            file_put_contents($encrypted, substr($bytes, 0, -1));
            try {
                $service->decryptFile($encrypted, $decrypted);
                self::fail('A truncated archive must not be accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }

            $service->encryptFile($source, $encrypted);
            $bytes = file_get_contents($encrypted);
            self::assertIsString($bytes);
            $offset = min(strlen($bytes) - 1, 40);
            $bytes[$offset] = chr(ord($bytes[$offset]) ^ 1);
            file_put_contents($encrypted, $bytes);
            try {
                $service->decryptFile($encrypted, $decrypted);
                self::fail('A tampered archive must not be accepted.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        } finally {
            @unlink($source);
            @unlink($encrypted);
            @unlink($decrypted);
        }
    }
}
