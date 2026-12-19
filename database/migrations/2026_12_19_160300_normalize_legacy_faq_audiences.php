<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('faqs') || ! Schema::hasColumn('faqs', 'audience')) {
            return;
        }

        // Migration ciblée uniquement sur les audiences FAQ historiques.
        // Les rôles de sécurité et les autres tables ne sont pas touchés.
        DB::table('faqs')
            ->where('audience', 'client')
            ->update(['audience' => 'tenant']);

        DB::table('faqs')
            ->where('audience', 'seller')
            ->update(['audience' => 'owner']);
    }

    public function down(): void
    {
        // Pas de conversion inverse : elle confondrait les nouvelles audiences
        // tenant/owner avec d'anciennes données et pourrait réintroduire les
        // valeurs commerciales après de nouvelles écritures.
    }
};
