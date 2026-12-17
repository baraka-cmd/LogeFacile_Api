<?php

namespace App\Services\Listings;

use App\Models\Listing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListingSearchService
{
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Listing::query()
            ->visibleInCatalog()
            ->with(['image', 'owner.profile'])
            ->withCount('favorites');

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $query->where(function (Builder $builder) use ($term): void {
                $pattern = '%' . $term . '%';
                $builder->where('title', 'like', $pattern)
                    ->orWhere('neighborhood', 'like', $pattern)
                    ->orWhere('property_type', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern);
            });
        }

        if (! empty($filters['quartier'])) {
            $query->where('neighborhood', 'like', '%' . trim($filters['quartier']) . '%');
        }

        if (! empty($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        if (isset($filters['loyer_min'])) {
            $query->where('monthly_rent', '>=', (float) $filters['loyer_min']);
        }

        if (isset($filters['loyer_max'])) {
            $query->where('monthly_rent', '<=', (float) $filters['loyer_max']);
        }

        if (isset($filters['chambres'])) {
            $query->where('bedrooms', (int) $filters['chambres']);
        }

        if (! empty($filters['property_type'])) {
            $query->where('property_type', $filters['property_type']);
        }

        match ($filters['sort'] ?? 'recent') {
            'popular' => $query->orderByDesc('favorites_count')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'rent_asc' => $query->orderBy('monthly_rent')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'rent_desc' => $query->orderByDesc('monthly_rent')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate(
            (int) ($filters['per_page'] ?? 15),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );
    }

    /**
     * National totals are calculated from the complete visible catalogue,
     * never from the current paginated result set.
     *
     * @return array<int, array{type: string, label: string, available_listings_count: int, is_featured: bool}>
     */
    public function propertyTypeCounts(): array
    {
        $counts = Listing::query()
            ->visibleInCatalog()
            ->selectRaw('property_type, COUNT(*) as aggregate')
            ->groupBy('property_type')
            ->pluck('aggregate', 'property_type');

        $labels = [
            'apartment' => 'Appartement',
            'house' => 'Maison',
            'studio' => 'Studio',
            'villa' => 'Villa',
        ];

        return collect($labels)->map(
            fn (string $label, string $type): array => [
                'type' => $type,
                'label' => $label,
                'available_listings_count' => (int) ($counts[$type] ?? 0),
                // No editorial/featured flag exists yet; do not fabricate one.
                'is_featured' => false,
            ],
        )->values()->all();
    }
}
