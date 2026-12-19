<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ListingReviewReport extends Model
{
    protected $fillable = [
        'listing_review_id',
        'owner_id',
        'reason',
        'details',
        'status',
        'admin_note',
        'resolved_at',
    ];

    protected $casts = ['resolved_at' => 'datetime'];

    public function review(): BelongsTo
    {
        return $this->belongsTo(ListingReview::class, 'listing_review_id');
    }

    /** The legacy owner_id column stores the authenticated report author. */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function moderationEvents(): HasMany
    {
        return $this->hasMany(ListingReviewModerationEvent::class, 'listing_review_report_id')
            ->orderBy('created_at')->orderBy('id');
    }

    /** @deprecated Use reporter(); retained for existing owner-report code. */
    public function owner(): BelongsTo
    {
        return $this->reporter();
    }
}
