<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingReport extends Model
{
    public const STATUSES = ['open', 'in_review', 'resolved', 'dismissed'];

    public const RESOLUTIONS = [
        'issue_confirmed',
        'not_confirmed',
        'insufficient_evidence',
        'duplicate',
        'owner_corrected',
        'dismissed',
        'moderation_applied',
    ];

    public const REASONS = [
        'misleading_information',
        'photos_mismatch',
        'already_rented',
        'misleading_price',
        'incorrect_location',
        'duplicate_listing',
        'suspected_fraud',
        'inappropriate_content',
        'other',
    ];

    protected $fillable = [
        'listing_id',
        'reporter_id',
        'reason_code',
        'description',
        'status',
        'assigned_to',
        'assigned_at',
        'reviewed_by',
        'reviewed_at',
        'resolution_code',
        'resolution',
        'resolved_at',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id')->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
