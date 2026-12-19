<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legal_documents', 'requires_acceptance')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->boolean('requires_acceptance')->default(false)->after('audience');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('legal_documents', 'requires_acceptance')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->dropColumn('requires_acceptance');
            });
        }
    }
};
