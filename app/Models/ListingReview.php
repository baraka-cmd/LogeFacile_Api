<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ListingReview extends Model
{
    protected $fillable = [
        'listing_id',
        'tenant_id',
        'owner_id',
        'visit_id',
        'rating',
        'condition_rating',
        'listing_accuracy_rating',
        'location_rating',
        'owner_behavior_rating',
        'value_rating',
        'title',
        'content',
        'status',
    ];

    protected $casts = [
        'rating' => 'integer',
        'condition_rating' => 'integer',
        'listing_accuracy_rating' => 'integer',
        'location_rating' => 'integer',
        'owner_behavior_rating' => 'integer',
        'value_rating' => 'integer',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id')->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingReviewImage::class)->orderBy('position');
    }

    public function response(): HasOne
    {
        return $this->hasOne(ListingReviewResponse::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ListingReviewReport::class, 'listing_review_id');
    }

    public function moderationEvents(): HasMany
    {
        return $this->hasMany(ListingReviewModerationEvent::class, 'listing_review_id')->orderBy('created_at')->orderBy('id');
    }
}
