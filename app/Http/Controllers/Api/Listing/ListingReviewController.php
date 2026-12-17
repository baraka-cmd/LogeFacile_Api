<?php

namespace App\Http\Controllers\Api\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Listing\ListingResource;
use App\Http\Resources\Api\Listing\ListingReviewResource;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewResponse;
use App\Models\Visit;
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ListingReviewController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request, Listing $listing): JsonResponse
    {
        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $filters = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'experience_type' => ['nullable', Rule::in(['visit'])],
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
            'rating_desc' => $query->orderByDesc('rating')->latest(),
            'rating_asc' => $query->orderBy('rating')->latest(),
            default => $query->latest(),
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
        $tenant = $request->user();
        $existing = ListingReview::query()
            ->where('listing_id', $listing->id)
            ->where('tenant_id', $tenant->id)
            ->exists();
        $completedVisit = Visit::query()
            ->where('listing_id', $listing->id)
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->latest('completed_at')
            ->first();

        $status = $existing
            ? 'already_reviewed'
            : ($completedVisit ? 'eligible' : 'not_eligible');

        return response()->json([
            'success' => true,
            'data' => [
                'can_review' => $status === 'eligible',
                'review_status' => $status,
                'review_experience_type' => $completedVisit ? 'visit' : null,
            ],
        ]);
    }

    public function store(Request $request, Listing $listing): JsonResponse
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'condition_rating' => ['nullable', 'integer', 'between:1,5'],
            'listing_accuracy_rating' => ['nullable', 'integer', 'between:1,5'],
            'location_rating' => ['nullable', 'integer', 'between:1,5'],
            'owner_behavior_rating' => ['nullable', 'integer', 'between:1,5'],
            'value_rating' => ['nullable', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'content' => ['required', 'string', 'min:5', 'max:2000'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ]);

        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $tenant = $request->user();
        $paths = [];
        try {
            $review = DB::transaction(function () use (
                $validated,
                $listing,
                $tenant,
                $request,
                &$paths,
            ) {
                if (ListingReview::query()
                    ->where('listing_id', $listing->id)
                    ->where('tenant_id', $tenant->id)
                    ->exists()) {
                    abort(422, 'Vous avez déjà donné un avis sur ce logement.');
                }

                $visit = Visit::query()
                    ->where('listing_id', $listing->id)
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'completed')
                    ->latest('completed_at')
                    ->first();
                if (! $visit) {
                    abort(403, 'Un avis est possible uniquement après une visite terminée et vérifiée.');
                }

                $review = ListingReview::create([
                    'listing_id' => $listing->id,
                    'tenant_id' => $tenant->id,
                    'visit_id' => $visit->id,
                    'rating' => $validated['rating'],
                    'condition_rating' => $validated['condition_rating'] ?? null,
                    'listing_accuracy_rating' => $validated['listing_accuracy_rating'] ?? null,
                    'location_rating' => $validated['location_rating'] ?? null,
                    'owner_behavior_rating' => $validated['owner_behavior_rating'] ?? null,
                    'value_rating' => $validated['value_rating'] ?? null,
                    'title' => $validated['title'] ?? null,
                    'content' => $validated['content'],
                    'status' => 'published',
                ]);

                foreach ($request->file('images', []) as $position => $image) {
                    $path = $image->store('listing-reviews', 'public');
                    $paths[] = $path;
                    $review->images()->create([
                        'image_path' => $path,
                        'position' => $position,
                    ]);
                }

                return $review;
            });
        } catch (QueryException $exception) {
            foreach ($paths as $path) {
                Storage::disk('public')->delete($path);
            }
            if (str_contains($exception->getMessage(), 'listing_reviews_tenant_listing_unique')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous avez déjà donné un avis sur ce logement.',
                ], 422);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            foreach ($paths as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        $this->notifications->notifyListingReviewPublished($review);

        return response()->json([
            'success' => true,
            'message' => 'Votre avis a été publié.',
            'data' => new ListingReviewResource($review->load([
                'tenant.profile',
                'images',
                'response',
            ])),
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

    public function respond(Request $request, ListingReview $review): JsonResponse
    {
        abort_unless($review->listing()->where('owner_id', $request->user()->id)->exists(), 404);
        abort_unless($review->status === 'published', 422, 'Seuls les avis publiés peuvent recevoir une réponse.');

        $validated = $request->validate([
            'content' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $response = ListingReviewResponse::updateOrCreate(
            ['listing_review_id' => $review->id],
            ['owner_id' => $request->user()->id, 'content' => $validated['content']],
        );
        $this->notifications->notifyListingReviewResponded($review, (int) $response->id);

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
