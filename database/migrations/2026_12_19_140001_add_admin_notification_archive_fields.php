<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('priority', 20)->default('normal')->after('type');
            $table->boolean('is_archived')->default(false)->after('is_read');
            $table->timestamp('archived_at')->nullable()->after('read_at');
            $table->index(['user_id', 'is_archived', 'created_at'], 'notifications_user_archive_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_user_archive_created_idx');
            $table->dropColumn(['priority', 'is_archived', 'archived_at']);
        });
    }
};
