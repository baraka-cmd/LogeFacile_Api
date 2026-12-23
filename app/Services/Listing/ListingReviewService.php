<?php

namespace App\Services\Listing;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewResponse;
use App\Models\ListingReviewReport;
use App\Models\ListingReviewResponseRevision;
use App\Models\User;
use App\Models\Visit;
use App\Services\NotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ListingReviewService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Eligibility is always derived from the authenticated tenant and a visit
     * stored by the application; client-supplied visit identifiers are ignored.
     */
    public function eligibility(User $tenant, Listing $listing): array
    {
        $this->assertTenantCanReview($tenant);

        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $alreadyReviewed = ListingReview::query()
            ->where('listing_id', $listing->id)
            ->where('tenant_id', $tenant->id)
            ->exists();

        $hasCompletedVisit = Visit::query()
            ->where('listing_id', $listing->id)
            ->where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->exists();

        $status = $alreadyReviewed
            ? 'already_reviewed'
            : ($hasCompletedVisit ? 'eligible' : 'not_eligible');

        return [
            'can_review' => $status === 'eligible',
            'review_status' => $status,
            'review_experience_type' => $hasCompletedVisit ? 'visit' : null,
        ];
    }

    /**
     * Creates one review per tenant/listing, anchored to the tenant's own
     * completed visit. Files are removed if the database transaction fails.
     *
     * @param array<string, mixed> $validated
     * @param array<int, UploadedFile> $images
     */
    public function createReview(
        User $tenant,
        Listing $listing,
        array $validated,
        array $images = [],
    ): ListingReview {
        $this->assertTenantCanReview($tenant);

        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $storedPaths = [];

        try {
            $review = DB::transaction(function () use (
                $tenant,
                $listing,
                $validated,
                $images,
                &$storedPaths,
            ): ListingReview {
                $alreadyReviewed = ListingReview::query()
                    ->where('listing_id', $listing->id)
                    ->where('tenant_id', $tenant->id)
                    ->exists();

                if ($alreadyReviewed) {
                    throw ValidationException::withMessages([
                        'review' => 'Vous avez déjà donné un avis sur ce logement.',
                    ]);
                }

                $visit = Visit::query()
                    ->where('listing_id', $listing->id)
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'completed')
                    ->orderByDesc('completed_at')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if (! $visit) {
                    throw new HttpException(
                        403,
                        'Un avis est possible uniquement après une visite terminée et vérifiée.',
                    );
                }

                $review = ListingReview::create([
                    'listing_id' => $listing->id,
                    'tenant_id' => $tenant->id,
                    'owner_id' => $listing->owner_id,
                    'visit_id' => $visit->id,
                    'rating' => $validated['rating'],
                    'condition_rating' => $validated['condition_rating'] ?? null,
                    'listing_accuracy_rating' => $validated['listing_accuracy_rating'] ?? null,
                    'location_rating' => $validated['location_rating'] ?? null,
                    'owner_behavior_rating' => $validated['owner_behavior_rating'] ?? null,
                    'value_rating' => $validated['value_rating'] ?? null,
                    'title' => $validated['title'] ?? null,
                    'content' => trim($validated['content']),
                    'status' => 'published',
                ]);

                \App\Models\ListingReviewModerationEvent::create([
                    'listing_review_id' => $review->id,
                    'actor_id' => $tenant->id,
                    'action' => 'published',
                    'old_status' => null,
                    'new_status' => 'published',
                    'reason_code' => 'review_submitted',
                    'created_at' => now(),
                ]);

                foreach ($images as $position => $image) {
                    $path = $image->store('listing-reviews', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Impossible de stocker une image de cet avis.');
                    }
                    $storedPaths[] = $path;
                    $review->images()->create([
                        'image_path' => $path,
                        'position' => $position,
                    ]);
                }

                return $review->load(['tenant.profile', 'images', 'response']);
            });
            try {
                $this->notifications->notifyListingReviewPublished($review);
            } catch (\Throwable $notificationException) {
                Log::warning('listing_review.published_notification_failed', [
                    'review_id' => $review->id,
                    'exception_class' => $notificationException::class,
                ]);
            }

            return $review;
        } catch (QueryException $exception) {
            Storage::disk('local')->delete($storedPaths);
            if (str_contains($exception->getMessage(), 'listing_reviews_tenant_listing_unique')) {
                throw ValidationException::withMessages([
                    'review' => 'Vous avez déjà donné un avis sur ce logement.',
                ]);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }
    }

    /**
     * Public review pages are always scoped to the exact listing. Statistics
     * intentionally use the unfiltered published set, not the current filter.
     *
     * @param array<string, mixed> $filters
     * @return array{reviews: LengthAwarePaginator, stats: array<string, mixed>}
     */
    public function getListingReviews(Listing $listing, array $filters): array
    {
        $baseQuery = ListingReview::query()
            ->where('listing_id', $listing->id)
            ->where('status', 'published');

        $query = (clone $baseQuery)->with(['tenant.profile', 'images', 'response', 'listing']);
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (isset($filters['rating_min'])) {
            $query->where('rating', '>=', $filters['rating_min']);
        }
        if (isset($filters['rating_max'])) {
            $query->where('rating', '<=', $filters['rating_max']);
        }
        if (($filters['with_photos'] ?? false) === true) {
            $query->whereHas('images');
        }

        match ($filters['sort_by'] ?? 'recent') {
            'rating_desc' => $query->orderByDesc('rating')->orderByDesc('created_at')->orderByDesc('id'),
            'rating_asc' => $query->orderBy('rating')->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $reviews = $query->paginate(
            (int) ($filters['per_page'] ?? 10),
            ['*'],
            'page',
            (int) ($filters['page'] ?? 1),
        );
        $distribution = (clone $baseQuery)
            ->selectRaw('rating, COUNT(*) as count')
            ->groupBy('rating')
            ->pluck('count', 'rating');
        $total = (clone $baseQuery)->count();

        return [
            'reviews' => $reviews,
            'stats' => [
                'average_rating' => round((float) ((clone $baseQuery)->avg('rating') ?? 0), 2),
                'total_reviews' => $total,
                'rating_distribution' => collect(range(5, 1))
                    ->mapWithKeys(fn (int $rating) => [$rating => (int) ($distribution[$rating] ?? 0)])
                    ->all(),
                'reviews_with_photos' => (clone $baseQuery)->whereHas('images')->count(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function getOwnerSummary(User $owner): array
    {
        $ownedReviews = ListingReview::query()->whereHas(
            'listing',
            fn ($query) => $query->withTrashed()->where('owner_id', $owner->id),
        );
        $published = (clone $ownedReviews)->where('status', 'published');
        $distribution = (clone $published)
            ->selectRaw('rating, COUNT(*) as aggregate')
            ->groupBy('rating')
            ->pluck('aggregate', 'rating');

        return [
            // total_reviews means every persisted review, not only public reviews.
            'total_reviews' => (clone $ownedReviews)->count(),
            'published_reviews' => (clone $published)->count(),
            'pending_reviews' => (clone $ownedReviews)->where('status', 'pending')->count(),
            'hidden_reviews' => (clone $ownedReviews)->whereIn('status', ['hidden', 'rejected', 'removed'])->count(),
            'average_rating' => round((float) ((clone $published)->avg('rating') ?? 0), 2),
            'unanswered_reviews' => (clone $published)->whereDoesntHave('response')->count(),
            'negative_reviews' => (clone $published)->whereIn('rating', [1, 2])->count(),
            'evaluated_listings' => Listing::withTrashed()
                ->where('owner_id', $owner->id)
                ->whereHas('reviews', fn ($query) => $query->where('status', 'published'))
                ->count(),
            'rating_distribution' => collect(range(5, 1))
                ->mapWithKeys(fn (int $rating) => [$rating => (int) ($distribution[$rating] ?? 0)])
                ->all(),
        ];
    }

    public function getOwnerListings(User $owner, int $perPage = 20, int $page = 1)
    {
        $published = fn ($query) => $query->where('status', 'published');

        return Listing::withTrashed()
            ->where('owner_id', $owner->id)
            ->with('image')
            ->withCount([
                'reviews as reviews_count' => $published,
                'reviews as unanswered_reviews_count' => fn ($query) => $published($query)->whereDoesntHave('response'),
                'reviews as reviews_with_photos_count' => fn ($query) => $published($query)->whereHas('images'),
                'reviews as one_star_reviews_count' => fn ($query) => $published($query)->where('rating', 1),
                'reviews as two_star_reviews_count' => fn ($query) => $published($query)->where('rating', 2),
                'reviews as three_star_reviews_count' => fn ($query) => $published($query)->where('rating', 3),
                'reviews as four_star_reviews_count' => fn ($query) => $published($query)->where('rating', 4),
                'reviews as five_star_reviews_count' => fn ($query) => $published($query)->where('rating', 5),
            ])
            ->withAvg(['reviews as average_rating' => $published], 'rating')
            ->withMax(['reviews as last_review_at' => $published], 'created_at')
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /** @param array<string, mixed> $filters */
    public function getOwnerReviews(User $owner, array $filters): LengthAwarePaginator
    {
        $query = ListingReview::query()
            ->whereHas('listing', fn ($builder) => $builder->withTrashed()->where('owner_id', $owner->id))
            ->with([
                'listing' => fn ($builder) => $builder->withTrashed()->with('image'),
                'tenant.profile',
                'images',
                'response',
            ]);

        if (isset($filters['listing_id'])) {
            $query->where('listing_id', $filters['listing_id']);
        }
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (isset($filters['rating_min'])) {
            $query->where('rating', '>=', $filters['rating_min']);
        }
        if (isset($filters['rating_max'])) {
            $query->where('rating', '<=', $filters['rating_max']);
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
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhereHas('listing', fn ($listing) => $listing->withTrashed()
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('neighborhood', 'like', "%{$search}%"))
                    ->orWhereHas('tenant.profile', fn ($profile) => $profile
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%"))
                    ->orWhereHas('tenant', fn ($tenant) => $tenant
                        ->where('name', 'like', "%{$search}%"));
            });
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                (int) ($filters['per_page'] ?? 15),
                ['*'],
                'page',
                (int) ($filters['page'] ?? 1),
            );
    }

    private function assertTenantCanReview(User $tenant): void
    {
        abort_unless(
            $tenant->isTenant() && ! $tenant->isOwner() && ! $tenant->hasRole('seller'),
            403,
            'La publication des avis est réservée aux locataires.',
        );
    }

    public function getOwnerReviewDetail(User $owner, int $reviewId): ListingReview
    {
        return ListingReview::query()
            ->whereKey($reviewId)
            ->whereHas('listing', fn ($query) => $query->withTrashed()->where('owner_id', $owner->id))
            ->with([
                'listing' => fn ($query) => $query->withTrashed()->with('image'),
                'tenant.profile',
                'images',
                'response',
                'visit',
            ])
            ->firstOrFail();
    }

    public function reportOwnerReview(
        User $owner,
        ListingReview $review,
        string $reason,
        ?string $details,
    ): ListingReviewReport {
        $report = DB::transaction(function () use ($owner, $review, $reason, $details) {
            $report = ListingReviewReport::firstOrCreate(
                [
                    'listing_review_id' => $review->id,
                    'owner_id' => $owner->id,
                ],
                [
                    'reason' => $reason,
                    'details' => $details ? trim($details) : null,
                    'status' => 'open',
                ],
            );

            if ($report->wasRecentlyCreated) {
                \App\Models\ListingReviewModerationEvent::create([
                    'listing_review_id' => $review->id,
                    'listing_review_report_id' => $report->id,
                    'actor_id' => $owner->id,
                    'action' => 'report_submitted',
                    'old_status' => $review->status,
                    'new_status' => $review->status,
                    'reason_code' => $reason,
                    'admin_note' => $details ? trim($details) : null,
                    'created_at' => now(),
                ]);
            }

            return $report;
        });

        try {
            $this->notifications->notifyListingReviewReported($report);
        } catch (\Throwable $notificationException) {
            Log::warning('listing_review.report_notification_failed', [
                'report_id' => $report->id,
                'exception_class' => $notificationException::class,
            ]);
        }

        return $report;
    }

    public function respondToReview(User $owner, ListingReview $review, string $content): ListingReviewResponse
    {
        $response = DB::transaction(function () use ($owner, $review, $content): ListingReviewResponse {
            ListingReview::query()
                ->whereKey($review->id)
                ->lockForUpdate()
                ->firstOrFail();

            $response = ListingReviewResponse::query()
                ->where('listing_review_id', $review->id)
                ->lockForUpdate()
                ->first();

            if ($response) {
                ListingReviewResponseRevision::create([
                    'listing_review_response_id' => $response->id,
                    'owner_id' => $response->owner_id,
                    'content' => $response->content,
                    'created_at' => now(),
                ]);
                $response->update([
                    'owner_id' => $owner->id,
                    'content' => trim($content),
                ]);
                return $response->refresh();
            }

            return ListingReviewResponse::create([
                'listing_review_id' => $review->id,
                'owner_id' => $owner->id,
                'content' => trim($content),
            ]);
        });
        try {
            $this->notifications->notifyListingReviewResponded($review, (int) $response->id);
        } catch (\Throwable $notificationException) {
            Log::warning('listing_review.response_notification_failed', [
                'review_id' => $review->id,
                'response_id' => $response->id,
                'exception_class' => $notificationException::class,
            ]);
        }

        return $response;
    }
}
