<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Admin\SecurityEvent;
use App\Services\Admin\AdminAuditService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAuditController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit)
    {
    }

    public function logs(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $logs = $this->logQuery($filters)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 25);

        $this->audit->recordSecurityEvent(
            $request,
            $request->user(),
            'admin_audit_log_viewed',
            'info',
            'Consultation du journal administratif.',
            ['filters' => array_diff_key($filters, ['search' => true])],
        );

        $logs->getCollection()->transform(fn (AdminLog $log) => $this->logPayload($log));

        return response()->json(['success' => true, 'data' => $logs]);
    }

    public function show(Request $request, int $id)
    {
        $log = AdminLog::query()
            ->with('user:id,name')
            ->findOrFail($id);

        $this->audit->recordSecurityEvent(
            $request,
            $request->user(),
            'admin_audit_log_detail_viewed',
            'info',
            'Consultation du détail d’un événement administratif.',
            ['audit_log_id' => $log->id],
        );

        return response()->json([
            'success' => true,
            'data' => $this->logPayload($log, true),
        ]);
    }

    public function securityEvents(Request $request)
    {
        $data = $request->validate([
            'event_type' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'in:info,warning,critical'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'correlation_id' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = SecurityEvent::query()->with('user:id,name');
        foreach (['event_type', 'severity', 'user_id', 'correlation_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (!empty($data['from'])) {
            $query->where('created_at', '>=', $this->dateBoundary($data['from'], false));
        }
        if (!empty($data['to'])) {
            $query->where('created_at', '<=', $this->dateBoundary($data['to'], true));
        }

        $events = $query->orderByDesc('created_at')->paginate($data['per_page'] ?? 25);
        $events->getCollection()->transform(fn (SecurityEvent $event) => [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'severity' => $event->severity,
            'description' => $event->description,
            'actor' => $event->user?->name ?? 'Compte supprimé',
            'ip_address' => $event->ip_address,
            'method' => $event->method,
            'url' => $event->url,
            'correlation_id' => $event->correlation_id,
            'metadata' => $this->redact($event->metadata ?? []),
            'created_at' => $event->created_at?->toIso8601String(),
        ]);

        $this->audit->recordSecurityEvent(
            $request,
            $request->user(),
            'admin_security_events_viewed',
            'info',
            'Consultation des événements de sécurité.',
            ['filters' => $data],
        );

        return response()->json(['success' => true, 'data' => $events]);
    }

    public function technical(Request $request)
    {
        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(25)
                ->get(['id', 'uuid', 'failed_at'])
                ->map(fn ($job) => [
                    'id' => $job->id,
                    'failed_at' => $job->failed_at,
                ])
            : collect();

        $notificationFailures = Schema::hasTable('notification_campaign_deliveries')
            ? DB::table('notification_campaign_deliveries')
                ->where('status', 'failed')
                ->count()
            : 0;

        $this->audit->recordSecurityEvent(
            $request,
            $request->user(),
            'admin_technical_audit_viewed',
            'info',
            'Consultation des indicateurs techniques administratifs.',
        );

        return response()->json([
            'success' => true,
            'data' => [
                'failed_jobs' => $failedJobs,
                'notification_delivery_failures' => $notificationFailures,
                'captured_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->logQuery($filters)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(5000)
            ->get();

        $this->audit->record(
            request: $request,
            actor: $request->user(),
            action: 'export_audit_logs',
            module: 'audit',
            after: [
                'row_count' => $rows->count(),
                'filters' => array_diff_key($filters, ['search' => true]),
            ],
            description: 'Export sécurisé du journal administratif.',
        );
        $this->audit->recordSecurityEvent(
            $request,
            $request->user(),
            'admin_audit_log_exported',
            'warning',
            'Export du journal administratif.',
            [
                'row_count' => $rows->count(),
                'filters' => array_diff_key($filters, ['search' => true]),
            ],
        );

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'ID',
                'Date UTC',
                'Administrateur',
                'Rôle au moment de l’action',
                'Action',
                'Module',
                'Cible',
                'Motif',
                'Résultat',
                'Corrélation',
            ]);

            foreach ($rows as $log) {
                fputcsv($output, array_map($this->safeCsvValue(...), [
                    $log->id,
                    $log->created_at?->toIso8601String(),
                    $log->actor_name_snapshot ?? $log->user?->name ?? 'Compte supprimé',
                    $log->actor_role_snapshot,
                    $log->action,
                    $log->module,
                    trim(($log->target_type ?? '') . ' ' . ($log->target_id ?? '')),
                    $log->reason,
                    $log->is_successful ? 'success' : 'failed',
                    $log->correlation_id,
                ]));
            }

            fclose($output);
        }, 'logefacile-admin-audit.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'module' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:150'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_type' => ['nullable', 'string', 'max:100'],
            'target_id' => ['nullable', 'string', 'max:100'],
            'correlation_id' => ['nullable', 'string', 'max:64'],
            'is_successful' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    private function logQuery(array $filters)
    {
        $query = AdminLog::query();
        foreach (['module', 'action', 'user_id', 'target_type', 'target_id', 'correlation_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (array_key_exists('is_successful', $filters)) {
            $query->where('is_successful', $filters['is_successful']);
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $this->dateBoundary($filters['from'], false));
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $this->dateBoundary($filters['to'], true));
        }
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search) {
                $builder->where('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhere('target_type', 'like', "%{$search}%")
                    ->orWhere('target_id', 'like', "%{$search}%")
                    ->orWhere('actor_name_snapshot', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function dateBoundary(string $value, bool $endOfDay): Carbon
    {
        $date = Carbon::parse($value);

        return strlen($value) <= 10
            ? ($endOfDay ? $date->endOfDay() : $date->startOfDay())
            : $date;
    }

    private function logPayload(AdminLog $log, bool $includeTechnical = false): array
    {
        $payload = [
            'id' => $log->id,
            'actor' => $log->actor_name_snapshot ?? $log->user?->name ?? 'Compte supprimé',
            'actor_role' => $log->actor_role_snapshot,
            'action' => $log->action,
            'module' => $log->module,
            'description' => $log->description,
            'reason' => $log->reason,
            'target_type' => $log->target_type,
            'target_id' => $log->target_id,
            'old_data' => $this->redact($log->old_data ?? []),
            'new_data' => $this->redact($log->new_data ?? []),
            'correlation_id' => $log->correlation_id,
            'ip_address' => $log->ip_address,
            'method' => $log->method,
            'is_successful' => (bool) $log->is_successful,
            'result' => $log->is_successful ? 'success' : 'failed',
            'created_at' => $log->created_at?->toIso8601String(),
        ];

        if ($includeTechnical) {
            $payload['url'] = $log->url;
            $payload['user_agent'] = $log->user_agent;
            $payload['error_message'] = $log->error_message;
        }

        return $payload;
    }

    private function redact(array $values): array
    {
        $redacted = [];
        foreach ($values as $key => $value) {
            if (preg_match('/password|secret|token|authorization|credential|email|phone|address|identity|document(?:_number|_path|_content)?|file(?:_path)?|private_key|api[_-]?key/i', (string) $key)) {
                $redacted[$key] = '[masqué]';
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redact($value);
            } else {
                $redacted[$key] = $value;
            }
        }

        return $redacted;
    }

    private function safeCsvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^(?:\xEF\xBB\xBF)?[\x00-\x20]*[=+\-@]/u', $text)
            ? "'" . $text
            : $text;
    }
}
