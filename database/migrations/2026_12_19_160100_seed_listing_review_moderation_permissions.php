<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    private const MARKER = 'Created by migration 2026_12_19_160100_seed_listing_review_moderation_permissions.';

    private const PERMISSIONS = [
        'admin.listing_reviews.view' => ['display_name' => 'Consulter les avis immobiliers', 'group' => 'listing_reviews', 'action' => 'view'],
        'admin.listing_reviews.view_details' => ['display_name' => 'Consulter les détails des avis', 'group' => 'listing_reviews', 'action' => 'view_details'],
        'admin.listing_reviews.view_reports' => ['display_name' => 'Consulter les signalements d’avis', 'group' => 'listing_reviews', 'action' => 'view_reports'],
        'admin.listing_reviews.view_history' => ['display_name' => 'Consulter l’historique de modération des avis', 'group' => 'listing_reviews', 'action' => 'view_history'],
        'admin.listing_reviews.moderate' => ['display_name' => 'Modérer les avis immobiliers', 'group' => 'listing_reviews', 'action' => 'moderate'],
        'admin.listing_reviews.hide' => ['display_name' => 'Masquer les avis non conformes', 'group' => 'listing_reviews', 'action' => 'hide'],
        'admin.listing_reviews.restore' => ['display_name' => 'Rétablir les avis masqués', 'group' => 'listing_reviews', 'action' => 'restore'],
        'admin.listing_reviews.view_sensitive_data' => ['display_name' => 'Consulter les médias sensibles des avis', 'group' => 'listing_reviews', 'action' => 'view_sensitive_data'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::PERMISSIONS as $name => $definition) {
                DB::table('permissions')->insertOrIgnore([
                    'name' => $name,
                    'display_name' => $definition['display_name'],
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
                ->whereIn('name', array_keys(self::PERMISSIONS))
                ->where('description', self::MARKER)
                ->pluck('id');

            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
    }
};
