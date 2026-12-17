<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Listing\PublicListingIndexRequest;
use App\Http\Resources\Api\Listing\PublicListingResource;
use App\Models\Listing;
use App\Services\Listings\ListingSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicListingController extends Controller
{
    public function index(
        PublicListingIndexRequest $request,
        ListingSearchService $searchService,
    ): JsonResponse {
        $listings = $searchService->paginate($request->validated());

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

    public function categories(ListingSearchService $searchService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $searchService->propertyTypeCounts(),
            'meta' => [
                'total_available_listings_count' => Listing::query()
                    ->visibleInCatalog()
                    ->count(),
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
