<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\ListingResource;
use App\Http\Requests\Api\ListingReview\StoreListingReviewRequest;
use App\Http\Requests\Api\ListingReview\StoreListingReviewResponseRequest;
use App\Http\Resources\Api\Listing\ListingReviewResource;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Services\Listing\ListingReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListingReviewController extends Controller
{
    public function __construct(private readonly ListingReviewService $reviews) {}

    public function index(Request $request, Listing $listing): JsonResponse
    {
        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $filters = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'with_photos' => ['nullable', 'boolean'],
            'sort_by' => ['nullable', Rule::in(['recent', 'rating_desc', 'rating_asc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $baseQuery = ListingReview::query()
            ->where('listing_id', $listing->id)
            ->where('status', 'published');

        $query = (clone $baseQuery)->with([
            'tenant.profile',
            'images',
            'response',
        ]);
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (($filters['with_photos'] ?? false) === true) {
            $query->whereHas('images');
        }
        match ($filters['sort_by'] ?? 'recent') {
            'rating_desc' => $query->orderByDesc('rating')->orderByDesc('created_at')->orderByDesc('id'),
            'rating_asc' => $query->orderBy('rating')->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $perPage = (int) ($filters['per_page'] ?? 10);
        $reviews = $query->paginate($perPage, ['*'], 'page', (int) ($filters['page'] ?? 1));
        $distribution = (clone $baseQuery)
            ->selectRaw('rating, COUNT(*) as count')
            ->groupBy('rating')
            ->pluck('count', 'rating');
        $total = (clone $baseQuery)->count();

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($reviews->items()),
            'stats' => [
                'average_rating' => round((float) ((clone $baseQuery)->avg('rating') ?? 0), 2),
                'total_reviews' => $total,
                'rating_distribution' => collect(range(5, 1))
                    ->mapWithKeys(fn (int $rating) => [$rating => (int) ($distribution[$rating] ?? 0)])
                    ->all(),
                'reviews_with_photos' => (clone $baseQuery)->whereHas('images')->count(),
            ],
            'pagination' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'has_more' => $reviews->hasMorePages(),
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
        $reviews = ListingReview::query()
            ->whereHas('listing', fn ($query) => $query->where('owner_id', $request->user()->id))
            ->where('status', 'published');

        $total = (clone $reviews)->count();

        return response()->json([
            'success' => true,
            'data' => [
                'total_reviews' => $total,
                'average_rating' => round((float) ((clone $reviews)->avg('rating') ?? 0), 2),
                'published_reviews' => $total,
                'unanswered_reviews' => (clone $reviews)->whereDoesntHave('response')->count(),
            ],
        ]);
    }

    public function ownerListings(Request $request): JsonResponse
    {
        $listings = Listing::query()
            ->where('owner_id', $request->user()->id)
            ->with('image')
            ->withCount([
                'reviews as reviews_count' => fn ($query) => $query->where('status', 'published'),
                'reviews as unanswered_reviews_count' => fn ($query) => $query
                    ->where('status', 'published')
                    ->whereDoesntHave('response'),
            ])
            ->withAvg([
                'reviews as average_rating' => fn ($query) => $query->where('status', 'published'),
            ], 'rating')
            ->latest()
            ->get();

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

    public function ownerIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'listing_id' => ['nullable', 'integer'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'with_photos' => ['nullable', 'boolean'],
            'has_response' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = ListingReview::query()
            ->whereHas('listing', fn ($builder) => $builder->where('owner_id', $request->user()->id))
            ->with(['listing.image', 'tenant.profile', 'images', 'response']);
        if (isset($filters['listing_id'])) {
            $query->where('listing_id', $filters['listing_id']);
        }
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (($filters['with_photos'] ?? false) === true) {
            $query->whereHas('images');
        }
        if (isset($filters['has_response'])) {
            $filters['has_response']
                ? $query->whereHas('response')
                : $query->whereDoesntHave('response');
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn ($builder) => $builder
                ->where('title', 'like', "%{$search}%")
                ->orWhere('content', 'like', "%{$search}%"));
        }

        $reviews = $query->latest()
            ->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($reviews->items()),
            'listings' => collect($reviews->items())->map(fn (ListingReview $review) => [
                'id' => $review->listing->id,
                'title' => $review->listing->title,
                'neighborhood' => $review->listing->neighborhood,
                'photo_url' => $review->listing->image?->url,
            ])->unique('id')->values(),
            'pagination' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'has_more' => $reviews->hasMorePages(),
            ],
        ]);
    }

    public function respond(
        StoreListingReviewResponseRequest $request,
        ListingReview $review,
    ): JsonResponse {
        $this->authorize('respond', $review);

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
