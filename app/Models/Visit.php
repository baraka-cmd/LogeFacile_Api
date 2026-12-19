<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    public const STATUSES = [
        'pending',
        'awaiting_tenant_confirmation',
        'reschedule_pending',
        'confirmed',
        'rejected',
        'cancelled',
        'completed',
        'no_show',
        'expired',
    ];

    protected $fillable = [
        'reference',
        'listing_id',
        'tenant_id',
        'owner_id',
        'requested_for',
        'expires_at',
        'proposed_for',
        'proposed_by',
        'scheduled_at',
        'status',
        'no_show_by',
        'no_show_reason',
        'no_show_reported_by',
        'message',
        'rejection_reason',
        'cancellation_reason',
        'confirmed_at',
        'completed_at',
        'cancelled_at',
    ];

    protected $casts = [
        'listing_id' => 'integer',
        'tenant_id' => 'integer',
        'owner_id' => 'integer',
        'proposed_by' => 'integer',
        'no_show_reported_by' => 'integer',
        'requested_for' => 'datetime',
        'expires_at' => 'datetime',
        'proposed_for' => 'datetime',
        'scheduled_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(VisitStatusHistory::class)->latest();
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(VisitDispute::class);
    }
}
