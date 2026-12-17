<?php

namespace App\Services\Listing;

use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewResponse;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ListingReviewService
{
    /**
     * Eligibility is always derived from the authenticated tenant and a visit
     * stored by the application; client-supplied visit identifiers are ignored.
     */
    public function eligibility(User $tenant, Listing $listing): array
    {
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
        if (! $listing->isPublished()) {
            abort(404, 'Annonce introuvable.');
        }

        $storedPaths = [];

        try {
            return DB::transaction(function () use (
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

                foreach ($images as $position => $image) {
                    $path = $image->store('listing-reviews', 'public');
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
        } catch (QueryException $exception) {
            Storage::disk('public')->delete($storedPaths);
            if (str_contains($exception->getMessage(), 'listing_reviews_tenant_listing_unique')) {
                throw ValidationException::withMessages([
                    'review' => 'Vous avez déjà donné un avis sur ce logement.',
                ]);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }
    }

    public function respondToReview(User $owner, ListingReview $review, string $content): ListingReviewResponse
    {
        return ListingReviewResponse::updateOrCreate(
            ['listing_review_id' => $review->id],
            [
                'owner_id' => $owner->id,
                'content' => trim($content),
            ],
        );
    }
}
