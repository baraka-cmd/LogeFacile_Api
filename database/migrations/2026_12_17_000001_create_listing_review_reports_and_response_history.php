<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_review_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_review_id')->constrained('listing_reviews')->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 40);
            $table->string('details', 1500)->nullable();
            $table->string('status', 20)->default('open');
            $table->text('admin_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_review_id', 'owner_id'], 'listing_review_report_owner_unique');
            $table->index(['status', 'created_at']);
        });

        Schema::create('listing_review_response_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('listing_review_response_id')->nullable();
            $table->foreign('listing_review_response_id', 'lrr_response_revision_fk')
                ->references('id')
                ->on('listing_review_responses')
                ->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('content');
            $table->timestamp('created_at');
            $table->index(['listing_review_response_id', 'created_at'], 'lr_resp_revision_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_review_response_revisions');
        Schema::dropIfExists('listing_review_reports');
    }
};
