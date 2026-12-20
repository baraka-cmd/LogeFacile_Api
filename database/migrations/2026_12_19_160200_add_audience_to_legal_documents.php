<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legal_documents', 'audience')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->string('audience', 20)->default('all')->index()->after('type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('legal_documents', 'audience')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->dropIndex(['audience']);
                $table->dropColumn('audience');
            });
        }
    }
};
