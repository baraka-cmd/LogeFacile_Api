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
            $table->string('availability_status', 20)->default('available')->after('status');
            $table->index(['status', 'availability_status'], 'idx_annonces_visibility');
        });

        DB::table('annonces')
            ->where('status', 'rented')
            ->update([
                'status' => 'published',
                'availability_status' => 'rented',
            ]);
    }

    public function down(): void
    {
        DB::table('annonces')
            ->where('availability_status', 'rented')
            ->update(['status' => 'rented']);

        Schema::table('annonces', function (Blueprint $table) {
            $table->dropIndex('idx_annonces_visibility');
            $table->dropColumn('availability_status');
        });
    }
};
