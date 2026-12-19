<?php

namespace App\Models\Admin;

use App\Models\User;
use App\Services\Admin\AdminAuditService;
use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public $timestamps = false;

    protected $table = 'security_events';

    protected $fillable = [
        'user_id',
        'event_type',
        'severity',
        'description',
        'ip_address',
        'user_agent',
        'url',
        'method',
        'metadata',
        'created_at',
        'correlation_id',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new \\LogicException('Les événements de sécurité sont en ajout uniquement.');
        });

        static::deleting(function (): never {
            throw new \\LogicException('Les événements de sécurité ne peuvent pas être supprimés.');
        });

        static::creating(function (self $event): void {
            $audit = app(AdminAuditService::class);
            $request = app()->bound('request') ? request() : null;

            $event->correlation_id ??= $audit->correlationId($request);
            $event->metadata = $audit->sanitizeSnapshot((array) ($event->metadata ?? []));
            if ($event->url !== null) {
                $event->url = $audit->safeRequestPath((string) $event->url);
            }
            if ($event->user_agent !== null) {
                $event->user_agent = $audit->sanitizeText((string) $event->user_agent);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
