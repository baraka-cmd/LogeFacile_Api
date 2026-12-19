<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['admin.settings.general.view', 'Consulter les paramètres généraux', 'settings', 'general_read'],
        ['admin.settings.general.update', 'Modifier les paramètres généraux', 'settings', 'general_update'],
        ['admin.settings.real_estate.view', 'Consulter les paramètres immobiliers', 'settings', 'real_estate_read'],
        ['admin.settings.real_estate.update', 'Modifier les paramètres immobiliers', 'settings', 'real_estate_update'],
        ['admin.settings.communication.view', 'Consulter les paramètres de communication', 'settings', 'communication_read'],
        ['admin.settings.communication.update', 'Modifier les paramètres de communication', 'settings', 'communication_update'],
        ['admin.settings.security.view', 'Consulter les politiques de sécurité', 'settings', 'security_view'],
        ['admin.settings.security.update', 'Modifier les réglages de sécurité autorisés', 'settings', 'security_update'],
        ['admin.settings.history.view', 'Consulter l’historique des paramètres', 'settings', 'history_read'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::PERMISSIONS as [$name, $displayName, $group, $action]) {
            $values = [
                'display_name' => $displayName,
                'description' => null,
                'group' => $group,
                'action' => $action,
                'is_active' => true,
                'is_system' => true,
                'updated_at' => $now,
            ];

            $existing = DB::table('permissions')->where('name', $name)->exists();
            if ($existing) {
                DB::table('permissions')->where('name', $name)->update($values);
            } else {
                DB::table('permissions')->insert([
                    ...$values,
                    'name' => $name,
                    'created_at' => $now,
                ]);
            }
        }

        $adminRoleId = DB::table('roles')->where('name', 'admin')->value('id');
        if ($adminRoleId) {
            $permissionIds = DB::table('permissions')
                ->whereIn('name', array_column(self::PERMISSIONS, 0))
                ->pluck('id');

            foreach ($permissionIds as $permissionId) {
                $assigned = DB::table('permission_role')
                    ->where('role_id', $adminRoleId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $assigned) {
                    DB::table('permission_role')->insert([
                        'role_id' => $adminRoleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Permission definitions may have existed before this migration or may now be
        // assigned to other roles. Preserve RBAC records rather than deleting access data.
    }
};
