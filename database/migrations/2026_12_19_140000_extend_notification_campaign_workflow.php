<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_campaigns', function (Blueprint $table) {
            $table->boolean('requires_approval')->default(false)->after('status');
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('scheduled_at');
            $table->timestamp('review_submitted_at')->nullable()->after('approved_at');
            $table->timestamp('audience_snapshot_at')->nullable()->after('review_submitted_at');
            $table->unsignedInteger('skipped_count')->default(0)->after('failed_count');
            $table->unsignedInteger('processed_count')->default(0)->after('skipped_count');
            $table->text('review_note')->nullable()->after('last_error');
        });

        Schema::table('notification_campaign_deliveries', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable()->after('sent_at');
            $table->timestamp('delivered_at')->nullable()->after('processed_at');
            $table->string('provider_message_id', 191)->nullable()->after('delivered_at');
        });
    }

    public function down(): void
    {
        Schema::table('notification_campaign_deliveries', function (Blueprint $table) {
            $table->dropColumn(['processed_at', 'delivered_at', 'provider_message_id']);
        });

        Schema::table('notification_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'requires_approval', 'approved_at', 'review_submitted_at',
                'audience_snapshot_at', 'skipped_count', 'processed_count', 'review_note',
            ]);
        });
    }
};
