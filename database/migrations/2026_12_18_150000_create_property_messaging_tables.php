<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('tenant_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('last_message_id')->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->foreignId('context_listing_id')->nullable()
                    ->constrained('annonces')->nullOnDelete();
                $table->foreignId('context_visit_id')->nullable()
                    ->constrained('visits')->nullOnDelete();
                $table->timestamps();

                $table->unique(['tenant_id', 'owner_id']);
                $table->index(['tenant_id', 'last_message_at']);
                $table->index(['owner_id', 'last_message_at']);
            });
        }

        if (! Schema::hasTable('conversation_participants')) {
            Schema::create('conversation_participants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('joined_at')->useCurrent();
                $table->timestamp('last_read_at')->nullable();
                $table->boolean('is_archived')->default(false);
                $table->boolean('is_muted')->default(false);
                $table->timestamps();

                $table->unique(['conversation_id', 'user_id']);
            });
        }

        if (! Schema::hasIndex('conversation_participants', 'cp_user_archived_conv_idx')) {
            Schema::table('conversation_participants', function (Blueprint $table) {
                $table->index(
                    ['user_id', 'is_archived', 'conversation_id'],
                    'cp_user_archived_conv_idx',
                );
            });
        }

        if (! Schema::hasTable('messages')) {
            Schema::create('messages', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->foreignId('listing_id')->nullable()
                    ->constrained('annonces')->nullOnDelete();
                $table->foreignId('visit_id')->nullable()
                    ->constrained('visits')->nullOnDelete();
                $table->string('message_type', 20)->default('text');
                $table->uuid('idempotency_key')->nullable();
                $table->timestamps();

                $table->unique(
                    ['conversation_id', 'sender_id', 'idempotency_key'],
                    'messages_idempotency_unique',
                );
                $table->index(['conversation_id', 'id']);
                $table->index(['conversation_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
