<?php

namespace App\Services\Listings;

use App\Models\Listing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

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
            $parsed = $this->parseSearchTerm($term);
            if ($parsed['neighborhood'] !== null) {
                $query->where('neighborhood', 'like', '%'.$parsed['neighborhood'].'%');
            }
            if ($parsed['types'] !== []) {
                $query->whereIn('property_type', $parsed['types']);
            }
            if ($parsed['text'] !== '') {
                $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $parsed['text']).'%';
                $query->where(function (Builder $builder) use ($pattern): void {
                    foreach (['title', 'neighborhood', 'province', 'city', 'territory', 'commune', 'description'] as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $builder->{$method}($column, 'like', $pattern);
                    }
                });
            }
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
            'relevance' => $query->orderByDesc('favorites_count')->orderByDesc('published_at')->orderByDesc('id'),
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


    /**
     * Interprète les recherches naturelles simples : « Villa à Himbi »,
     * « Appartement », etc. Les critères sont appliqués côté serveur.
     *
     * @return array{types: array<int, string>, neighborhood: ?string, text: string}
     */
    private function parseSearchTerm(string $term): array
    {
        $labels = [
            'apartment' => 'appartement',
            'house' => 'maison',
            'studio' => 'studio',
            'villa' => 'villa',
        ];
        $normalized = Str::lower($term);
        $types = collect(Listing::PROPERTY_TYPES)
            ->filter(function (string $type) use ($normalized, $labels): bool {
                $label = $labels[$type] ?? $type;

                return Str::contains($normalized, $label)
                    || Str::contains($label, $normalized);
            })
            ->values()
            ->all();

        $neighborhood = null;
        if (preg_match(
            '/(?:^|\\s)(?:à|a|dans|au|aux)\\s+([\\p{L}\\p{M}0-9 -]+?)(?=\\s+(?:avec|pour|et)\\s|$)/iu',
            $term,
            $matches,
        ) === 1) {
            $candidate = trim($matches[1]);
            if (! in_array(Str::lower($candidate), ['vendre', 'louer'], true)) {
                $neighborhood = $candidate;
            }
        }

        $remaining = $term;
        foreach ($types as $type) {
            $remaining = preg_replace('/'.preg_quote($labels[$type] ?? $type, '/').'/iu', ' ', $remaining) ?? $remaining;
        }
        if ($neighborhood !== null) {
            $remaining = preg_replace(
                '/(?:^|\\s)(?:à|a|dans|au|aux)\\s+'.preg_quote($neighborhood, '/').'/iu',
                ' ',
                $remaining,
            ) ?? $remaining;
        }
        $remaining = preg_replace(
            '/(?:^|\\s)(?:je\\s+cherche|je\\s+recherche|je\\s+veux|je\\s+voudrais|je\\s+souhaite|trouve(?:-moi)?|cherche)(?=\\s|$)/iu',
            ' ',
            $remaining,
        ) ?? $remaining;
        $remaining = preg_replace(
            '/(?<!\\p{L})(?:un|une|des|du|de|d|le|la|les)(?!\\p{L})/iu',
            ' ',
            $remaining,
        ) ?? $remaining;
        $remaining = preg_replace('/(?<!\\p{L})(?:à|a|dans|au|aux|avec|pour|et)(?!\\p{L})/iu', ' ', $remaining) ?? $remaining;
        $remaining = trim(preg_replace('/\\s+/u', ' ', $remaining) ?? $remaining);

        if ($remaining !== '' && $types !== []) {
            foreach ($types as $type) {
                if (Str::contains($labels[$type] ?? $type, Str::lower($remaining))) {
                    $remaining = '';
                    break;
                }
            }
        }

        return ['types' => $types, 'neighborhood' => $neighborhood, 'text' => $remaining];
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
