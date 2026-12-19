<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['admin.support.assign', 'Affecter et réaffecter les tickets de support', 'support', 'assign'],
        ['admin.support.change_priority', 'Modifier la priorité des tickets de support', 'support', 'priority'],
        ['admin.support.view_sensitive_data', 'Consulter les coordonnées sensibles des demandeurs', 'support', 'view_sensitive'],
        ['admin.support.view_attachments', 'Consulter les pièces jointes des tickets de support', 'support', 'view_attachments'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('support_tickets')) {
            if (! Schema::hasColumn('support_tickets', 'assigned_at')) {
                Schema::table('support_tickets', function (Blueprint $table) {
                    $table->timestamp('assigned_at')->nullable()->after('assigned_to');
                });
            }

            if (! Schema::hasColumn('support_tickets', 'visit_id')) {
                Schema::table('support_tickets', function (Blueprint $table) {
                    $table->foreignId('visit_id')
                        ->nullable()
                        ->after('annonce_id')
                        ->constrained('visits')
                        ->nullOnDelete();
                });
            }

            // The legacy enum did not contain the real-estate workflow states.
            // A bounded string keeps existing values intact and supports the
            // explicit LogeFacile states in_progress and waiting_user.
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                Schema::table('support_tickets', function (Blueprint $table) {
                    $table->string('status', 30)->default('open')->change();
                });
            }
        }

        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        foreach (self::PERMISSIONS as [$name, $displayName, $group, $action]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'display_name' => $displayName,
                    'description' => null,
                    'group' => $group,
                    'action' => $action,
                    'is_active' => true,
                    'is_system' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('support_tickets', 'visit_id')) {
            Schema::table('support_tickets', function (Blueprint $table) {
                $table->dropConstrainedForeignId('visit_id');
            });
        }
        if (Schema::hasColumn('support_tickets', 'assigned_at')) {
            Schema::table('support_tickets', function (Blueprint $table) {
                $table->dropColumn('assigned_at');
            });
        }

        $names = array_column(self::PERMISSIONS, 0);
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
            if (Schema::hasTable('permission_role')) {
                DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('name', $names)->delete();
        }

        // status intentionally remains VARCHAR: reverting to the legacy enum
        // would fail or truncate data if a ticket already uses a new state.
    }
};
