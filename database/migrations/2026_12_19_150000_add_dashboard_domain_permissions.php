<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    private const MARKER = 'Created by migration 2026_12_19_150000_add_dashboard_domain_permissions.';

    private const PERMISSIONS = [
        'admin.visits.view',
        'admin.support.view',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $catalog = (array) config('admin_permissions.permissions', []);

            foreach (self::PERMISSIONS as $name) {
                $definition = $catalog[$name] ?? null;
                if (!is_array($definition)) {
                    throw new RuntimeException("Permission absente du catalogue : {$name}");
                }

                DB::table('permissions')->insertOrIgnore([
                    'name' => $name,
                    'display_name' => $definition['label'],
                    'description' => self::MARKER,
                    'group' => $definition['group'],
                    'action' => $definition['action'],
                    'is_active' => true,
                    'is_system' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $ids = DB::table('permissions')
                ->whereIn('name', self::PERMISSIONS)
                ->where('description', self::MARKER)
                ->pluck('id');

            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
    }
};
