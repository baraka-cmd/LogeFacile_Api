<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\ListingFavoriteResource;
use App\Http\Requests\Api\Listing\ListingFavoriteIndexRequest;
use App\Models\Listing;
use App\Services\Listing\ListingFavoriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingFavoriteController extends Controller
{
    public function __construct(
        private readonly ListingFavoriteService $favoriteService,
    ) {
    }

    public function index(ListingFavoriteIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $perPage = $filters['per_page'] ?? 20;
        $page = max(1, $filters['page'] ?? 1);
        $favorites = $this->favoriteService->getFavoritesForTenant(
            $request->user(),
            $perPage,
            $page,
            $filters['sort'] ?? 'recent',
            $filters['availability_status'] ?? null,
        );
        $filterCounts = $this->favoriteService->getFavoriteCountsForTenant(
            $request->user(),
        );
        $favoriteIds = $this->favoriteService->getFavoriteListingIds(
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Favoris récupérés avec succès.',
            'data' => ListingFavoriteResource::collection($favorites->items()),
            'pagination' => [
                'total' => $favorites->total(),
                'count' => $favorites->count(),
                'per_page' => $favorites->perPage(),
                'current_page' => $favorites->currentPage(),
                'last_page' => $favorites->lastPage(),
                'has_more' => $favorites->hasMorePages(),
                'filter_counts' => $filterCounts,
                'favorite_ids' => $favoriteIds,
            ],
        ]);
    }

    public function store(Request $request, Listing $listing): JsonResponse
    {
        $created = $this->favoriteService->addFavorite($request->user(), $listing->getKey());

        return response()->json([
            'success' => true,
            'message' => 'Annonce ajoutée aux favoris.',
            'data' => [
                'listing_id' => $listing->getKey(),
                'is_favorite' => true,
                'created' => $created,
            ],
        ]);
    }

    public function destroy(Request $request, int $listing): JsonResponse
    {
        $this->favoriteService->removeFavorite($request->user(), $listing);

        return response()->json([
            'success' => true,
            'message' => 'Annonce retirée des favoris.',
            'data' => [
                'listing_id' => $listing,
                'is_favorite' => false,
            ],
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $deleted = $this->favoriteService->clearFavorites($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Tous vos favoris ont été supprimés.',
            'data' => [
                'deleted_count' => $deleted,
            ],
        ]);
    }
}
