<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE notifications MODIFY type ENUM(
                'order','promotion','price_alert','stock_alert','system','chat','review',
                'listing_published','listing_hidden','listing_restored',
                'favorite_listing_rented','favorite_listing_available',
                'listing_review_published','listing_review_responded'
            ) NOT NULL
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE notifications
            SET type = 'review'
            WHERE type IN ('listing_review_published', 'listing_review_responded')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE notifications MODIFY type ENUM(
                'order','promotion','price_alert','stock_alert','system','chat','review',
                'listing_published','listing_hidden','listing_restored',
                'favorite_listing_rented','favorite_listing_available'
            ) NOT NULL
        SQL);
    }
};
