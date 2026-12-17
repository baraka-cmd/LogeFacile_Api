<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Listing\PublicListingIndexRequest;
use App\Http\Resources\Api\Listing\PublicListingResource;
use App\Http\Resources\Api\Listing\PublicListingSearchResource;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicListingController extends Controller
{
    public function index(PublicListingIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = Listing::query()
            ->visibleInCatalog()
            ->with(['image'])
            ->withCount('favorites');

        $this->applySearchFilters($query, $filters);

        $sort = $filters['sort'] ?? 'recent';
        if ($sort === 'relevance' && ! empty($filters['q'])) {
            $term = trim($filters['q']);
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->orderByRaw(
                'CASE WHEN title LIKE ? THEN 0 WHEN neighborhood LIKE ? THEN 1 WHEN description LIKE ? THEN 2 ELSE 3 END',
                [$pattern, $pattern, $pattern],
            )->latest('id');
        } else {
            match ($sort) {
                'popular' => $query->orderByDesc('favorites_count')->latest('id'),
                'rent_asc' => $query->orderBy('monthly_rent')->latest('id'),
                'rent_desc' => $query->orderByDesc('monthly_rent')->latest('id'),
                'bedrooms_desc' => $query->orderByDesc('bedrooms')->latest('id'),
                default => $query->latest('id'),
            };
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $listings = $query->paginate($perPage, ['*'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json([
            'success' => true,
            'message' => 'Annonces disponibles récupérées avec succès.',
            'data' => PublicListingSearchResource::collection($listings->items()),
            'pagination' => [
                'total' => $listings->total(),
                'count' => $listings->count(),
                'per_page' => $listings->perPage(),
                'current_page' => $listings->currentPage(),
                'last_page' => $listings->lastPage(),
                'has_more' => $listings->hasMorePages(),
            ],
        ]);
    }

    /**
     * Lightweight suggestions; deliberately shares the public catalogue scope.
     */
    public function suggestions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:120'],
        ]);

        $term = trim($validated['q'] ?? '');
        $parsed = $this->parseSearchTerm($term);
        $matchingTypes = $parsed['types'];
        $location = $parsed['neighborhood'];
        $searchText = $parsed['text'];

        $matches = collect();
        $neighborhoods = collect();
        $types = collect();

        if ($term !== '') {
            $matchesQuery = Listing::query()->visibleInCatalog();

            if ($location !== null) {
                $matchesQuery->where('neighborhood', 'like', '%'.$location.'%');
            }
            if ($matchingTypes !== []) {
                $matchesQuery->whereIn('property_type', $matchingTypes);
            }
            if ($searchText !== '') {
                $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchText).'%';
                $matchesQuery->where(function ($builder) use ($pattern) {
                    $builder->where('title', 'like', $pattern)
                        ->orWhere('neighborhood', 'like', $pattern)
                        ->orWhere('description', 'like', $pattern);
                });
            }

            $matches = $matchesQuery
                ->with('image')
                ->latest('id')
                ->limit(5)
                ->get();

            $neighborhoodTerm = $location ?? $searchText;
            if ($neighborhoodTerm !== '') {
                $neighborhoodPattern = '%'.str_replace(
                    ['\\', '%', '_'],
                    ['\\\\', '\\%', '\\_'],
                    $neighborhoodTerm,
                ).'%';
                $neighborhoods = Listing::query()
                    ->visibleInCatalog()
                    ->where('neighborhood', 'like', $neighborhoodPattern)
                    ->select('neighborhood')
                    ->distinct()
                    ->orderBy('neighborhood')
                    ->limit(5)
                    ->pluck('neighborhood')
                    ->map(fn (string $name) => ['label' => $name, 'type' => 'neighborhood'])
                    ->values();
            }

            $types = collect($matchingTypes)
                ->map(fn (string $type) => [
                    'label' => $this->propertyTypeLabel($type),
                    'value' => $type,
                    'type' => 'property_type',
                ])
                ->values();
        }

        $popularSearches = collect();
        if ($term === '') {
            // Popular discovery chips are derived from the currently visible
            // catalogue, never from hard-coded neighborhoods or private listings.
            $popularNeighborhoods = Listing::query()
                ->visibleInCatalog()
                ->select('neighborhood')
                ->selectRaw('COUNT(*) as listings_count')
                ->groupBy('neighborhood')
                ->orderByDesc('listings_count')
                ->orderBy('neighborhood')
                ->limit(4)
                ->get()
                ->map(fn ($item) => [
                    'label' => 'Logements à '.$item->neighborhood,
                    'query' => $item->neighborhood,
                    'count' => (int) $item->listings_count,
                    'type' => 'neighborhood',
                ]);
    
            $popularTypes = Listing::query()
                ->visibleInCatalog()
                ->select('property_type')
                ->selectRaw('COUNT(*) as listings_count')
                ->groupBy('property_type')
                ->orderByDesc('listings_count')
                ->limit(4)
                ->get()
                ->map(fn ($item) => [
                    'label' => $this->propertyTypeLabel($item->property_type),
                    'query' => $this->propertyTypeLabel($item->property_type),
                    'count' => (int) $item->listings_count,
                    'type' => 'property_type',
                ]);
    
            $popularSearches = $popularNeighborhoods
                ->concat($popularTypes)
                ->sortByDesc('count')
                ->take(6)
                ->values();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'neighborhoods' => $neighborhoods,
                'property_types' => $types,
                'listings' => $matches->map(fn (Listing $listing) => [
                    'id' => $listing->id,
                    'title' => $listing->title,
                    'neighborhood' => $listing->neighborhood,
                    'monthly_rent' => (float) $listing->monthly_rent,
                    'currency' => $listing->currency,
                    'bedrooms' => $listing->bedrooms,
                    'status' => $listing->status,
                    'availability_status' => $listing->availability_status,
                    'property_type' => $listing->property_type,
                    'photo' => $listing->image ? ['url' => $listing->image->url] : null,
                ])->values(),
                'popular_searches' => $popularSearches,
            ],
        ]);
    }

    private function applySearchFilters($query, array $filters): void
    {
        if (! empty($filters['q'])) {
            $parsed = $this->parseSearchTerm(trim($filters['q']));
            if ($parsed['neighborhood'] !== null) {
                $neighborhoodPattern = '%'.str_replace(
                    ['\\', '%', '_'],
                    ['\\\\', '\\%', '\\_'],
                    $parsed['neighborhood'],
                ).'%';
                $query->where('neighborhood', 'like', $neighborhoodPattern);
            }
            if ($parsed['types'] !== []) {
                $query->whereIn('property_type', $parsed['types']);
            }
            if ($parsed['text'] !== '') {
                $pattern = '%'.str_replace(
                    ['\\', '%', '_'],
                    ['\\\\', '\\%', '\\_'],
                    $parsed['text'],
                ).'%';
                $query->where(function ($builder) use ($pattern) {
                    $builder->where('title', 'like', $pattern)
                        ->orWhere('neighborhood', 'like', $pattern)
                        ->orWhere('description', 'like', $pattern);
                });
            }
        }

        if (! empty($filters['quartier'])) {
            $neighborhoodPattern = '%'.str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                trim($filters['quartier']),
            ).'%';
            $query->where('neighborhood', 'like', $neighborhoodPattern);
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
        if (! empty($filters['property_type'])) {
            $query->where('property_type', $filters['property_type']);
        }
    }

    /**
     * Resolve only property types defined by the Listing domain.
     *
     * @return array<int, string>
     */
    /**
     * Parse a small, deterministic subset of natural housing searches.
     * Examples: "Villa à Himbi", "Maison moderne à Katindo".
     *
     * @return array{types: array<int, string>, neighborhood: ?string, text: string}
     */
    private function parseSearchTerm(string $term): array
    {
        $normalized = Str::lower($term);
        $types = collect(Listing::PROPERTY_TYPES)
            ->filter(function (string $type) use ($normalized): bool {
                $label = Str::lower($this->propertyTypeLabel($type));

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
            $label = preg_quote($this->propertyTypeLabel($type), '/');
            $remaining = preg_replace('/'.$label.'/iu', ' ', $remaining) ?? $remaining;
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
                if (Str::contains(Str::lower($this->propertyTypeLabel($type)), Str::lower($remaining))) {
                    $remaining = '';
                    break;
                }
            }
        }

        return [
            'types' => $types,
            'neighborhood' => $neighborhood,
            'text' => $remaining,
        ];
    }

    private function propertyTypeLabel(string $type): string
    {
        return match ($type) {
            'apartment' => 'Appartement',
            'house' => 'Maison',
            'studio' => 'Studio',
            'villa' => 'Villa',
        };
    }

    public function show(Request $request, Listing $listing): JsonResponse
    {
        if (! $listing->isVisibleInCatalog()) {
            abort(404, 'Annonce indisponible.');
        }

        $listing->load(['image', 'images', 'owner.profile'])
            ->loadCount('favorites');

        return response()->json([
            'success' => true,
            'message' => 'Annonce récupérée avec succès.',
            'data' => new PublicListingResource($listing),
        ]);
    }
}
