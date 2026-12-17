<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingReviewResponseRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'listing_review_response_id',
        'owner_id',
        'content',
        'created_at',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function response(): BelongsTo
    {
        return $this->belongsTo(ListingReviewResponse::class, 'listing_review_response_id');
    }
}
