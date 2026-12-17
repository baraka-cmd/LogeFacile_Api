<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            if (! Schema::hasColumn('annonces', 'province')) {
                $table->string('province', 120)->nullable()->after('neighborhood');
                $table->index('province', 'annonces_province_idx');
            }
            if (! Schema::hasColumn('annonces', 'city')) {
                $table->string('city', 120)->nullable()->after('province');
                $table->index('city', 'annonces_city_idx');
            }
            if (! Schema::hasColumn('annonces', 'territory')) {
                $table->string('territory', 120)->nullable()->after('city');
                $table->index('territory', 'annonces_territory_idx');
            }
            if (! Schema::hasColumn('annonces', 'commune')) {
                $table->string('commune', 120)->nullable()->after('territory');
                $table->index('commune', 'annonces_commune_idx');
            }
            if (! Schema::hasColumn('annonces', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('status');
                $table->index('published_at', 'annonces_published_at_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            if (Schema::hasColumn('annonces', 'published_at')) {
                $table->dropIndex('annonces_published_at_idx');
                $table->dropColumn('published_at');
            }
            foreach (['province', 'city', 'territory', 'commune'] as $column) {
                if (Schema::hasColumn('annonces', $column)) {
                    $table->dropIndex('annonces_'.$column.'_idx');
                    $table->dropColumn($column);
                }
            }
        });
    }
};
