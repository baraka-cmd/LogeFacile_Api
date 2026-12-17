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

        if (! empty($filters['quartier'])) {
            $query->where('neighborhood', 'like', '%'.trim($filters['quartier']).'%');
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
            'popular' => $query->orderByDesc('favorites_count')->latest(),
            'rent_asc' => $query->orderBy('monthly_rent')->latest(),
            default => $query->latest(),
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
