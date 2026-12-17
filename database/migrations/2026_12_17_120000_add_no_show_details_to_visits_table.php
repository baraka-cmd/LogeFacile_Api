<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('no_show_by', 20)->nullable()->after('status');
            $table->text('no_show_reason')->nullable()->after('no_show_by');
            $table->foreignId('no_show_reported_by')
                ->nullable()
                ->after('no_show_reason')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['no_show_reported_by']);
            $table->dropColumn([
                'no_show_by',
                'no_show_reason',
                'no_show_reported_by',
            ]);
        });
    }
};
