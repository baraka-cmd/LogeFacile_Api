<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ListingReviewResponse extends Model
{
    protected $fillable = ['listing_review_id', 'owner_id', 'content'];

    public function review(): BelongsTo
    {
        return $this->belongsTo(ListingReview::class, 'listing_review_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ListingReviewResponseRevision::class, 'listing_review_response_id')
            ->orderByDesc('created_at');
    }
}
