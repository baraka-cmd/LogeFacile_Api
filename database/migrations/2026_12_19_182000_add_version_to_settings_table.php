<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings') && ! Schema::hasColumn('settings', 'version')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings') && Schema::hasColumn('settings', 'version')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('version');
            });
        }
    }
};
