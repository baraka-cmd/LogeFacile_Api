<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_verification_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('representation_type', 20)->default('owner');
            $table->string('status', 30)->default('draft')->index();
            $table->string('identity_status', 30)->default('pending');
            $table->string('authority_status', 30)->default('pending');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('review_started_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'status']);
            $table->index(['assigned_to', 'status']);
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('owner_verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_case_id')->constrained('owner_verification_cases')->restrictOnDelete();
            $table->foreignId('supersedes_document_id')->nullable()->constrained('owner_verification_documents')->nullOnDelete();
            $table->string('document_type', 60);
            $table->string('category', 30);
            $table->string('storage_disk', 40);
            $table->string('storage_key', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->char('checksum', 64);
            $table->string('scan_status', 20)->default('pending')->index();
            $table->string('review_status', 30)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('uploaded_at')->useCurrent();
            $table->timestamps();
            $table->index(['verification_case_id', 'document_type'], 'ov_docs_case_type_idx');
        });

        Schema::create('owner_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_case_id')->constrained('owner_verification_cases')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('owner_verification_documents')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->text('reason');
            $table->text('expected_action')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('due_at')->nullable();
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['verification_case_id', 'status']);
        });

        Schema::create('owner_verification_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('verification_case_id')->constrained('owner_verification_cases')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 60);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['verification_case_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_verification_events');
        Schema::dropIfExists('owner_verification_requests');
        Schema::dropIfExists('owner_verification_documents');
        Schema::dropIfExists('owner_verification_cases');
    }
};
