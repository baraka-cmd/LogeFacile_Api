<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupRestoration extends Model
{
    protected $fillable = [
        'operation_id', 'backup_id', 'backup_uuid', 'requested_by',
        'target_environment', 'status', 'sandbox_database', 'reason',
        'result', 'error_message', 'requested_at', 'started_at', 'completed_at',
    ];

    protected $casts = [
        'result' => 'array',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected $hidden = ['sandbox_database', 'error_message'];

    public function getRouteKeyName(): string
    {
        return 'operation_id';
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(Backup::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
