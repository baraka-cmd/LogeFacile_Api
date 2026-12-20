<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('faq_categories') && Schema::hasTable('faqs')) {
            $legacyCategoryIds = DB::table('faq_categories')
                ->whereIn('slug', [
                    'commandes',
                    'paiements',
                    'livraison',
                    'retours-remboursements',
                ])
                ->pluck('id');

            if ($legacyCategoryIds->isNotEmpty()) {
                DB::table('faqs')
                    ->whereIn('faq_category_id', $legacyCategoryIds)
                    ->update(['is_active' => false]);

                DB::table('faq_categories')
                    ->whereIn('id', $legacyCategoryIds)
                    ->update(['is_active' => false]);
            }
        }

        if (Schema::hasTable('banners')) {
            DB::table('banners')
                ->whereIn('title', [
                    "Soldes d'été",
                    'Nouveaux Smartphones',
                    'Mode Tendance',
                    'Livraison Gratuite',
                ])
                ->update(['is_active' => false]);
        }

        if (Schema::hasTable('legal_documents')) {
            DB::table('legal_documents')
                ->whereIn('type', ['refund_policy', 'shipping_policy', 'about'])
                ->update(['is_active' => false]);
        }
    }

    public function down(): void
    {
        // Les anciens contenus commerciaux restent désactivés après migration.
        // Une réactivation automatique pourrait republier des contenus inadaptés.
    }
};
