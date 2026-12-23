<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Backup extends Model
{
    protected $fillable = [
        'uuid', 'idempotency_key', 'name', 'type', 'scope', 'retention_group',
        'status', 'disk', 'file_path', 'file_size', 'checksum', 'encryption_status',
        'database_engine', 'database_version', 'started_at', 'completed_at',
        'last_verified_at', 'verification_status', 'verification_error',
        'created_by', 'error_message', 'expires_at',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected $hidden = ['file_path', 'checksum', 'error_message', 'verification_error'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restorations(): HasMany
    {
        return $this->hasMany(BackupRestoration::class);
    }
}
