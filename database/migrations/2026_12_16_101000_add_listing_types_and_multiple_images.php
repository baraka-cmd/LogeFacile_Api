<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table) {
            $table->string('property_type', 30)
                ->default('apartment')
                ->after('title');
            $table->index('property_type', 'idx_annonces_property_type');
        });

        Schema::table('annonce_images', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0)->after('annonce_id');
            $table->unique(
                ['annonce_id', 'position'],
                'annonce_images_listing_position_unique',
            );
            $table->dropUnique('annonce_images_annonce_id_unique');
        });
    }

    public function down(): void
    {
        $hasMultipleImages = DB::table('annonce_images')
            ->select('annonce_id')
            ->groupBy('annonce_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($hasMultipleImages) {
            throw new RuntimeException(
                'Cannot restore one-image-per-listing constraint while listings have multiple photos.',
            );
        }

        Schema::table('annonce_images', function (Blueprint $table) {
            $table->dropUnique('annonce_images_listing_position_unique');
            $table->dropColumn('position');
            $table->unique('annonce_id');
        });

        Schema::table('annonces', function (Blueprint $table) {
            $table->dropIndex('idx_annonces_property_type');
            $table->dropColumn('property_type');
        });
    }
};
