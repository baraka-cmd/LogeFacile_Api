<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class DatabaseBackupService
{
    public function metadata(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Les sauvegardes SQL sont configurées uniquement pour MySQL/MariaDB.');
        }

        $version = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        return [
            'engine' => str_contains(strtolower($version), 'mariadb') ? 'mariadb' : $driver,
            'version' => $version,
            'tables' => $this->tables(),
            'row_counts' => $this->criticalRowCounts(),
        ];
    }

    public function dumpTo(string $destination): array
    {
        $metadata = $this->metadata();
        $config = DB::connection()->getConfig();
        $binary = $this->dumpBinary();
        $database = (string) ($config['database'] ?? '');
        if ($database === '') throw new RuntimeException('La base de données n’est pas configurée.');

        $command = [$binary, '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--hex-blob', '--default-character-set=utf8mb4'];
        if (! empty($config['host'])) $command[] = '--host='.$config['host'];
        if (! empty($config['port'])) $command[] = '--port='.$config['port'];
        if (! empty($config['unix_socket'])) $command[] = '--socket='.$config['unix_socket'];
        if (! empty($config['username'])) $command[] = '--user='.$config['username'];
        $command[] = '--result-file='.$destination;
        $command[] = $database;

        $process = new Process($command, base_path(), ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
        $process->setTimeout((int) config('backup.job_timeout', 3600));
        try {
            $process->run();
        } catch (\Throwable $exception) {
            report($exception);
            throw new RuntimeException('Le client MySQL/MariaDB n’a pas pu démarrer. Vérifie la configuration du client de sauvegarde.');
        }
        if (! $process->isSuccessful() || ! is_file($destination) || filesize($destination) < 32) {
            logger()->error('LogeFacile database backup dump failed.', [
                'exit_code' => $process->getExitCode(),
                'client' => basename($binary),
            ]);
            @unlink($destination);
            throw new RuntimeException('Le dump de la base a échoué. Vérifie les droits de lecture et le client configuré.');
        }

        return $metadata;
    }

    private function tables(): array
    {
        $connection = DB::connection();
        $rows = $connection->select('SHOW FULL TABLES');
        $tables = [];
        foreach ($rows as $row) {
            $values = array_values((array) $row);
            if (($values[1] ?? null) === 'BASE TABLE') $tables[] = (string) $values[0];
        }
        sort($tables);
        return $tables;
    }

    private function criticalRowCounts(): array
    {
        $tableNames = array_flip($this->tables());
        $counts = [];
        foreach (['users', 'roles', 'permissions', 'annonces', 'visits', 'listing_reviews', 'conversations', 'messages'] as $table) {
            if (! isset($tableNames[$table])) continue;
            $counts[$table] = (int) DB::selectOne('SELECT COUNT(*) AS aggregate FROM `'.$table.'`')->aggregate;
        }
        return $counts;
    }

    private function dumpBinary(): string
    {
        $configured = config('backup.dump_binary');
        if (is_string($configured) && $configured !== '' && is_file($configured)) return $configured;

        $finder = new ExecutableFinder();
        foreach (['mariadb-dump', 'mysqldump'] as $name) {
            $found = $finder->find($name);
            if ($found !== null) return $found;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            foreach (['C:\\xampp\\mysql\\bin\\mariadb-dump.exe', 'C:\\xampp\\mysql\\bin\\mysqldump.exe'] as $candidate) {
                if (is_file($candidate)) return $candidate;
            }
        }

        throw new RuntimeException('Client mysqldump/mariadb-dump introuvable. Configure LOGEFACILE_BACKUP_DUMP_BINARY.');
    }
}
