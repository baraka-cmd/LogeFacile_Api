<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        'admin.dashboard.view',
        'admin.listing_reviews.view',
        'admin.listing_reviews.moderate',
        'admin.notifications.view',
        'admin.content.view',
        'admin.content.manage',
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
                    'description' => null,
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
            $permissionIds = DB::table('permissions')
                ->whereIn('name', self::PERMISSIONS)
                ->pluck('id');

            DB::table('permission_role')
                ->whereIn('permission_id', $permissionIds)
                ->delete();

            DB::table('permissions')
                ->whereIn('id', $permissionIds)
                ->delete();
        });
    }
};
