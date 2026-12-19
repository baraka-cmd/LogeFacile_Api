<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use App\Models\User;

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

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }
}
