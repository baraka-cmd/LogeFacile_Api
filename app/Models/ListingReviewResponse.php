<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingReviewResponse extends Model
{
    protected $fillable = ['listing_review_id', 'owner_id', 'content'];

    public function review(): BelongsTo
    {
        return $this->belongsTo(ListingReview::class, 'listing_review_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
