<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legal_document_versions', 'requires_acceptance')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                $table->boolean('requires_acceptance')->default(false)->after('type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('legal_document_versions', 'requires_acceptance')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                $table->dropColumn('requires_acceptance');
            });
        }
    }
};
