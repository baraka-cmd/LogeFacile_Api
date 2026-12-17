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
        $matches = collect();
        $neighborhoods = collect();
        $types = collect();

        if ($term !== '') {
            $matchingTypes = $this->matchingPropertyTypes($term);
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

            $matches = Listing::query()
                ->visibleInCatalog()
                ->where(function ($builder) use ($pattern, $matchingTypes) {
                    $builder->where('title', 'like', $pattern)
                        ->orWhere('neighborhood', 'like', $pattern)
                        ->orWhere('description', 'like', $pattern);
                    if ($matchingTypes !== []) {
                        $builder->orWhereIn('property_type', $matchingTypes);
                    }
                })
                ->with('image')
                ->latest('id')
                ->limit(5)
                ->get();

            $neighborhoods = Listing::query()
                ->visibleInCatalog()
                ->where('neighborhood', 'like', $pattern)
                ->select('neighborhood')
                ->distinct()
                ->orderBy('neighborhood')
                ->limit(5)
                ->pluck('neighborhood')
                ->map(fn (string $name) => ['label' => $name, 'type' => 'neighborhood'])
                ->values();

            $types = collect($matchingTypes)
                ->map(fn (string $type) => [
                    'label' => $this->propertyTypeLabel($type),
                    'value' => $type,
                    'type' => 'property_type',
                ])
                ->values();
        }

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
            $term = trim($filters['q']);
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $matchingTypes = $this->matchingPropertyTypes($term);
            $query->where(function ($builder) use ($pattern, $matchingTypes) {
                $builder->where('title', 'like', $pattern)
                    ->orWhere('neighborhood', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern);
                if ($matchingTypes !== []) {
                    $builder->orWhereIn('property_type', $matchingTypes);
                }
            });
        }

        if (! empty($filters['quartier'])) {
            $query->where('neighborhood', 'like', '%'.trim($filters['quartier']).'%');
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
    private function matchingPropertyTypes(string $term): array
    {
        return collect(Listing::PROPERTY_TYPES)
            ->filter(fn (string $type) => Str::contains(
                Str::lower($this->propertyTypeLabel($type)),
                Str::lower($term),
            ))
            ->values()
            ->all();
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
