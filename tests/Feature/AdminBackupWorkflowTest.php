<?php

namespace Tests\Feature;

use App\Jobs\Backup\CreateBackupJob;
use App\Jobs\Backup\RestoreBackupJob;
use App\Models\Backup;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use App\Services\Backup\BackupManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBackupWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_dashboard_requires_its_dedicated_permission(): void
    {
        Sanctum::actingAs($this->staff([]));
        $this->getJson('/api/v1/admin/backups/stats')->assertForbidden();

        Sanctum::actingAs($this->staff(['admin.backups.view']));
        $this->getJson('/api/v1/admin/backups/stats')
            ->assertOk()
            ->assertJsonPath('data.schedule.enabled', true)
            ->assertJsonPath('data.protection.production_restore_available', false);
    }

    public function test_manual_backup_is_queued_and_idempotent(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->staff(['admin.backups.create']));
        $key = (string) \Illuminate\Support\Str::uuid();
        $payload = ['name' => 'Sauvegarde de test', 'scope' => 'full', 'idempotency_key' => $key];

        $first = $this->postJson('/api/v1/admin/backups', $payload)
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending');
        $firstUuid = $first->json('data.uuid');

        $this->postJson('/api/v1/admin/backups', $payload)
            ->assertAccepted()
            ->assertJsonPath('data.uuid', $firstUuid);

        $this->assertDatabaseCount('backups', 1);
        Queue::assertPushedTimes(CreateBackupJob::class, 1);
    }

    public function test_restore_test_is_permission_gated_and_never_accepts_a_production_target(): void
    {
        Queue::fake();
        $backup = Backup::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Archive prête',
            'type' => 'manual',
            'scope' => 'database',
            'retention_group' => 'manual',
            'status' => 'completed',
            'disk' => 'local',
            'encryption_status' => 'aes-256-gcm:test-v1',
            'verification_status' => 'valid',
            'created_by' => null,
        ]);

        Sanctum::actingAs($this->staff([]));
        $this->postJson('/api/v1/admin/backups/'.$backup->uuid.'/restore', [
            'target' => 'isolated',
            'confirmation' => 'RESTORE_ISOLATED',
            'reason' => 'Vérification périodique de la restauration',
        ])->assertForbidden();

        Sanctum::actingAs($this->staff(['admin.backups.restore']));
        $response = $this->postJson('/api/v1/admin/backups/'.$backup->uuid.'/restore', [
            'target' => 'isolated',
            'confirmation' => 'RESTORE_ISOLATED',
            'reason' => 'Vérification périodique de la restauration',
        ])->assertAccepted()->assertJsonPath('data.target_environment', 'isolated');

        $this->assertDatabaseHas('backup_restorations', [
            'operation_id' => $response->json('data.operation_id'),
            'status' => 'pending',
            'target_environment' => 'isolated',
        ]);
        Queue::assertPushedTimes(RestoreBackupJob::class, 1);

        Sanctum::actingAs($this->staff(['admin.backups.restore']));
        $this->postJson('/api/v1/admin/backups/'.$backup->uuid.'/restore', [
            'target' => 'production',
            'confirmation' => 'RESTORE_ISOLATED',
            'reason' => 'Vérification périodique de la restauration',
        ])->assertUnprocessable();
    }

    public function test_file_backup_is_encrypted_stored_privately_and_verified_before_completion(): void
    {
        config([
            'backup.disk' => 'backup-test',
            'backup.file_disks' => ['public'],
            'backup.key_id' => 'test-v1',
            'backup.key' => base64_encode(random_bytes(32)),
            'backup.key_ring' => [],
            'backup.chunk_bytes' => 65536,
            'filesystems.disks.backup-test' => [
                'driver' => 'local',
                'root' => storage_path('framework/testing/disks/backup-test'),
                'visibility' => 'private',
                'throw' => true,
            ],
        ]);
        Storage::fake('backup-test');
        Storage::fake('public');
        Storage::disk('public')->put('annonces/house-photo.jpg', 'private test image bytes');
        $actor = $this->staff([]);
        $backup = Backup::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Archive médias de test',
            'type' => 'manual',
            'scope' => 'files',
            'retention_group' => 'manual',
            'status' => 'pending',
            'disk' => 'backup-test',
            'encryption_status' => 'pending',
            'created_by' => $actor->id,
        ]);

        app(BackupManager::class)->create($backup);

        $completed = $backup->fresh();
        self::assertSame('completed', $completed->status);
        self::assertSame('valid', $completed->verification_status);
        self::assertSame('aes-256-gcm:test-v1', $completed->encryption_status);
        self::assertNotEmpty($completed->checksum);
        self::assertTrue(Storage::disk('backup-test')->exists($completed->file_path));
    }

    private function staff(array $permissionNames): User
    {
        $role = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'level' => 80, 'is_active' => true, 'is_system' => true],
        );
        $permissionIds = collect($permissionNames)->map(fn (string $name) => Permission::firstOrCreate(
            ['name' => $name],
            ['display_name' => $name, 'group' => 'backups', 'action' => 'manage', 'is_active' => true, 'is_system' => true],
        )->id);
        $role->permissions()->sync($permissionIds);

        $user = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $user->roles()->attach($role->id);
        return $user;
    }
}
