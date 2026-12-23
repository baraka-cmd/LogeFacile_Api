<?php

namespace App\Services\Backup;

use RuntimeException;

/** Streaming AES-256-GCM envelope; each chunk has a unique nonce and authenticated sequence. */
class BackupEncryptionService
{
    private const MAGIC = 'LFBK1';
    private const NONCE_BYTES = 12;
    private const TAG_BYTES = 16;

    public function encryptFile(string $source, string $destination): string
    {
        $keyId = (string) config('backup.key_id', 'v1');
        if (! preg_match('/^[A-Za-z0-9_-]{1,32}$/', $keyId)) {
            throw new RuntimeException('La version de clé de sauvegarde est invalide.');
        }

        $header = self::MAGIC.chr(strlen($keyId)).$keyId;
        $input = @fopen($source, 'rb');
        $output = @fopen($destination, 'wb');
        if (! is_resource($input) || ! is_resource($output)) {
            if (is_resource($input)) fclose($input);
            if (is_resource($output)) fclose($output);
            throw new RuntimeException('Le fichier temporaire de sauvegarde est inaccessible.');
        }

        try {
            $this->writeAll($output, $header);
            $key = $this->keyFor($keyId);
            $index = 0;
            $chunkBytes = max(65536, (int) config('backup.chunk_bytes', 1048576));

            while (! feof($input)) {
                $plain = fread($input, $chunkBytes);
                if ($plain === false) {
                    throw new RuntimeException('Lecture de l’archive temporaire impossible.');
                }
                if ($plain === '' && feof($input)) break;

                $length = strlen($plain);
                $nonce = random_bytes(self::NONCE_BYTES);
                $aad = $header.pack('N', $index).pack('N', $length);
                $tag = '';
                $cipher = openssl_encrypt(
                    $plain,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $aad,
                    self::TAG_BYTES,
                );
                if ($cipher === false || strlen($tag) !== self::TAG_BYTES) {
                    throw new RuntimeException('Le chiffrement de la sauvegarde a échoué.');
                }

                $this->writeAll($output, pack('N', $length).$nonce.$tag.$cipher);
                $index++;
            }

            // An authenticated footer prevents a valid archive from being truncated at a chunk boundary.
            $nonce = random_bytes(self::NONCE_BYTES);
            $tag = '';
            $footerAad = $header.pack('N', $index).pack('N', 0).'END';
            $footer = openssl_encrypt('', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $footerAad, self::TAG_BYTES);
            if ($footer === false || strlen($tag) !== self::TAG_BYTES) {
                throw new RuntimeException('La finalisation du chiffrement a échoué.');
            }
            $this->writeAll($output, pack('N', 0).$nonce.$tag);
            fflush($output);

            return $keyId;
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function decryptFile(string $source, string $destination): string
    {
        $input = @fopen($source, 'rb');
        $output = @fopen($destination, 'wb');
        if (! is_resource($input) || ! is_resource($output)) {
            if (is_resource($input)) fclose($input);
            if (is_resource($output)) fclose($output);
            throw new RuntimeException('L’archive chiffrée est inaccessible.');
        }

        try {
            $magic = $this->readExact($input, strlen(self::MAGIC));
            $keyLength = ord($this->readExact($input, 1));
            if ($magic !== self::MAGIC || $keyLength < 1 || $keyLength > 32) {
                throw new RuntimeException('Format de sauvegarde inconnu.');
            }
            $keyId = $this->readExact($input, $keyLength);
            if (! preg_match('/^[A-Za-z0-9_-]{1,32}$/', $keyId)) {
                throw new RuntimeException('Version de clé invalide dans l’archive.');
            }
            $header = self::MAGIC.chr($keyLength).$keyId;
            $key = $this->keyFor($keyId);
            $index = 0;
            $chunkBytes = max(65536, (int) config('backup.chunk_bytes', 1048576));

            while (true) {
                $length = unpack('Nlength', $this->readExact($input, 4))['length'];
                if ($length > $chunkBytes) {
                    throw new RuntimeException('Taille de bloc de sauvegarde invalide.');
                }
                $nonce = $this->readExact($input, self::NONCE_BYTES);
                $tag = $this->readExact($input, self::TAG_BYTES);

                if ($length === 0) {
                    $footerAad = $header.pack('N', $index).pack('N', 0).'END';
                    $footer = openssl_decrypt('', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $footerAad);
                    if ($footer === false || fread($input, 1) !== '') {
                        throw new RuntimeException('L’archive de sauvegarde est tronquée ou altérée.');
                    }
                    break;
                }

                $cipher = $this->readExact($input, $length);
                $aad = $header.pack('N', $index).pack('N', $length);
                $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
                if ($plain === false || strlen($plain) !== $length) {
                    throw new RuntimeException('L’intégrité cryptographique de la sauvegarde a échoué.');
                }
                $this->writeAll($output, $plain);
                $index++;
            }
            fflush($output);

            return $keyId;
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    public function keyIsConfigured(): bool
    {
        try {
            $this->keyFor((string) config('backup.key_id', 'v1'));
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    private function keyFor(string $keyId): string
    {
        $ring = (array) config('backup.key_ring', []);
        $encoded = $ring[$keyId] ?? null;
        if ($encoded === null && $keyId === (string) config('backup.key_id', 'v1')) {
            $encoded = config('backup.key');
        }

        if (is_string($encoded) && $encoded !== '') {
            $encoded = str_starts_with($encoded, 'base64:') ? substr($encoded, 7) : $encoded;
            $decoded = base64_decode($encoded, true);
            if (is_string($decoded) && strlen($decoded) === 32) return $decoded;
            throw new RuntimeException('La clé de sauvegarde doit être en base64 et contenir 32 octets.');
        }

        if ($keyId === (string) config('backup.key_id', 'v1') && app()->environment('local', 'testing')) {
            $appKey = (string) config('app.key');
            $appKey = str_starts_with($appKey, 'base64:')
                ? (base64_decode(substr($appKey, 7), true) ?: '')
                : $appKey;
            if ($appKey !== '') {
                return hash_hmac('sha256', 'logefacile-local-backup-key-v1', $appKey, true);
            }
        }

        throw new RuntimeException('La clé de chiffrement dédiée des sauvegardes n’est pas configurée.');
    }

    /** @param resource $stream */
    private function readExact($stream, int $length): string
    {
        $result = '';
        while (strlen($result) < $length && ! feof($stream)) {
            $part = fread($stream, $length - strlen($result));
            if ($part === false || $part === '') break;
            $result .= $part;
        }
        if (strlen($result) !== $length) {
            throw new RuntimeException('L’archive de sauvegarde est incomplète.');
        }
        return $result;
    }

    /** @param resource $stream */
    private function writeAll($stream, string $value): void
    {
        $offset = 0;
        while ($offset < strlen($value)) {
            $written = fwrite($stream, substr($value, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Écriture de l’archive de sauvegarde impossible.');
            }
            $offset += $written;
        }
    }
}
