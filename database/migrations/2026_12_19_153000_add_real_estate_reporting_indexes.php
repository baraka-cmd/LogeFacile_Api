<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index('created_at', 'idx_users_created_reports');
        });

        Schema::table('annonces', function (Blueprint $table): void {
            $table->index('created_at', 'idx_annonces_created_reports');
            $table->index('published_at', 'idx_annonces_published_reports');
        });

        Schema::table('visits', function (Blueprint $table): void {
            $table->index(['created_at', 'status'], 'idx_visits_created_status_reports');
            $table->index(['listing_id', 'created_at'], 'idx_visits_listing_created_reports');
        });

        Schema::table('visit_status_histories', function (Blueprint $table): void {
            $table->index(['created_at', 'new_status'], 'idx_visit_history_created_status_reports');
        });

        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->index(['status', 'created_at'], 'idx_listing_reviews_status_created_reports');
        });

        Schema::table('listing_review_reports', function (Blueprint $table): void {
            $table->index(['created_at', 'listing_review_id'], 'idx_review_reports_created_listing');
        });

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->index(['created_at', 'status'], 'idx_support_tickets_created_status_reports');
            $table->index('resolved_at', 'idx_support_tickets_resolved_reports');
        });

        Schema::table('ticket_messages', function (Blueprint $table): void {
            $table->index(
                ['sender_type', 'deleted_at', 'ticket_id', 'created_at'],
                'idx_ticket_messages_first_reply_reports',
            );
        });
    }

    public function down(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table): void {
            $table->dropIndex('idx_ticket_messages_first_reply_reports');
        });

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropIndex('idx_support_tickets_created_status_reports');
            $table->dropIndex('idx_support_tickets_resolved_reports');
        });

        Schema::table('listing_review_reports', function (Blueprint $table): void {
            $table->dropIndex('idx_review_reports_created_listing');
        });

        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->dropIndex('idx_listing_reviews_status_created_reports');
        });

        Schema::table('visit_status_histories', function (Blueprint $table): void {
            $table->dropIndex('idx_visit_history_created_status_reports');
        });

        Schema::table('visits', function (Blueprint $table): void {
            $table->dropIndex('idx_visits_created_status_reports');
            $table->dropIndex('idx_visits_listing_created_reports');
        });

        Schema::table('annonces', function (Blueprint $table): void {
            $table->dropIndex('idx_annonces_created_reports');
            $table->dropIndex('idx_annonces_published_reports');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('idx_users_created_reports');
        });
    }
};
