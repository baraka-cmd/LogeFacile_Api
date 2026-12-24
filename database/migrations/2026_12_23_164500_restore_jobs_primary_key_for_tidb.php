<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Restore the key expected by Laravel's database queue on imported databases.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasTable('jobs')) {
            throw new RuntimeException('The jobs table is missing; its primary key cannot be repaired.');
        }

        if (! Schema::hasColumn('jobs', 'id')) {
            throw new RuntimeException('The jobs table has no id column; its primary key cannot be repaired.');
        }

        // SHOW INDEX exposes the same metadata on MySQL and TiDB. Query Builder's
        // pluck('column_name') against information_schema.statistics is not
        // portable: some drivers return COLUMN_NAME with different casing.
        $indexes = DB::select("SHOW INDEX FROM `jobs` WHERE `Key_name` = 'PRIMARY'");
        $primaryKeyColumns = array_values(array_filter(array_map(
            static fn (object $index): string => (string) ($index->Column_name ?? $index->column_name ?? ''),
            $indexes,
        )));

        if ($primaryKeyColumns === ['id']) {
            return;
        }

        if ($primaryKeyColumns !== []) {
            throw new RuntimeException(
                'The jobs table already has a primary key on unexpected columns: '.implode(', ', $primaryKeyColumns)
            );
        }

        if (DB::table('jobs')->whereNull('id')->exists()) {
            throw new RuntimeException('The jobs table contains a null id; no primary key was added.');
        }

        $duplicateId = DB::selectOne(
            'SELECT `id` FROM `jobs` GROUP BY `id` HAVING COUNT(*) > 1 LIMIT 1'
        );

        if ($duplicateId !== null) {
            throw new RuntimeException('The jobs table contains duplicate ids; no primary key was added.');
        }

        $version = (string) (DB::selectOne('SELECT VERSION() AS version')->version ?? '');
        $nonclustered = str_contains(strtolower($version), 'tidb') ? ' NONCLUSTERED' : '';

        DB::statement('ALTER TABLE `jobs` ADD PRIMARY KEY (`id`)'.$nonclustered);
    }

    /**
     * Keep the repair in place on rollback: removing the key would restore the
     * TiDB queue failure this migration fixes, and the key carries no app data.
     */
    public function down(): void
    {
        // Intentionally irreversible schema repair.
    }
};
