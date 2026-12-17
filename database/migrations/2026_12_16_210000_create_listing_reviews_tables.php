<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('annonces')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('visit_id')->unique()->constrained('visits')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('condition_rating')->nullable();
            $table->unsignedTinyInteger('listing_accuracy_rating')->nullable();
            $table->unsignedTinyInteger('location_rating')->nullable();
            $table->unsignedTinyInteger('owner_behavior_rating')->nullable();
            $table->unsignedTinyInteger('value_rating')->nullable();
            $table->string('title', 120)->nullable();
            $table->text('content');
            $table->string('status', 20)->default('published');
            $table->timestamps();

            $table->unique(['tenant_id', 'listing_id'], 'listing_reviews_tenant_listing_unique');
            $table->index(['listing_id', 'status', 'created_at']);
        });

        Schema::create('listing_review_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_review_id')
                ->constrained('listing_reviews')
                ->cascadeOnDelete();
            $table->string('image_path');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['listing_review_id', 'position']);
        });

        Schema::create('listing_review_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_review_id')
                ->unique()
                ->constrained('listing_reviews')
                ->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->text('content');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_review_responses');
        Schema::dropIfExists('listing_review_images');
        Schema::dropIfExists('listing_reviews');
    }
};
