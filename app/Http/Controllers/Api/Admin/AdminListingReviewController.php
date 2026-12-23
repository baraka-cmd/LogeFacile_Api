<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListingReview\ResolveListingReviewReportRequest;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Http\Resources\Api\Admin\ListingReviewResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminListingReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:published,pending,hidden,removed'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = ListingReview::query()->with([
            'listing.owner.profile',
            'tenant.profile',
            'images',
            'response.owner.profile',
        ])->withCount([
            'reports',
            'reports as open_reports_count' => fn ($reports) => $reports->where('status', 'open'),
        ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);
            $query->where(function ($builder) use ($term) {
                $builder->where('title', 'like', "%{$term}%")
                    ->orWhere('content', 'like', "%{$term}%")
                    ->orWhereHas('listing', fn ($listing) => $listing->where('title', 'like', "%{$term}%"))
                    ->orWhereHas('tenant', fn ($tenant) => $tenant->where('name', 'like', "%{$term}%"));
            });
        }

        $reviews = $query->latest('created_at')->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($reviews->items())->resolve($request),
            'pagination' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'per_page' => $reviews->perPage(),
                'has_more' => $reviews->hasMorePages(),
            ],
        ]);
    }

    public function show(ListingReview $review): JsonResponse
    {
        $review->load([
            'listing.owner.profile',
            'tenant.profile',
            'images',
            'response.owner.profile',
        ]);

        return response()->json([
            'success' => true,
            'data' => (new ListingReviewResource($review))->resolve(request()),
        ]);
    }

    public function reports(): JsonResponse
    {
        $reports = ListingReviewReport::query()
            ->with([
                'owner:id,name',
                'review:id,listing_id,tenant_id,rating,title,content,status,created_at',
                'review.listing' => fn ($query) => $query->withTrashed()
                    ->select(['id', 'title', 'neighborhood', 'owner_id']),
                'review.tenant:id,name',
            ])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $reports->items(),
            'pagination' => [
                'total' => $reports->total(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'has_more' => $reports->hasMorePages(),
            ],
        ]);
    }

    public function resolve(
        ResolveListingReviewReportRequest $request,
        ListingReviewReport $report,
    ): JsonResponse {
        $result = DB::transaction(function () use ($request, $report) {
            $lockedReport = ListingReviewReport::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $lockedReport->status === 'open',
                409,
                'Ce signalement a déjà été traité.',
            );
            $review = $lockedReport->review()->lockForUpdate()->firstOrFail();

            if ($request->validated('decision') === 'hide') {
                $review->update(['status' => 'hidden']);
            } else {
                $review->update(['status' => 'published']);
            }

            $lockedReport->update([
                'status' => 'resolved',
                'admin_note' => $request->validated('admin_note'),
                'resolved_at' => now(),
            ]);

            return [$lockedReport->fresh(), $review->fresh()];
        });

        return response()->json([
            'success' => true,
            'message' => $result[0]->status === 'resolved'
                ? 'Le signalement a été traité.'
                : 'Le signalement n’a pas pu être traité.',
            'data' => [
                'report_id' => $result[0]->id,
                'report_status' => $result[0]->status,
                'review_status' => $result[1]->status,
                'resolved_at' => $result[0]->resolved_at?->toISOString(),
            ],
        ]);
    }
}
