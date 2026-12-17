<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\ListingResource;
use App\Models\Listing;
use App\Models\ListingFavorite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ListingFavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()
            ->listingFavorites()
            ->whereHas('listing', fn ($query) => $query
                ->where('status', 'published')
                ->where(fn ($visibility) => $visibility
                    ->whereNull('moderation_status')
                    ->orWhere('moderation_status', '!=', 'removed')))
            ->with(['listing.image', 'listing.owner.profile'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ListingFavorite $favorite) => $favorite->listing)
            ->filter()
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Favoris récupérés avec succès.',
            'data' => ListingResource::collection($favorites),
            'meta' => [
                'total' => $favorites->count(),
            ],
        ]);
    }

    /**
     * Remove all favorites belonging to the authenticated tenant.
     */
    public function destroyAll(Request $request): JsonResponse
    {
        $deletedCount = $request->user()
            ->listingFavorites()
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Tous les favoris ont été retirés.',
            'data' => [
                'deleted_count' => $deletedCount,
                'is_empty' => true,
            ],
        ]);
    }

    public function store(Request $request, Listing $listing): JsonResponse
    {
        if (! $listing->isPublished() || ! $listing->isAvailable()) {
            abort(422, 'Seule une annonce publiée peut être ajoutée aux favoris.');
        }

        DB::table('listing_favorites')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'listing_id' => $listing->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Annonce ajoutée aux favoris.',
            'data' => [
                'listing_id' => $listing->id,
                'is_favorite' => true,
            ],
        ]);
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        ListingFavorite::query()
            ->where('user_id', $request->user()->id)
            ->where('listing_id', $listing->id)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Annonce retirée des favoris.',
            'data' => [
                'listing_id' => $listing->id,
                'is_favorite' => false,
            ],
        ]);
    }
}
