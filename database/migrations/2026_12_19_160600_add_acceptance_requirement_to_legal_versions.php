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

        if (Schema::hasColumn('legal_documents', 'requires_acceptance')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                // Existing snapshots inherit the requirement of the current logical document.
                $table->boolean('requires_acceptance')->default(false)->change();
            });
            \Illuminate\Support\Facades\DB::table('legal_document_versions')
                ->join('legal_documents', 'legal_documents.id', '=', 'legal_document_versions.legal_document_id')
                ->update([
                    'legal_document_versions.requires_acceptance' => \Illuminate\Support\Facades\DB::raw('legal_documents.requires_acceptance'),
                ]);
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
