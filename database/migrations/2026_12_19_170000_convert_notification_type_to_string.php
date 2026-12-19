<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Notification types evolve with business modules. A VARCHAR avoids
        // requiring a database enum alteration for every new notification.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE notifications MODIFY type VARCHAR(80) NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::table('notifications')
            ->where('type', 'like', 'listing_moderation_%')
            ->update(['type' => 'system']);

        DB::statement(<<<'SQL'
            ALTER TABLE notifications MODIFY type ENUM(
                'order','promotion','price_alert','stock_alert','system','chat','review',
                'listing_published','listing_hidden','listing_restored',
                'favorite_listing_rented','favorite_listing_available',
                'listing_review_published','listing_review_responded'
            ) NOT NULL
        SQL);
    }
};
