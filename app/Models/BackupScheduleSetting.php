<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupScheduleSetting extends Model
{
    protected $table = 'backup_schedule_settings';

    protected $fillable = [
        'enabled', 'daily_at', 'daily_retention_days', 'weekly_retention_weeks',
        'monthly_retention_months', 'manual_retention_days', 'last_dispatched_on', 'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'daily_retention_days' => 'integer',
        'weekly_retention_weeks' => 'integer',
        'monthly_retention_months' => 'integer',
        'manual_retention_days' => 'integer',
        'last_dispatched_on' => 'date',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(['id' => 1]);
    }
}
