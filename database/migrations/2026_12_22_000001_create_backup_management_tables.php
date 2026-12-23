<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->string('name', 120);
            $table->string('type', 20)->index();
            $table->string('scope', 20)->index();
            $table->string('retention_group', 20)->default('manual');
            $table->string('status', 20)->default('pending')->index();
            $table->string('disk', 64);
            $table->string('file_path', 512)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->string('encryption_status', 24)->default('pending');
            $table->string('database_engine', 32)->nullable();
            $table->string('database_version', 80)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->string('verification_status', 24)->default('not_checked');
            $table->text('verification_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error_message')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['type', 'retention_group', 'expires_at'], 'backups_retention_idx');
        });

        Schema::create('backup_restorations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('operation_id')->unique();
            $table->foreignId('backup_id')->nullable()->constrained('backups')->nullOnDelete();
            $table->uuid('backup_uuid')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_environment', 24)->default('isolated');
            $table->string('status', 24)->default('pending')->index();
            $table->string('sandbox_database', 64)->nullable();
            $table->string('reason', 500);
            $table->json('result')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['backup_id', 'created_at']);
        });

        Schema::create('backup_schedule_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled')->default(true);
            $table->time('daily_at')->default('02:00:00');
            $table->unsignedSmallInteger('daily_retention_days')->default(14);
            $table->unsignedSmallInteger('weekly_retention_weeks')->default(8);
            $table->unsignedSmallInteger('monthly_retention_months')->default(6);
            $table->unsignedSmallInteger('manual_retention_days')->default(30);
            $table->date('last_dispatched_on')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('backup_schedule_settings')->insert([
            'id' => 1,
            'enabled' => true,
            'daily_at' => '02:00:00',
            'daily_retention_days' => 14,
            'weekly_retention_weeks' => 8,
            'monthly_retention_months' => 6,
            'manual_retention_days' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $backupPermissions = [
            ['admin.backups.view', 'Consulter les sauvegardes', 'read'],
            ['admin.backups.create', 'Créer une sauvegarde', 'create'],
            ['admin.backups.download', 'Télécharger une sauvegarde', 'download'],
            ['admin.backups.verify', 'Vérifier une sauvegarde', 'verify'],
            ['admin.backups.delete', 'Supprimer une sauvegarde', 'delete'],
            ['admin.backups.restore', 'Tester une restauration isolée', 'restore'],
            ['admin.backups.manage_schedule', 'Gérer la planification des sauvegardes', 'manage_schedule'],
        ];
        foreach ($backupPermissions as [$name, $displayName, $action]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'display_name' => $displayName,
                    'group' => 'backups',
                    'action' => $action,
                    'is_active' => true,
                    'is_system' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('permission_role')->whereIn('permission_id', function ($query): void {
            $query->select('id')->from('permissions')->where('name', 'like', 'admin.backups.%');
        })->delete();
        DB::table('permissions')->where('name', 'like', 'admin.backups.%')->delete();
        Schema::dropIfExists('backup_schedule_settings');
        Schema::dropIfExists('backup_restorations');
        Schema::dropIfExists('backups');
    }
};
