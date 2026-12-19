<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->after('tenant_id')
                ->constrained('users')->restrictOnDelete();
            $table->index(['owner_id', 'status', 'created_at'], 'listing_reviews_owner_status_created_idx');
        });

        DB::table('listing_reviews')
            ->select(['id', 'listing_id'])
            ->whereNull('owner_id')
            ->orderBy('id')
            ->chunkById(200, function ($reviews): void {
                $owners = DB::table('annonces')
                    ->whereIn('id', $reviews->pluck('listing_id')->unique())
                    ->pluck('owner_id', 'id');

                foreach ($reviews as $review) {
                    $ownerId = $owners->get($review->listing_id);
                    if ($ownerId !== null) {
                        DB::table('listing_reviews')
                            ->where('id', $review->id)
                            ->whereNull('owner_id')
                            ->update(['owner_id' => $ownerId]);
                    }
                }
            });

        Schema::create('listing_review_moderation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_review_id');
            $table->unsignedBigInteger('listing_review_report_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();

            $table->foreign('listing_review_id', 'lr_events_review_fk')
                ->references('id')->on('listing_reviews')->restrictOnDelete();
            $table->foreign('listing_review_report_id', 'lr_events_report_fk')
                ->references('id')->on('listing_review_reports')->restrictOnDelete();
            $table->foreign('actor_id', 'lr_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->string('old_status', 20)->nullable();
            $table->string('new_status', 20)->nullable();
            $table->string('reason_code', 60)->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['listing_review_id', 'created_at'], 'listing_review_events_timeline_idx');
            $table->index(['listing_review_report_id', 'created_at'], 'listing_review_events_report_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_review_moderation_events');

        Schema::table('listing_reviews', function (Blueprint $table): void {
            $table->dropIndex('listing_reviews_owner_status_created_idx');
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};
