<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\ListingResource;
use App\Http\Requests\Api\ListingReview\StoreListingReviewRequest;
use App\Http\Requests\Api\ListingReview\PublicListingReviewIndexRequest;
use App\Http\Requests\Api\ListingReview\OwnerListingReviewIndexRequest;
use App\Http\Requests\Api\ListingReview\StoreListingReviewResponseRequest;
use App\Http\Resources\Api\Listing\ListingReviewResource;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Services\Listing\ListingReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ListingReviewController extends Controller
{
    public function __construct(private readonly ListingReviewService $reviews) {}

    public function index(
        PublicListingReviewIndexRequest $request,
        Listing $listing,
    ): JsonResponse {
        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $result = $this->reviews->getListingReviews($listing, $request->validated());
        $paginator = $result['reviews'];

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($paginator->items()),
            'stats' => $result['stats'],
            'pagination' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function eligibility(Request $request, Listing $listing): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reviews->eligibility($request->user(), $listing),
        ]);
    }

    public function store(StoreListingReviewRequest $request, Listing $listing): JsonResponse
    {
        $review = $this->reviews->createReview(
            $request->user(),
            $listing,
            $request->validated(),
            $request->file('images', []),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre avis a été publié.',
            'data' => new ListingReviewResource($review),
        ], 201);
    }

    public function ownerSummary(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reviews->getOwnerSummary($request->user()),
        ]);
    }

    public function ownerListings(Request $request): JsonResponse
    {
        $listings = $this->reviews->getOwnerListings($request->user());

        return response()->json([
            'success' => true,
            'data' => $listings->map(fn (Listing $listing) => [
                'listing' => new ListingResource($listing),
                'reviews_count' => $listing->reviews_count,
                'average_rating' => round((float) ($listing->average_rating ?? 0), 2),
                'unanswered_reviews_count' => $listing->unanswered_reviews_count,
            ]),
        ]);
    }

    public function ownerIndex(OwnerListingReviewIndexRequest $request): JsonResponse
    {
        $paginator = $this->reviews->getOwnerReviews(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($paginator->items()),
            'pagination' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function respond(
        StoreListingReviewResponseRequest $request,
        ListingReview $review,
    ): JsonResponse {
        Gate::authorize('respond', $review);

        $response = $this->reviews->respondToReview(
            $request->user(),
            $review,
            $request->validated('content'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre réponse a été enregistrée.',
            'data' => [
                'content' => $response->content,
                'created_at' => $response->created_at?->toISOString(),
                'updated_at' => $response->updated_at?->toISOString(),
            ],
        ]);
    }
}
