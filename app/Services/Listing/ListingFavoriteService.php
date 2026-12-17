<?php

namespace App\Services\Listing;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ListingFavoriteService
{
    public function getFavoritesForTenant(
        User $tenant,
        int $perPage = 20,
        int $page = 1,
        string $sort = 'recent',
        ?string $availabilityStatus = null,
    ): LengthAwarePaginator {
        $favorites = $tenant->listingFavorites()
            ->with(['listing' => fn ($query) => $query
                ->withCount('favorites')
                ->with(['image', 'owner.profile']),
            ]);

        if ($availabilityStatus !== null) {
            $favorites->whereHas('listing', fn ($query) => $query
                ->visibleToPublic()
                ->where('availability_status', $availabilityStatus));
        }

        // Never compare a CDF rent with a USD rent. Group visible listings
        // by currency first, then sort the rent inside each currency group.
        // Hidden/deleted favorites have no public price and stay at the end.
        $visibleCurrencySubquery = Listing::query()
            ->visibleToPublic()
            ->select('currency')
            ->whereColumn('annonces.id', 'listing_favorites.listing_id');
        $visibleRentSubquery = Listing::query()
            ->visibleToPublic()
            ->select('monthly_rent')
            ->whereColumn('annonces.id', 'listing_favorites.listing_id');

        match ($sort) {
            'rent_asc' => $favorites
                ->orderByRaw(
                    'CASE WHEN ('.$visibleRentSubquery->toSql().') IS NULL THEN 1 ELSE 0 END',
                    $visibleRentSubquery->getBindings(),
                )
                ->orderBy($visibleCurrencySubquery)
                ->orderBy($visibleRentSubquery)
                ->orderByDesc('listing_favorites.created_at')
                ->orderByDesc('listing_favorites.id'),
            'rent_desc' => $favorites
                ->orderByRaw(
                    'CASE WHEN ('.$visibleRentSubquery->toSql().') IS NULL THEN 1 ELSE 0 END',
                    $visibleRentSubquery->getBindings(),
                )
                ->orderBy($visibleCurrencySubquery)
                ->orderByDesc($visibleRentSubquery)
                ->orderByDesc('listing_favorites.created_at')
                ->orderByDesc('listing_favorites.id'),
            default => $favorites
                ->latest('listing_favorites.created_at')
                ->orderByDesc('listing_favorites.id'),
        };

        $paginator = $favorites->paginate(
            $perPage,
            ['listing_favorites.*'],
            'page',
            max(1, $page),
        );

        $pageListingIds = $paginator->getCollection()
            ->pluck('listing_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $visibleIds = Listing::query()
            ->whereIn('id', $pageListingIds)
            ->visibleToPublic()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $visibleIdMap = array_fill_keys($visibleIds, true);

        return $paginator->through(function ($favorite) use ($visibleIdMap) {
            $favorite->setAttribute(
                'is_publicly_visible',
                isset($visibleIdMap[(int) $favorite->listing_id]),
            );
            $favorite->setAttribute(
                'favorited_at',
                $favorite->created_at?->toISOString(),
            );

            return $favorite;
        });
    }

    public function getFavoriteCountsForTenant(User $tenant): array
    {
        $visibleFavorites = fn () => $tenant->listingFavorites()
            ->whereHas('listing', fn ($query) => $query->visibleToPublic());

        return [
            'all' => $tenant->listingFavorites()->count(),
            'available' => $visibleFavorites()
                ->whereHas('listing', fn ($query) => $query->where('availability_status', 'available'))
                ->count(),
            'rented' => $visibleFavorites()
                ->whereHas('listing', fn ($query) => $query->where('availability_status', 'rented'))
                ->count(),
        ];
    }

    public function getFavoriteListingIds(User $tenant): array
    {
        return $tenant->listingFavorites()
            ->whereHas('listing', fn ($query) => $query->visibleToPublic())
            ->pluck('listing_id')
            ->map(fn ($listingId) => (int) $listingId)
            ->all();
    }

    public function addFavorite(User $tenant, int $listingId): bool
    {
        return DB::transaction(function () use ($tenant, $listingId): bool {
            $listing = Listing::query()
                ->whereKey($listingId)
                ->lockForUpdate()
                ->first();

            if (! $listing) {
                if ($tenant->listingFavorites()
                    ->where('listing_id', $listingId)
                    ->exists()) {
                    return false;
                }

                abort(422, 'Cette annonce ne peut pas être ajoutée aux favoris.');
            }

            // Re-check after locking the listing row: concurrent PUT requests
            // become idempotent even if the listing changed after the first save.
            if ($tenant->listingFavorites()
                ->where('listing_id', $listingId)
                ->exists()) {
                return false;
            }

            if (! Listing::query()
                ->whereKey($listingId)
                ->visibleInCatalog()
                ->exists()) {
                abort(422, 'Seule une annonce publiée et disponible peut être ajoutée aux favoris.');
            }

            $tenant->listingFavorites()->create([
                'listing_id' => $listing->getKey(),
            ]);

            return true;
        });
    }

    public function removeFavorite(User $tenant, int $listingId): void
    {
        $tenant->listingFavorites()
            ->where('listing_id', $listingId)
            ->delete();
    }

    public function clearFavorites(User $tenant): int
    {
        return DB::transaction(
            fn (): int => $tenant->listingFavorites()->delete(),
        );
    }
}
