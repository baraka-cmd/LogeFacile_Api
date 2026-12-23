<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('provider_user_id', 128);
            $table->string('email')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id'], 'social_accounts_provider_subject_unique');
            $table->unique(['user_id', 'provider'], 'social_accounts_user_provider_unique');
        });

        Schema::table('refresh_tokens', function (Blueprint $table): void {
            if (! Schema::hasColumn('refresh_tokens', 'family_id')) {
                $table->uuid('family_id')->nullable()->index();
            }
            if (! Schema::hasColumn('refresh_tokens', 'replaced_by_id')) {
                $table->foreignId('replaced_by_id')->nullable()
                    ->constrained('refresh_tokens')->nullOnDelete();
            }
            if (! Schema::hasColumn('refresh_tokens', 'access_token_id')) {
                $table->foreignId('access_token_id')->nullable()
                    ->constrained('personal_access_tokens')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table): void {
            if (Schema::hasColumn('refresh_tokens', 'access_token_id')) {
                $table->dropConstrainedForeignId('access_token_id');
            }
            if (Schema::hasColumn('refresh_tokens', 'replaced_by_id')) {
                $table->dropConstrainedForeignId('replaced_by_id');
            }
            if (Schema::hasColumn('refresh_tokens', 'family_id')) {
                $table->dropIndex(['family_id']);
                $table->dropColumn('family_id');
            }
        });

        Schema::dropIfExists('social_accounts');
    }
};
