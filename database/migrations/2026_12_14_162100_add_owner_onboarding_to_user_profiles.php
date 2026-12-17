<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('user_profiles', 'owner_onboarding_dismissed_at')) {
                $table->timestamp('owner_onboarding_dismissed_at')
                    ->nullable()
                    ->after('push_notifications');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('user_profiles', 'owner_onboarding_dismissed_at')) {
                $table->dropColumn('owner_onboarding_dismissed_at');
            }
        });
    }
};
