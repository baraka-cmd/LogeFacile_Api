<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_documents', function (Blueprint $table) {
            $table->string('type', 40)->default('other')->change();
        });
    }

    public function down(): void
    {
        // Keep the widened string column: newer LogeFacile document types may
        // already be persisted and narrowing back to the legacy enum would
        // destroy or reject valid legal content.
    }
};
