<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_documents', function (Blueprint $table) {
            $table->string('type', 50)->default('other')->change();
        });

        if (Schema::hasTable('legal_document_versions')) {
            Schema::table('legal_document_versions', function (Blueprint $table) {
                $table->string('type', 50)->default('other')->change();
            });
        }
    }

    public function down(): void
    {
        // Keep the widened column so existing LogeFacile policy types remain readable.
    }
};
