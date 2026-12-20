<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legal_documents', 'effective_at')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->timestamp('effective_at')->nullable()->index()->after('published_at');
            });
        }
        if (! Schema::hasColumn('legal_document_versions', 'effective_at')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                $table->timestamp('effective_at')->nullable()->index()->after('published_at');
            });
        }

        // Les anciennes dates de publication servaient aussi de dates d'effet.
        // On les recopie pour préserver exactement le comportement historique.
        DB::table('legal_documents')
            ->whereNull('effective_at')
            ->whereNotNull('published_at')
            ->update(['effective_at' => DB::raw('published_at')]);

        DB::table('legal_document_versions')
            ->whereNull('effective_at')
            ->whereNotNull('published_at')
            ->update(['effective_at' => DB::raw('published_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('legal_document_versions', 'effective_at')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                $table->dropIndex(['effective_at']);
                $table->dropColumn('effective_at');
            });
        }
        if (Schema::hasColumn('legal_documents', 'effective_at')) {
            Schema::table('legal_documents', function (Blueprint $table) {
                $table->dropIndex(['effective_at']);
                $table->dropColumn('effective_at');
            });
        }
    }
};
