<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_reviews', function (Blueprint $table) {
            // Snapshot of the owner at publication time. This must not be
            // recalculated from the listing after a future ownership transfer.
            $table->foreignId('owner_id')
                ->nullable()
                ->after('tenant_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->index(['owner_id', 'created_at'], 'listing_reviews_owner_created_idx');
        });

        // Backfill existing reviews in bounded batches. This avoids relying on
        // database-specific UPDATE ... JOIN syntax in production and tests.
        DB::table('listing_reviews')
            ->select(['id', 'listing_id'])
            ->whereNull('owner_id')
            ->orderBy('id')
            ->chunkById(500, function ($reviews): void {
                $ownerIds = DB::table('annonces')
                    ->whereIn('id', $reviews->pluck('listing_id')->unique()->all())
                    ->pluck('owner_id', 'id');

                foreach ($reviews as $review) {
                    $ownerId = $ownerIds[$review->listing_id] ?? null;
                    if ($ownerId !== null) {
                        DB::table('listing_reviews')
                            ->where('id', $review->id)
                            ->update(['owner_id' => $ownerId]);
                    }
                }
            });

        Schema::create('listing_review_moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_review_id')
                ->constrained('listing_reviews')
                ->restrictOnDelete();
            $table->foreignId('listing_review_report_id')
                ->nullable()
                ->constrained('listing_review_reports')
                ->nullOnDelete();
            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('action', 60);
            $table->string('old_status', 20)->nullable();
            $table->string('new_status', 20)->nullable();
            $table->string('reason_code', 60)->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['listing_review_id', 'created_at', 'id'],
                'listing_review_moderation_history_idx',
            );
            $table->index(
                ['listing_review_report_id', 'created_at'],
                'listing_review_moderation_report_idx',
            );
            $table->index(['actor_id', 'created_at'], 'listing_review_moderation_actor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_review_moderation_events');

        Schema::table('listing_reviews', function (Blueprint $table) {
            $table->dropIndex('listing_reviews_owner_created_idx');
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};
