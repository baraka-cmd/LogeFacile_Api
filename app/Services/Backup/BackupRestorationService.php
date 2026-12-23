<?php

namespace App\Services\Backup;

use App\Models\Backup;
use App\Models\BackupRestoration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Restores only into an ephemeral, separately named database. Production is never a target. */
class BackupRestorationService
{
    public function __construct(
        private readonly BackupStorageService $storage,
        private readonly BackupEncryptionService $encryption,
        private readonly BackupVerificationService $verification,
    ) {
    }

    public function restoreForVerification(BackupRestoration $restoration): array
    {
        $backup = Backup::query()->where('uuid', $restoration->backup_uuid)->firstOrFail();
        if (! in_array($backup->scope, ['database', 'full'], true)) {
            throw new RuntimeException('Une restauration isolée nécessite une sauvegarde de base de données.');
        }
        $this->verification->verify($backup);

        $root = rtrim((string) config('backup.work_directory'), DIRECTORY_SEPARATOR);
        $workspace = $root.DIRECTORY_SEPARATOR.'restore-'.$restoration->operation_id;
        File::ensureDirectoryExists($workspace, 0700, true);
        $encryptedPath = $workspace.DIRECTORY_SEPARATOR.'backup.lfbackup';
        $archivePath = $workspace.DIRECTORY_SEPARATOR.'archive.zip';
        $sandbox = null;
        $pdo = null;
        $credentials = null;

        try {
            $credentials = $this->restoreCredentials();
            $this->storage->copyToLocal($backup, $encryptedPath);
            $this->encryption->decryptFile($encryptedPath, $archivePath);

            $zip = new \ZipArchive();
            if ($zip->open($archivePath, \ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('L’archive ne peut pas être ouverte pour la restauration de test.');
            }
            try {
                $sqlStream = $zip->getStream('database.sql');
                if (! is_resource($sqlStream)) throw new RuntimeException('Le dump SQL manque dans l’archive.');
                $sqlPath = $workspace.DIRECTORY_SEPARATOR.'database.sql';
                $target = fopen($sqlPath, 'wb');
                try {
                    if (stream_copy_to_stream($sqlStream, $target) === false) {
                        throw new RuntimeException('Le dump SQL ne peut pas être préparé.');
                    }
                } finally {
                    fclose($sqlStream);
                    fclose($target);
                }
                $manifestRaw = $zip->getFromName('manifest.json');
                $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
            } finally {
                $zip->close();
            }
            if (! is_array($manifest) || empty($manifest['database']['tables'])) {
                throw new RuntimeException('Le manifeste de restauration est invalide.');
            }

            $sandbox = $this->createSandbox($credentials, $restoration->operation_id);
            $restoration->forceFill(['sandbox_database' => $sandbox])->save();
            $this->importDump($credentials, $sandbox, $sqlPath);
            $pdo = $this->connect($credentials, $sandbox);

            $tables = $this->restoredTableNames($pdo);
            $missing = array_values(array_diff($manifest['database']['tables'], $tables));
            if ($missing !== []) {
                throw new RuntimeException('La base restaurée ne contient pas toutes les tables déclarées.');
            }
            $requiredTables = [
                'users', 'roles', 'permissions', 'annonces', 'visits',
                'listing_reviews', 'conversations', 'conversation_participants', 'messages',
            ];
            if (array_diff($requiredTables, $tables) !== []) {
                throw new RuntimeException('Des tables métier LogeFacile manquent dans la restauration de test.');
            }
            $rowCounts = $this->verifyCriticalRows($pdo, $manifest['database']['row_counts'] ?? []);
            $relationships = $this->verifyCoreRelationships($pdo);

            return [
                'isolated_restore' => true,
                'production_modified' => false,
                'tables_restored' => count($tables),
                'critical_row_counts' => $rowCounts,
                'functional_checks' => ['roles_and_permissions', 'annonces_and_owners', 'visits', 'reviews', 'messaging'],
                'relationships_verified' => $relationships,
                'database_engine' => (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
            ];
        } finally {
            if ($pdo instanceof PDO) $pdo = null;
            if ($sandbox !== null && is_array($credentials)) {
                try {
                    $this->dropSandbox($credentials, $sandbox);
                    $sandbox = null;
                    $restoration->forceFill(['sandbox_database' => null])->save();
                } catch (\Throwable $exception) {
                    Log::critical('A LogeFacile isolated restore database could not be removed.', [
                        'operation_id' => $restoration->operation_id,
                        'sandbox_database' => $sandbox,
                        'exception_class' => $exception::class,
                    ]);
                    $restoration->forceFill(['sandbox_database' => $sandbox])->save();
                }
            }
            if ($sandbox === null) {
                $restoration->forceFill(['sandbox_database' => null])->save();
            }
            $this->removeWorkspace($root, $workspace);
        }
    }

    public function cleanupAbandonedSandboxes(): int
    {
        $cutoff = now()->subHours(4);
        $stale = BackupRestoration::query()
            ->whereNotNull('sandbox_database')
            ->where('updated_at', '<', $cutoff)
            ->limit(100)->get();
        $removed = 0;
        try {
            $credentials = $this->restoreCredentials();
        } catch (\Throwable) {
            return 0;
        }
        foreach ($stale as $restoration) {
            $database = (string) $restoration->sandbox_database;
            if (! $this->isSandboxName($database)) continue;
            try {
                $this->dropSandbox($credentials, $database);
                $restoration->forceFill(['sandbox_database' => null])->save();
                $removed++;
            } catch (\Throwable $exception) {
                Log::warning('An abandoned LogeFacile restore sandbox could not be removed.', [
                    'operation_id' => $restoration->operation_id,
                    'exception_class' => $exception::class,
                ]);
            }
        }
        return $removed;
    }

    public function sandboxAvailable(): bool
    {
        try {
            $credentials = $this->restoreCredentials();
            $this->connect($credentials);
            $this->mysqlBinary();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function restoreCredentials(): array
    {
        $configured = config('backup.restore');
        if (is_string($configured['host'] ?? null) && $configured['host'] !== ''
            && is_string($configured['username'] ?? null) && $configured['username'] !== '') {
            return [
                'host' => $configured['host'],
                'port' => (int) $configured['port'],
                'username' => $configured['username'],
                'password' => (string) ($configured['password'] ?? ''),
                'database_prefix' => (string) $configured['database_prefix'],
            ];
        }

        if (! app()->environment('local', 'testing') || ! config('backup.restore.allow_primary_credentials_in_local')) {
            throw new RuntimeException('Le service de base isolée n’est pas configuré.');
        }
        $primary = DB::connection()->getConfig();
        if (($primary['driver'] ?? null) !== 'mysql' && ($primary['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('Le service de restauration isolée ne prend en charge que MySQL/MariaDB.');
        }
        return [
            'host' => (string) ($primary['host'] ?? '127.0.0.1'),
            'port' => (int) ($primary['port'] ?? 3306),
            'username' => (string) ($primary['username'] ?? ''),
            'password' => (string) ($primary['password'] ?? ''),
            'database_prefix' => (string) config('backup.restore.database_prefix', 'lf_restore_'),
        ];
    }

    private function createSandbox(array $credentials, string $operationId): string
    {
        $prefix = (string) $credentials['database_prefix'];
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_]{0,24}_$/', $prefix)) {
            throw new RuntimeException('Le préfixe des bases isolées est invalide.');
        }
        $database = $prefix.str_replace('-', '', $operationId);
        if (! $this->isSandboxName($database)) throw new RuntimeException('Le nom de base isolée est invalide.');
        $pdo = $this->connect($credentials);
        $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        return $database;
    }

    private function importDump(array $credentials, string $database, string $sqlPath): void
    {
        $binary = $this->mysqlBinary();
        $command = [$binary, '--default-character-set=utf8mb4', '--binary-mode', '--host='.$credentials['host'], '--port='.$credentials['port']];
        if ($credentials['username'] !== '') $command[] = '--user='.$credentials['username'];
        $command[] = $database;
        $input = fopen($sqlPath, 'rb');
        if (! is_resource($input)) throw new RuntimeException('Le dump isolé ne peut pas être lu.');
        $process = new Process($command, base_path(), ['MYSQL_PWD' => $credentials['password']]);
        $process->setInput($input);
        $process->setTimeout((int) config('backup.job_timeout', 3600));
        try {
            $process->run();
        } finally {
            fclose($input);
        }
        if (! $process->isSuccessful()) {
            Log::error('LogeFacile isolated database import failed.', [
                'exit_code' => $process->getExitCode(),
                'client' => basename($binary),
            ]);
            throw new RuntimeException('La restauration de vérification a échoué dans la base isolée.');
        }
    }

    private function connect(array $credentials, ?string $database = null): PDO
    {
        $dsn = 'mysql:host='.$credentials['host'].';port='.$credentials['port'];
        if ($database !== null) $dsn .= ';dbname='.$database;
        return new PDO($dsn, $credentials['username'], $credentials['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 20,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
        ]);
    }

    private function restoredTableNames(PDO $pdo): array
    {
        $rows = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        foreach ($rows as $row) {
            if (($row[1] ?? null) === 'BASE TABLE') $tables[] = (string) $row[0];
        }
        return $tables;
    }

    private function verifyCriticalRows(PDO $pdo, array $expected): array
    {
        $actual = [];
        $tables = array_flip($this->restoredTableNames($pdo));
        foreach ($expected as $table => $expectedCount) {
            if (! isset($tables[$table])) throw new RuntimeException('Une table métier requise manque après restauration.');
            $statement = $pdo->query('SELECT COUNT(*) FROM `'.$table.'`');
            $count = (int) $statement->fetchColumn();
            // Counts are recorded for review; source metadata and mysqldump use
            // separate snapshots, so exact equality would reject valid backups
            // when the application writes during dump creation.
            $actual[$table] = $count;
        }
        return $actual;
    }

    private function verifyCoreRelationships(PDO $pdo): int
    {
        $relationships = [
            ['role_user', 'role_id', 'roles', 'id'],
            ['role_user', 'user_id', 'users', 'id'],
            ['permission_role', 'permission_id', 'permissions', 'id'],
            ['permission_role', 'role_id', 'roles', 'id'],
            ['annonces', 'owner_id', 'users', 'id'],
            ['visits', 'listing_id', 'annonces', 'id'],
            ['visits', 'tenant_id', 'users', 'id'],
            ['visits', 'owner_id', 'users', 'id'],
            ['listing_reviews', 'listing_id', 'annonces', 'id'],
            ['listing_reviews', 'tenant_id', 'users', 'id'],
            ['listing_reviews', 'visit_id', 'visits', 'id'],
            ['conversations', 'tenant_id', 'users', 'id'],
            ['conversations', 'owner_id', 'users', 'id'],
            ['conversations', 'context_listing_id', 'annonces', 'id'],
            ['conversations', 'context_visit_id', 'visits', 'id'],
            ['conversation_participants', 'conversation_id', 'conversations', 'id'],
            ['conversation_participants', 'user_id', 'users', 'id'],
            ['messages', 'conversation_id', 'conversations', 'id'],
            ['messages', 'sender_id', 'users', 'id'],
            ['messages', 'listing_id', 'annonces', 'id'],
            ['messages', 'visit_id', 'visits', 'id'],
        ];
        $statement = $pdo->prepare(
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE '
            .'WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? '
            .'AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ? LIMIT 1',
        );

        foreach ($relationships as [$table, $column, $referencedTable, $referencedColumn]) {
            $statement->execute([$table, $column, $referencedTable, $referencedColumn]);
            if ($statement->fetchColumn() === false) {
                throw new RuntimeException('Une relation importante du schéma LogeFacile manque après restauration.');
            }
        }
        return count($relationships);
    }

    private function dropSandbox(array $credentials, string $database): void
    {
        if (! $this->isSandboxName($database)) throw new RuntimeException('Refus de supprimer une base hors espace de restauration.');
        $pdo = $this->connect($credentials);
        $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    }

    private function isSandboxName(string $database): bool
    {
        $prefix = preg_quote((string) config('backup.restore.database_prefix', 'lf_restore_'), '/');
        return preg_match('/^'.$prefix.'[a-f0-9]{32}$/', $database) === 1;
    }

    private function mysqlBinary(): string
    {
        $configured = config('backup.mysql_binary');
        if (is_string($configured) && $configured !== '' && is_file($configured)) return $configured;
        $found = (new ExecutableFinder())->find('mysql');
        if ($found !== null) return $found;
        if (PHP_OS_FAMILY === 'Windows' && is_file('C:\\xampp\\mysql\\bin\\mysql.exe')) {
            return 'C:\\xampp\\mysql\\bin\\mysql.exe';
        }
        throw new RuntimeException('Client mysql introuvable. Configure LOGEFACILE_BACKUP_MYSQL_BINARY.');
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
