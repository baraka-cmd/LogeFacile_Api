<?php

namespace App\Models\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationCampaign extends Model
{
    protected $fillable = [
        'created_by', 'approved_by', 'name', 'title', 'body', 'audience', 'channels',
        'status', 'requires_approval', 'scheduled_at', 'approved_at',
        'review_submitted_at', 'audience_snapshot_at', 'started_at', 'completed_at',
        'total_recipients', 'sent_count', 'failed_count', 'skipped_count',
        'processed_count', 'last_error', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'requires_approval' => 'boolean',
            'scheduled_at' => 'datetime',
            'approved_at' => 'datetime',
            'review_submitted_at' => 'datetime',
            'audience_snapshot_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'total_recipients' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'skipped_count' => 'integer',
            'processed_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationCampaignDelivery::class, 'campaign_id');
    }
}
