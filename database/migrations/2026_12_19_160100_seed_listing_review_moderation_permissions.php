<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MARKER = 'Created by migration 2026_12_19_160100_seed_listing_review_moderation_permissions.';

    private const PERMISSIONS = [
        'admin.listing_reviews.view_details',
        'admin.listing_reviews.view_reports',
        'admin.listing_reviews.view_history',
        'admin.listing_reviews.hide',
        'admin.listing_reviews.restore',
        'admin.listing_reviews.view_sensitive_data',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $catalog = (array) config('admin_permissions.permissions', []);

            foreach (self::PERMISSIONS as $name) {
                $definition = $catalog[$name] ?? null;
                if (! is_array($definition)) {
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
