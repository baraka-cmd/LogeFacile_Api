<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->index(
                ['listing_id', 'tenant_id', 'requested_for', 'status'],
                'visits_listing_tenant_requested_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex('visits_listing_tenant_status_index');
        });
    }
};
