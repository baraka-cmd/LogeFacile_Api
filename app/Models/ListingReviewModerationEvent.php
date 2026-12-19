<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ListingReviewModerationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'listing_review_id',
        'listing_review_report_id',
        'actor_id',
        'action',
        'old_status',
        'new_status',
        'reason_code',
        'admin_note',
        'created_at',
    ];

    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Les événements de modération sont immuables.');
        });

        static::deleting(function (): never {
            throw new LogicException('Les événements de modération ne peuvent pas être supprimés.');
        });
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(ListingReview::class, 'listing_review_id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ListingReviewReport::class, 'listing_review_report_id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ListingReviewReport::class, 'listing_review_report_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
