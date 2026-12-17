<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->string('target_type', 30)->default('none')->change();
            $table->string('position', 30)->default('home_top')->change();
            if (! Schema::hasColumn('banners', 'target_key')) {
                $table->string('target_key', 100)->nullable()->after('target_id');
            }
            if (! Schema::hasColumn('banners', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('is_animated')
                    ->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            if (Schema::hasColumn('banners', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
            if (Schema::hasColumn('banners', 'target_key')) {
                $table->dropColumn('target_key');
            }
        });
    }
};
