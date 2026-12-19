<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('annonces')->restrictOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason_code', 50);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('resolution_code', 50)->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'status'], 'listing_reports_listing_status_idx');
            $table->index(['reporter_id', 'listing_id', 'status'], 'listing_reports_reporter_listing_status_idx');
            $table->index(['assigned_to', 'status'], 'listing_reports_assignee_status_idx');
        });

        Schema::create('listing_moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('annonces')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason_code', 50);
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['listing_id', 'created_at'], 'listing_moderation_listing_created_idx');
            $table->index(['actor_id', 'created_at'], 'listing_moderation_actor_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_moderation_events');
        Schema::dropIfExists('listing_reports');
    }
};
