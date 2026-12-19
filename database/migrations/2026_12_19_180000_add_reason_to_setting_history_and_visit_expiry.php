<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setting_history') && ! Schema::hasColumn('setting_history', 'reason')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->string('reason', 500)->nullable()->after('new_value');
            });
        }

        if (Schema::hasTable('visits') && ! Schema::hasColumn('visits', 'expires_at')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dateTime('expires_at')->nullable()->after('requested_for');
                $table->index(['status', 'expires_at'], 'visits_status_expires_at_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('visits') && Schema::hasColumn('visits', 'expires_at')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dropIndex('visits_status_expires_at_idx');
                $table->dropColumn('expires_at');
            });
        }

        if (Schema::hasTable('setting_history') && Schema::hasColumn('setting_history', 'reason')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->dropColumn('reason');
            });
        }
    }
};
