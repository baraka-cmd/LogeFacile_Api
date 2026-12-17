<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Listing\PublicListingIndexRequest;
use App\Http\Resources\Api\Listing\PublicListingResource;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicListingController extends Controller
{
    public function index(PublicListingIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = Listing::query()
            ->visibleInCatalog()
            ->with(['image', 'owner.profile'])
            ->withCount('favorites');

        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($search) use ($term): void {
                $pattern = '%'.$term.'%';
                $search->where('title', 'like', $pattern)
                    ->orWhere('province', 'like', $pattern)
                    ->orWhere('city', 'like', $pattern)
                    ->orWhere('territory', 'like', $pattern)
                    ->orWhere('commune', 'like', $pattern)
                    ->orWhere('neighborhood', 'like', $pattern);
            });
        }

        foreach ([
            'province' => 'province',
            'ville' => 'city',
            'territoire' => 'territory',
            'commune' => 'commune',
            'quartier' => 'neighborhood',
        ] as $filter => $column) {
            if (! empty($filters[$filter])) {
                $query->where($column, 'like', '%'.trim($filters[$filter]).'%');
            }
        }

        if (isset($filters['loyer_min'])) {
            $query->where('monthly_rent', '>=', (float) $filters['loyer_min']);
        }

        if (isset($filters['loyer_max'])) {
            $query->where('monthly_rent', '<=', (float) $filters['loyer_max']);
        }

        // Les loyers de devises différentes ne sont jamais comparés directement.
        if (($filters['sort'] ?? 'recent') === 'rent_asc') {
            $query->where('currency', $filters['currency'] ?? 'USD');
        } elseif (! empty($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        if (isset($filters['chambres'])) {
            $query->where('bedrooms', (int) $filters['chambres']);
        }
        if (! empty($filters['property_type'])) {
            $query->where('property_type', $filters['property_type']);
        }

        // Le classement est calculé sur le catalogue éligible complet, avant pagination.
        // L'identifiant sert de dernier critère pour stabiliser l'ordre entre deux pages.
        match ($filters['sort'] ?? 'recent') {
            'popular' => $query->orderByDesc('favorites_count')
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->orderByDesc('id'),
            'rent_asc' => $query->orderBy('monthly_rent')
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->orderByDesc('id'),
            default => $query->orderByRaw('COALESCE(published_at, created_at) DESC')->orderByDesc('id'),
        };

        $perPage = (int) ($filters['per_page'] ?? 15);
        $listings = $query->paginate($perPage, ['*'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json([
            'success' => true,
            'message' => 'Annonces disponibles récupérées avec succès.',
            'data' => PublicListingResource::collection($listings->items()),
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

    public function categories(): JsonResponse
    {
        // Les types autorisés restent définis dans le domaine Listing, pas dans Flutter.
        $counts = Listing::query()
            ->visibleInCatalog()
            ->select('property_type')
            ->selectRaw('COUNT(*) as listings_count')
            ->groupBy('property_type')
            ->pluck('listings_count', 'property_type');

        $labels = [
            'apartment' => 'Appartement',
            'house' => 'Maison',
            'studio' => 'Studio',
            'villa' => 'Villa',
        ];

        $total = Listing::query()->visibleInCatalog()->count();
        $data = collect([[
            'id' => 0,
            'slug' => 'all',
            'name' => 'Tous',
            'icon' => 'home_work',
            'listings_count' => $total,
        ]])
            ->concat(collect(Listing::PROPERTY_TYPES)->map(fn (string $type, int $index) => [
                'id' => $index + 1,
                'slug' => $type,
                'name' => $labels[$type],
                'icon' => match ($type) {
                    'apartment' => 'apartment',
                    'house' => 'home',
                    'studio' => 'studio',
                    'villa' => 'villa',
                },
                'listings_count' => (int) ($counts[$type] ?? 0),
            ]))
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Types de logements récupérés avec succès.',
            'data' => $data,
        ]);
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
