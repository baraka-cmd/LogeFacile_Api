<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('support_tickets', 'annonce_id')) {
            Schema::table('support_tickets', function (Blueprint $table) {
                $table->foreignId('annonce_id')
                    ->nullable()
                    ->after('order_id')
                    ->constrained('annonces')
                    ->nullOnDelete();
            });
        }

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('support_tickets', function (Blueprint $table) {
                $table->string('category', 50)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('support_tickets', 'annonce_id')) {
            Schema::table('support_tickets', function (Blueprint $table) {
                $table->dropConstrainedForeignId('annonce_id');
            });
        }
    }
};
