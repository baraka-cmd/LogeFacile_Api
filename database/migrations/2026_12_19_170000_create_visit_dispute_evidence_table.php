<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Evidence is stored on the private local disk; only authorized download routes expose it.
        if (Schema::hasTable('visit_dispute_evidence')) {
            return;
        }

        Schema::create('visit_dispute_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispute_id')
                ->constrained('visit_disputes')
                ->cascadeOnDelete();
            $table->foreignId('submitted_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('storage_disk', 40);
            $table->string('storage_path', 1024);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['dispute_id', 'created_at'], 'visit_dispute_evidence_history_idx');
            $table->index(['submitted_by', 'created_at'], 'visit_dispute_evidence_submitter_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_dispute_evidence');
    }
};
