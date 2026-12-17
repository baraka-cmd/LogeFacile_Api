<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('banners', 'audience')) {
            Schema::table('banners', function (Blueprint $table) {
                $table->string('audience', 20)->default('all')->after('position');
                $table->index('audience', 'banners_audience_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('banners', 'audience')) {
            Schema::table('banners', function (Blueprint $table) {
                $table->dropIndex('banners_audience_idx');
                $table->dropColumn('audience');
            });
        }
    }
};
