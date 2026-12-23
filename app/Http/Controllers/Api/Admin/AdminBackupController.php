<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\CreateBackupRequest;
use App\Http\Requests\Api\Admin\RestoreBackupRequest;
use App\Jobs\Backup\CreateBackupJob;
use App\Jobs\Backup\RestoreBackupJob;
use App\Jobs\Backup\VerifyBackupJob;
use App\Models\Admin\AdminLog;
use App\Models\Backup;
use App\Models\BackupRestoration;
use App\Models\BackupScheduleSetting;
use App\Services\Backup\BackupRestorationService;
use App\Services\Backup\BackupRetentionService;
use App\Services\Backup\BackupStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminBackupController extends Controller
{
    public function __construct(
        private readonly BackupStorageService $storage,
        private readonly BackupRetentionService $retention,
        private readonly BackupRestorationService $restoration,
    ) {
    }

    public function stats(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Backup::class);
        $latest = Backup::query()->where('status', 'completed')->latest('completed_at')->first();
        $disk = config('filesystems.disks.'.config('backup.disk'));
        $schedule = BackupScheduleSetting::current();

        return response()->json([
            'success' => true,
            'data' => [
                'total_backups' => Backup::query()->count(),
                'completed_backups' => Backup::query()->where('status', 'completed')->count(),
                'failed_backups' => Backup::query()->where('status', 'failed')->count(),
                'pending_backups' => Backup::query()->whereIn('status', ['pending', 'running'])->count(),
                'storage_bytes' => (int) Backup::query()->where('status', 'completed')->sum('file_size'),
                'latest_backup' => $latest ? $this->backupPayload($latest) : null,
                'latest_verification_at' => Backup::query()->whereNotNull('last_verified_at')->max('last_verified_at'),
                'schedule' => $this->schedulePayload($schedule),
                'protection' => [
                    'encryption_configured' => app(\App\Services\Backup\BackupEncryptionService::class)->keyIsConfigured(),
                    'private_storage' => is_array($disk) && ($disk['visibility'] ?? null) !== 'public',
                    'remote_storage' => is_array($disk) && ($disk['driver'] ?? null) !== 'local',
                    'isolated_restore_available' => $this->restoration->sandboxAvailable(),
                    'production_restore_available' => false,
                ],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Backup::class);
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,running,completed,failed'],
            'type' => ['nullable', 'string', 'in:manual,automatic'],
            'scope' => ['nullable', 'string', 'in:database,files,full'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Backup::query()->with('creator:id,name')
            ->when($filters['status'] ?? null, fn ($builder, $value) => $builder->where('status', $value))
            ->when($filters['type'] ?? null, fn ($builder, $value) => $builder->where('type', $value))
            ->when($filters['scope'] ?? null, fn ($builder, $value) => $builder->where('scope', $value))
            ->latest('created_at');

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (Backup $backup) => $this->backupPayload($backup))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Backup $backup): JsonResponse
    {
        Gate::authorize('view', $backup);
        $backup->load('creator:id,name');
        $restorations = $backup->restorations()->latest('created_at')->limit(10)->get();
        return response()->json([
            'success' => true,
            'data' => $this->backupPayload($backup) + [
                'restorations' => $restorations->map(fn (BackupRestoration $item) => $this->restorationPayload($item)),
            ],
        ]);
    }

    public function store(CreateBackupRequest $request): JsonResponse
    {
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'] ?? (string) Str::uuid();
        $existing = Backup::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) return response()->json(['success' => true, 'data' => $this->backupPayload($existing)], 202);

        [$backup, $created] = DB::transaction(function () use ($request, $data, $idempotencyKey): array {
            BackupScheduleSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $existing = Backup::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) return [$existing, false];
            if (Backup::query()->whereIn('status', ['pending', 'running'])->exists()
                || BackupRestoration::query()->whereIn('status', ['pending', 'running'])->exists()) {
                throw ValidationException::withMessages(['backup' => 'Une opération de sauvegarde est déjà en cours.']);
            }
            $type = 'manual';
            $group = 'manual';
            return [Backup::query()->create([
                'uuid' => (string) Str::uuid(),
                'idempotency_key' => $idempotencyKey,
                'name' => trim($data['name']),
                'type' => $type,
                'scope' => $data['scope'],
                'retention_group' => $group,
                'status' => 'pending',
                'disk' => (string) config('backup.disk', 'local'),
                'encryption_status' => 'pending',
                'created_by' => $request->user()->id,
                'expires_at' => $this->retention->expiryFor($type, $group),
            ]), true];
        });

        if (! $created) {
            return response()->json(['success' => true, 'data' => $this->backupPayload($backup)], 202);
        }

        try {
            CreateBackupJob::dispatch($backup->id)->onQueue('backups');
        } catch (\Throwable $exception) {
            report($exception);
            $backup->forceFill(['status' => 'failed', 'completed_at' => now(), 'error_message' => 'La tâche n’a pas pu être mise en file.'])->save();
            return response()->json(['success' => false, 'message' => 'La tâche de sauvegarde n’a pas pu être mise en file.'], 503);
        }
        $this->audit($request, 'backup_requested', $backup, ['scope' => $backup->scope]);
        return response()->json(['success' => true, 'message' => 'La sauvegarde a été mise en file.', 'data' => $this->backupPayload($backup)], 202);
    }

    public function download(Request $request, Backup $backup)
    {
        Gate::authorize('download', $backup);
        if ($backup->status !== 'completed') abort(409, 'Seule une sauvegarde terminée peut être téléchargée.');
        $this->audit($request, 'backup_downloaded', $backup);
        try {
            return $this->storage->downloadResponse($backup);
        } catch (\Throwable $exception) {
            report($exception);
            abort(404, 'La sauvegarde demandée n’est pas disponible.');
        }
    }

    public function verify(Request $request, Backup $backup): JsonResponse
    {
        Gate::authorize('verify', $backup);
        if ($backup->status !== 'completed') abort(409, 'Seule une sauvegarde terminée peut être vérifiée.');
        if (in_array($backup->verification_status, ['pending', 'running'], true)) abort(409, 'Une vérification est déjà en cours.');
        $backup->forceFill(['verification_status' => 'pending', 'verification_error' => null])->save();
        try {
            VerifyBackupJob::dispatch($backup->id)->onQueue('backups');
        } catch (\Throwable $exception) {
            report($exception);
            $backup->forceFill([
                'verification_status' => 'failed',
                'verification_error' => 'La vérification n’a pas pu être mise en file.',
            ])->save();
            return response()->json(['success' => false, 'message' => 'La vérification n’a pas pu être mise en file.'], 503);
        }
        $this->audit($request, 'backup_verification_requested', $backup);
        return response()->json(['success' => true, 'message' => 'La vérification a été mise en file.', 'data' => $this->backupPayload($backup->fresh())], 202);
    }

    public function destroy(Request $request, Backup $backup): JsonResponse
    {
        Gate::authorize('delete', $backup);
        if (in_array($backup->status, ['pending', 'running'], true)
            || in_array($backup->verification_status, ['pending', 'running'], true)
            || $backup->restorations()->whereIn('status', ['pending', 'running'])->exists()) {
            abort(409, 'Une sauvegarde utilisée par une opération ne peut pas être supprimée.');
        }
        if ($backup->file_path !== null) $this->storage->delete($backup);
        $uuid = $backup->uuid;
        $backup->delete();
        AdminLog::log($request->user(), 'backup_deleted', 'backups', 'Archive de sauvegarde supprimée.', null, ['backup_uuid' => $uuid]);
        return response()->json(['success' => true, 'message' => 'La sauvegarde a été supprimée.']);
    }

    public function restore(RestoreBackupRequest $request, Backup $backup): JsonResponse
    {
        if ($backup->status !== 'completed' || ! in_array($backup->scope, ['database', 'full'], true)) {
            abort(409, 'Une sauvegarde de base de données terminée est nécessaire.');
        }
        $restoration = DB::transaction(function () use ($request, $backup): BackupRestoration {
            BackupScheduleSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            if (Backup::query()->whereIn('status', ['pending', 'running'])->exists()
                || BackupRestoration::query()->whereIn('status', ['pending', 'running'])->exists()) {
                abort(409, 'Une opération de sauvegarde ou de restauration est déjà en cours.');
            }
            return BackupRestoration::query()->create([
                'operation_id' => (string) Str::uuid(),
                'backup_id' => $backup->id,
                'backup_uuid' => $backup->uuid,
                'requested_by' => $request->user()->id,
                'target_environment' => 'isolated',
                'status' => 'pending',
                'reason' => trim($request->validated('reason')),
                'requested_at' => now(),
            ]);
        });
        try {
            RestoreBackupJob::dispatch($restoration->id)->onQueue('backups');
        } catch (\Throwable $exception) {
            report($exception);
            $restoration->forceFill([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'Le test de restauration n’a pas pu être mis en file.',
            ])->save();
            return response()->json(['success' => false, 'message' => 'Le test de restauration n’a pas pu être mis en file.'], 503);
        }
        $this->audit($request, 'backup_restore_test_requested', $backup, ['operation_id' => $restoration->operation_id, 'target' => 'isolated']);
        return response()->json([
            'success' => true,
            'message' => 'Le test de restauration isolée a été mis en file. La base de production ne sera pas modifiée.',
            'data' => $this->restorationPayload($restoration),
        ], 202);
    }

    public function restoration(Request $request, BackupRestoration $restoration): JsonResponse
    {
        Gate::authorize('viewAny', Backup::class);
        return response()->json(['success' => true, 'data' => $this->restorationPayload($restoration)]);
    }

    public function schedule(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Backup::class);
        return response()->json(['success' => true, 'data' => $this->schedulePayload(BackupScheduleSetting::current())]);
    }

    public function updateSchedule(Request $request): JsonResponse
    {
        Gate::authorize('manageSchedule', Backup::class);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'daily_at' => ['required', 'date_format:H:i'],
            'daily_retention_days' => ['required', 'integer', 'between:1,90'],
            'weekly_retention_weeks' => ['required', 'integer', 'between:1,52'],
            'monthly_retention_months' => ['required', 'integer', 'between:1,24'],
            'manual_retention_days' => ['required', 'integer', 'between:1,365'],
        ]);
        $settings = DB::transaction(function () use ($request, $data): BackupScheduleSetting {
            $settings = BackupScheduleSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $settings->fill($data);
            $settings->updated_by = $request->user()->id;
            $settings->save();
            return $settings;
        });
        AdminLog::log($request->user(), 'backup_schedule_updated', 'backups', 'Planification et rétention modifiées.', null, $data);
        return response()->json(['success' => true, 'message' => 'La planification a été mise à jour.', 'data' => $this->schedulePayload($settings)]);
    }

    private function backupPayload(Backup $backup): array
    {
        return [
            'uuid' => $backup->uuid,
            'name' => $backup->name,
            'type' => $backup->type,
            'scope' => $backup->scope,
            'retention_group' => $backup->retention_group,
            'status' => $backup->status,
            'disk' => $backup->disk,
            'file_size' => $backup->file_size,
            'checksum' => $backup->checksum,
            'encryption_status' => $backup->encryption_status,
            'database_engine' => $backup->database_engine,
            'database_version' => $backup->database_version,
            'verification_status' => $backup->verification_status,
            'verification_error' => $backup->verification_error,
            'created_by' => $backup->created_by,
            'creator_name' => $backup->creator?->name,
            'started_at' => $backup->started_at?->toISOString(),
            'completed_at' => $backup->completed_at?->toISOString(),
            'last_verified_at' => $backup->last_verified_at?->toISOString(),
            'expires_at' => $backup->expires_at?->toISOString(),
            'created_at' => $backup->created_at?->toISOString(),
            'error_message' => $backup->error_message,
            'can_download' => $backup->status === 'completed',
            'can_verify' => $backup->status === 'completed',
            'can_restore_isolated' => $backup->status === 'completed' && in_array($backup->scope, ['database', 'full'], true),
        ];
    }

    private function restorationPayload(BackupRestoration $restoration): array
    {
        return [
            'operation_id' => $restoration->operation_id,
            'backup_uuid' => $restoration->backup_uuid,
            'target_environment' => $restoration->target_environment,
            'status' => $restoration->status,
            'reason' => $restoration->reason,
            'result' => $restoration->result,
            'error_message' => $restoration->error_message,
            'requested_at' => $restoration->requested_at?->toISOString(),
            'started_at' => $restoration->started_at?->toISOString(),
            'completed_at' => $restoration->completed_at?->toISOString(),
        ];
    }

    private function schedulePayload(BackupScheduleSetting $schedule): array
    {
        return [
            'enabled' => $schedule->enabled,
            'daily_at' => substr((string) $schedule->daily_at, 0, 5),
            'timezone' => config('app.timezone'),
            'daily_retention_days' => $schedule->daily_retention_days,
            'weekly_retention_weeks' => $schedule->weekly_retention_weeks,
            'monthly_retention_months' => $schedule->monthly_retention_months,
            'manual_retention_days' => $schedule->manual_retention_days,
            'last_dispatched_on' => $schedule->last_dispatched_on?->toDateString(),
        ];
    }

    private function audit(Request $request, string $action, Backup $backup, ?array $data = null): void
    {
        try {
            AdminLog::log($request->user(), $action, 'backups', 'Opération de sauvegarde administrée.', null, [
                'backup_uuid' => $backup->uuid,
                ...($data ?? []),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Backup action audit record could not be written.', ['exception_class' => $exception::class]);
        }
    }
}
