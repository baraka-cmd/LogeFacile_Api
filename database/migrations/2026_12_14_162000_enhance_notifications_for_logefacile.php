<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("
                ALTER TABLE notifications MODIFY type ENUM(
                    'order','promotion','price_alert','stock_alert','system','chat','review',
                    'listing_published','listing_hidden','listing_restored',
                    'favorite_listing_rented','favorite_listing_available',
                    'listing_review_published','listing_review_responded'
                ) NOT NULL
            ");
        }
        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'data')) {
                $table->json('data')->nullable()->after('body');
            }
            if (! Schema::hasColumn('notifications', 'deduplication_key')) {
                $table->string('deduplication_key', 191)->nullable()->after('data');
                $table->unique(
                    ['user_id', 'deduplication_key'],
                    'notifications_user_deduplication_unique',
                );
            }
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (Schema::hasColumn('notifications', 'deduplication_key')) {
                $table->dropUnique('notifications_user_deduplication_unique');
                $table->dropColumn('deduplication_key');
            }
            if (Schema::hasColumn('notifications', 'data')) {
                $table->dropColumn('data');
            }
        });
    }
};
