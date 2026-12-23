<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\AdminLog;
use App\Models\Admin\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAuditController extends Controller
{
    public function logs(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $logs = $this->logQuery($filters)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 25);

        SecurityEvent::create([
            'user_id' => $request->user()->id,
            'event_type' => 'admin_audit_log_viewed',
            'severity' => 'info',
            'description' => 'Consultation du journal administratif.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'metadata' => ['filters' => array_diff_key($filters, ['search' => true])],
            'created_at' => now(),
        ]);

        $logs->getCollection()->transform(fn (AdminLog $log) => $this->logPayload($log));

        return response()->json(['success' => true, 'data' => $logs]);
    }

    public function show(int $log): JsonResponse
    {
        $entry = AdminLog::query()->with('user:id,name')->findOrFail($log);

        return response()->json([
            'success' => true,
            'data' => $this->logPayload($entry),
        ]);
    }

    public function securityEvents(Request $request)
    {
        $data = $request->validate([
            'event_type' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'in:info,warning,critical'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SecurityEvent::query()->with('user:id,name');
        if (!empty($data['event_type'])) {
            $query->where('event_type', $data['event_type']);
        }
        if (!empty($data['severity'])) {
            $query->where('severity', $data['severity']);
        }
        if (!empty($data['from'])) {
            $query->where('created_at', '>=', $data['from']);
        }
        if (!empty($data['to'])) {
            $query->where('created_at', '<=', $data['to'] . ' 23:59:59');
        }

        $events = $query->orderByDesc('created_at')->paginate($data['per_page'] ?? 25);
        $events->getCollection()->transform(fn (SecurityEvent $event) => [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'severity' => $event->severity,
            'description' => $event->description,
            'actor' => $event->user?->name,
            'ip_address' => $event->ip_address,
            'method' => $event->method,
            'url' => $event->url,
            'metadata' => $this->redact($event->metadata ?? []),
            'created_at' => $event->created_at?->toIso8601String(),
        ]);

        return response()->json(['success' => true, 'data' => $events]);
    }

    public function technical()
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

        SecurityEvent::create([
            'user_id' => $request->user()->id,
            'event_type' => 'admin_audit_log_exported',
            'severity' => 'warning',
            'description' => 'Export du journal administratif.',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'metadata' => ['row_count' => $rows->count()],
            'created_at' => now(),
        ]);

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['ID', 'Administrateur', 'Action', 'Module', 'Cible', 'Résultat', 'Date']);
            foreach ($rows as $log) {
                fputcsv($output, array_map($this->safeCsvValue(...), [
                    $log->id,
                    $log->user?->name ?? 'Compte supprimé',
                    $log->action,
                    $log->module,
                    trim(($log->target_type ?? '') . ' ' . ($log->target_id ?? '')),
                    $log->is_successful ? 'success' : 'failed',
                    $log->created_at?->toIso8601String(),
                ]));
            }
            fclose($output);
        }, 'shoppro-admin-audit.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'module' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:150'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_successful' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    private function logQuery(array $filters)
    {
        $query = AdminLog::query();
        foreach (['module', 'action', 'user_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (array_key_exists('is_successful', $filters)) {
            $query->where('is_successful', $filters['is_successful']);
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'] . ' 23:59:59');
        }
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search) {
                $builder->where('description', 'like', "%{$search}%")
                    ->orWhere('target_type', 'like', "%{$search}%")
                    ->orWhere('target_id', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function logPayload(AdminLog $log): array
    {
        return [
            'id' => $log->id,
            'actor' => $log->user?->name ?? 'Compte supprimé',
            'action' => $log->action,
            'module' => $log->module,
            'description' => $log->description,
            'target_type' => $log->target_type,
            'target_id' => $log->target_id,
            'old_data' => $this->redact($log->old_data ?? []),
            'new_data' => $this->redact($log->new_data ?? []),
            'ip_address' => $log->ip_address,
            'method' => $log->method,
            'is_successful' => (bool) $log->is_successful,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    private function redact(array $values): array
    {
        $redacted = [];
        foreach ($values as $key => $value) {
            if (preg_match('/password|secret|token|email|phone|address|identity|credential/i', (string) $key)) {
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

        return preg_match('/^[=+\-@]/', $text) ? "'" . $text : $text;
    }
}
