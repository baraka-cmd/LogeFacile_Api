<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            $table->index(
                ['status', 'availability_status', 'moderation_status', 'created_at'],
                'idx_annonces_public_catalog',
            );
            $table->index(
                ['status', 'availability_status', 'moderation_status', 'monthly_rent'],
                'idx_annonces_public_rent',
            );
            $table->index(
                ['status', 'availability_status', 'moderation_status', 'bedrooms'],
                'idx_annonces_public_bedrooms',
            );
        });
    }

    public function down(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            $table->dropIndex('idx_annonces_public_catalog');
            $table->dropIndex('idx_annonces_public_rent');
            $table->dropIndex('idx_annonces_public_bedrooms');
        });
    }
};
