<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Listing extends Model
{
    use HasFactory, SoftDeletes;

    public const PROPERTY_TYPES = ['apartment', 'house', 'studio', 'villa'];
    public const MAX_PHOTOS = 8;

    protected $table = 'annonces';

    protected $fillable = [
        'owner_id',
        'title',
        'property_type',
        'neighborhood',
        'province',
        'city',
        'territory',
        'commune',
        'published_at',
        'monthly_rent',
        'currency',
        'bedrooms',
        'description',
        'status',
        'moderation_status',
        'moderation_reason',
        'moderated_at',
        'moderated_by',
        'availability_status',
    ];

    protected $casts = [
        'monthly_rent' => 'decimal:2',
        'bedrooms' => 'integer',
        'moderated_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function image(): HasOne
    {
        return $this->hasOne(AnnonceImage::class, 'annonce_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AnnonceImage::class, 'annonce_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published'
            && in_array($this->moderation_status, ['normal', 'compliant', 'reinstated'], true);
    }

    public function isVisibleInCatalog(): bool
    {
        return static::query()
            ->whereKey($this->getKey())
            ->visibleInCatalog()
            ->exists();
    }

    public function isAvailable(): bool
    {
        return $this->availability_status === 'available';
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated']);
    }

    public function scopeVisibleToPublic(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereIn('moderation_status', ['normal', 'compliant', 'reinstated'])
            ->whereHas('owner', fn (Builder $ownerQuery) => $ownerQuery
                ->where('is_active', true)
                ->where(function (Builder $accountQuery) {
                    $accountQuery->where('account_status', 'active')
                        ->orWhereNull('account_status');
                })
                ->whereHas('roles', fn (Builder $roleQuery) => $roleQuery
                    ->whereIn('roles.name', ['owner', 'seller'])
                    ->where('roles.is_active', true))
                ->whereHas('latestOwnerVerificationCase', fn (Builder $cases) => $cases
                    ->where('status', 'approved')
                    ->where('identity_status', 'verified')
                    ->where('authority_status', 'verified')));
    }

    public function scopeVisibleInCatalog(Builder $query): Builder
    {
        return $query->visibleToPublic()
            ->where('availability_status', 'available');
    }

    public function favorites()
    {
        return $this->hasMany(ListingFavorite::class, 'listing_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'listing_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ListingReview::class, 'listing_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ListingReport::class, 'listing_id');
    }

    public function moderationEvents(): HasMany
    {
        return $this->hasMany(ListingModerationEvent::class, 'listing_id')->latest('id');
    }
}
