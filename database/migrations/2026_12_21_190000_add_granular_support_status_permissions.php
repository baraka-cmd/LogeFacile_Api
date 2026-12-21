<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['admin.support.change_status', 'Modifier le statut des tickets de support', 'change_status'],
        ['admin.support.resolve', 'Résoudre les tickets de support', 'resolve'],
        ['admin.support.close', 'Fermer les tickets de support', 'close'],
        ['admin.support.reopen', 'Rouvrir les tickets de support', 'reopen'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) return;

        foreach (self::PERMISSIONS as [$name, $label, $action]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'display_name' => $label,
                    'description' => null,
                    'group' => 'support',
                    'action' => $action,
                    'is_active' => true,
                    'is_system' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        // Keep permissions once deployed so staff role assignments are not removed.
    }
};
