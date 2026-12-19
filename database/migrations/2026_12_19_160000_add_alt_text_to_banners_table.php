<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('banners', 'alt_text')) {
            Schema::table('banners', function (Blueprint $table) {
                $table->string('alt_text', 255)->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('banners', 'alt_text')) {
            Schema::table('banners', function (Blueprint $table) {
                $table->dropColumn('alt_text');
            });
        }
    }
};
