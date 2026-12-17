<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('neighborhood', 150);
            $table->decimal('monthly_rent', 12, 2);
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('bedrooms')->default(0);
            $table->text('description');
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_id', 'status']);
            $table->index(['status', 'monthly_rent']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonces');
    }
};
