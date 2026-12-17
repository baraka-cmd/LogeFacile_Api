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
            $pattern = '%'.str_replace(['\\\\', '%', '_'], ['\\\\\\\\', '\\%', '\\_'], $term).'%';
            $query->where(function (Builder $builder) use ($pattern): void {
                foreach (['title', 'neighborhood', 'province', 'city', 'territory', 'commune', 'property_type', 'description'] as $index => $column) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $builder->{$method}($column, 'like', $pattern);
                }
            });
        }

        foreach ([
            'quartier' => 'neighborhood',
            'province' => 'province',
            'ville' => 'city',
            'territoire' => 'territory',
            'commune' => 'commune',
        ] as $filter => $column) {
            if (!empty($filters[$filter])) {
                $query->where($column, 'like', '%'.trim($filters[$filter]).'%');
            }
        }

        if (isset($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }
        if (isset($filters['loyer_min'])) {
            $query->where('monthly_rent', '>=', (float) $filters['loyer_min']);
        }
        if (isset($filters['loyer_max'])) {
            $query->where('monthly_rent', '<=', (float) $filters['loyer_max']);
        }
        if (isset($filters['bedrooms_min'])) {
            $query->where('bedrooms', '>=', (int) $filters['bedrooms_min']);
        } elseif (isset($filters['chambres'])) {
            $operator = ($filters['bedrooms_mode'] ?? 'exact') === 'minimum' ? '>=' : '=';
            $query->where('bedrooms', $operator, (int) $filters['chambres']);
        }
        if (!empty($filters['property_type'])) {
            $query->where('property_type', $filters['property_type']);
        }

        match ($filters['sort'] ?? 'recent') {
            'popular' => $query->orderByDesc('favorites_count')->orderByDesc('published_at')->orderByDesc('id'),
            'rent_asc' => $query->orderBy('monthly_rent')->orderByDesc('published_at')->orderByDesc('id'),
            'rent_desc' => $query->orderByDesc('monthly_rent')->orderByDesc('published_at')->orderByDesc('id'),
            'bedrooms_desc' => $query->orderByDesc('bedrooms')->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate(
            (int) ($filters['per_page'] ?? 15),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );
    }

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

        return collect([[
            'id' => 0,
            'slug' => 'all',
            'name' => 'Tous',
            'icon' => 'home_work',
            'listings_count' => (int) Listing::query()->visibleInCatalog()->count(),
        ]])->concat(collect($labels)->map(
            fn (string $label, string $type): array => [
                'id' => array_search($type, Listing::PROPERTY_TYPES, true) + 1,
                'slug' => $type,
                'name' => $label,
                'icon' => match ($type) {
                    'apartment' => 'apartment',
                    'house' => 'home',
                    'studio' => 'studio',
                    'villa' => 'villa',
                },
                'listings_count' => (int) ($counts[$type] ?? 0),
            ],
        ))->values()->all();
    }
}
