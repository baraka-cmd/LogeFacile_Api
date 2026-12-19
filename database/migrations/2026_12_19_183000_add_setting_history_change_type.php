<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setting_history') && ! Schema::hasColumn('setting_history', 'change_type')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->string('change_type', 24)->default('value')->after('reason');
                $table->index(['setting_key', 'change_type', 'effective_at'], 'setting_history_effective_value_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('setting_history') && Schema::hasColumn('setting_history', 'change_type')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->dropIndex('setting_history_effective_value_idx');
                $table->dropColumn('change_type');
            });
        }
    }
};
