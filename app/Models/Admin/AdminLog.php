<?php

namespace App\Models\Admin;

use App\Models\User;
use App\Services\Admin\AdminAuditService;
use Illuminate\Database\Eloquent\Model;

class AdminLog extends Model
{
    protected $table = 'admin_logs';

    protected $fillable = [
        'user_id',
        'action',
        'module',
        'description',
        'target_type',
        'target_id',
        'old_data',
        'new_data',
        'ip_address',
        'user_agent',
        'url',
        'method',
        'is_successful',
        'error_message',
        'reason',
        'actor_name_snapshot',
        'actor_role_snapshot',
        'correlation_id',
    ];

    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
        'is_successful' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new \\LogicException('Les journaux administratifs sont en ajout uniquement.');
        });

        static::deleting(function (): never {
            throw new \\LogicException('Les journaux administratifs ne peuvent pas être supprimés.');
        });

        static::creating(function (self $log): void {
            $audit = app(AdminAuditService::class);
            $request = app()->bound('request') ? request() : null;

            $log->correlation_id ??= $audit->correlationId($request);

            if ($log->user_id && (!$log->actor_name_snapshot || !$log->actor_role_snapshot)) {
                $actor = User::withTrashed()->with('roles')->find($log->user_id);
                if ($actor) {
                    $log->actor_name_snapshot ??= $actor->name;
                    $log->actor_role_snapshot ??= $actor->roles->pluck('name')->implode(', ');
                }
            }

            $log->old_data = $audit->sanitizeSnapshot((array) ($log->old_data ?? []));
            $log->new_data = $audit->sanitizeSnapshot((array) ($log->new_data ?? []));
            if ($log->reason !== null) {
                $log->reason = $audit->sanitizeText((string) $log->reason);
            }
            if ($log->error_message !== null) {
                $log->error_message = $audit->sanitizeText((string) $log->error_message);
            }
            if ($log->url !== null) {
                $log->url = $audit->safeRequestPath((string) $log->url);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function getModuleLabelAttribute(): string
    {
        return match ($this->module) {
            'products' => 'Produits',
            'orders' => 'Commandes',
            'users' => 'Utilisateurs',
            'categories' => 'Catégories',
            'payments' => 'Paiements',
            'settings' => 'Paramètres',
            'listings' => 'Annonces',
            'visits' => 'Visites',
            'listing_reviews' => 'Avis sur les logements',
            default => $this->module ?? 'Général',
        };
    }

    public function getChangesAttribute(): array
    {
        if (!$this->old_data || !$this->new_data) {
            return [];
        }

        $changes = [];
        foreach ($this->new_data as $key => $value) {
            if (!array_key_exists($key, $this->old_data)) {
                $changes[$key] = ['old' => null, 'new' => $value];
            } elseif ($this->old_data[$key] !== $value) {
                $changes[$key] = ['old' => $this->old_data[$key], 'new' => $value];
            }
        }

        return $changes;
    }

    public static function log(
        User $user,
        string $action,
        string $module,
        ?string $description = null,
        ?array $oldData = null,
        ?array $newData = null
    ): AdminLog {
        return self::create([
            'user_id' => $user->id,
            'action' => $action,
            'module' => $module,
            'description' => $description,
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->url(),
            'method' => request()->method(),
            'is_successful' => true,
        ]);
    }

    public function scopeByModule($query, string $module)
    {
        return $query->where('module', $module);
    }

    public function scopeByAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    public function scopeSuccessful($query)
    {
        return $query->where('is_successful', true);
    }

    public function scopeFailed($query)
    {
        return $query->where('is_successful', false);
    }
}
