<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminLog;
use App\Models\Admin\SecurityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminAuditService
{
    private const SENSITIVE_KEY_PATTERN = '/password|secret|token|authorization|credential|email|phone|address|identity|document(?:_number|_path|_content)?|file(?:_path)?|private[_-]?key|api[_-]?key|access[_-]?key|encryption[_-]?key|signing[_-]?key|service[_-]?account/i';

    public function record(
        Request $request,
        User $actor,
        string $action,
        string $module,
        Model|string|null $target = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        bool $successful = true,
        ?string $errorMessage = null,
        ?string $description = null,
    ): AdminLog {
        return AdminLog::create([
            'user_id' => $actor->id,
            'actor_name_snapshot' => Str::limit((string) $actor->name, 255, ''),
            'actor_role_snapshot' => Str::limit($actor->roles()->pluck('name')->implode(', '), 255, ''),
            'action' => Str::limit($action, 150, ''),
            'module' => Str::limit($module, 100, ''),
            'description' => $this->sanitizeText($description ?? "Action administrative : {$action}.", 500),
            'target_type' => $target instanceof Model
                ? Str::limit($target->getMorphClass(), 100, '')
                : (is_string($target) ? Str::limit($target, 100, '') : null),
            'target_id' => $target instanceof Model ? (string) $target->getKey() : null,
            'old_data' => $this->sanitizeSnapshot($before ?? []),
            'new_data' => $this->sanitizeSnapshot($after ?? []),
            'reason' => $reason !== null ? $this->sanitizeText($reason, 2000) : null,
            'correlation_id' => $this->correlationId($request),
            'ip_address' => $request->ip(),
            'user_agent' => $this->sanitizeText((string) $request->userAgent(), 2000),
            'url' => $this->safeRequestPath($request->url()),
            'method' => $request->method(),
            'is_successful' => $successful,
            'error_message' => $errorMessage !== null ? $this->sanitizeText($errorMessage, 2000) : null,
        ]);
    }

    public function recordSecurityEvent(
        Request $request,
        ?User $actor,
        string $eventType,
        string $severity,
        string $description,
        array $metadata = [],
    ): SecurityEvent {
        return SecurityEvent::create([
            'user_id' => $actor?->id,
            'event_type' => Str::limit($eventType, 100, ''),
            'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'warning',
            'description' => $this->sanitizeText($description, 500),
            'ip_address' => $request->ip(),
            'user_agent' => $this->sanitizeText((string) $request->userAgent(), 2000),
            'url' => $this->safeRequestPath($request->url()),
            'method' => $request->method(),
            'metadata' => $this->sanitizeSnapshot($metadata),
            'correlation_id' => $this->correlationId($request),
            'created_at' => now(),
        ]);
    }

    public function correlationId(?Request $request): string
    {
        if (!$request) {
            return (string) Str::uuid();
        }

        $existing = $request->attributes->get('audit_correlation_id');
        if (is_string($existing) && preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $existing)) {
            return $existing;
        }

        $candidate = $request->header('X-Correlation-ID');
        if (!is_string($candidate) || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $candidate)) {
            $candidate = (string) Str::uuid();
        }

        $request->attributes->set('audit_correlation_id', $candidate);

        return $candidate;
    }

    public function safeRequestPath(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? Str::limit($path, 255, '') : Str::limit($url, 255, '');
    }

    public function sanitizeText(string $value, int $limit = 2000): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? '';
        return Str::limit(trim($clean), $limit, '');
    }

    public function sanitizeSnapshot(array $values): array
    {
        $sanitized = [];

        foreach ($values as $key => $value) {
            if (preg_match(self::SENSITIVE_KEY_PATTERN, (string) $key)) {
                $sanitized[$key] = '[masqué]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeSnapshot($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->sanitizeText($value, 1000);
            } elseif (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = '[valeur non sérialisable]';
            }
        }

        return $sanitized;
    }
}
