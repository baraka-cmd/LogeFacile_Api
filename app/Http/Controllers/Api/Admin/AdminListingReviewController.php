<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListingReview\ResolveListingReviewReportRequest;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Admin\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminListingReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasAnyPermission(['admin.reviews.view', 'admin.reviews.moderate']),
            403,
        );

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:published,hidden,pending,rejected,removed'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'reported' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ListingReview::query()
            ->with([
                'listing' => fn ($listings) => $listings->withTrashed()->with('image'),
                'tenant.profile',
                'visit',
                'images',
                'response',
            ])
            ->withCount([
                'reports',
                'reports as open_reports_count' => fn ($reports) => $reports->where('status', 'open'),
            ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (($filters['reported'] ?? false) === true) {
            $query->whereHas('reports', fn ($reports) => $reports->where('status', 'open'));
        }
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhereHas('listing', fn ($listings) => $listings
                        ->withTrashed()
                        ->where('title', 'like', "%{$search}%"))
                    ->orWhereHas('tenant', fn ($tenants) => $tenants
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $reviews = $query->latest()->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

        return response()->json([
            'success' => true,
            'data' => \App\Http\Resources\Api\Listing\ListingReviewResource::collection($reviews->items()),
            'pagination' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'has_more' => $reviews->hasMorePages(),
            ],
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasAnyPermission(['admin.reviews.view', 'admin.reviews.moderate', 'moderate-review']),
            403,
        );

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:open,resolved'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ListingReviewReport::query()
            ->with([
                'owner:id,name',
                'review:id,listing_id,tenant_id,rating,title,content,status,created_at',
                'review.listing' => fn ($listings) => $listings->withTrashed()
                    ->select(['id', 'title', 'neighborhood', 'owner_id']),
                'review.tenant:id,name',
            ])
            ->latest();

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $reports = $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );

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
        abort_unless(
            $request->user()->isAdmin()
            || $request->user()->hasAnyPermission(['admin.reviews.moderate', 'moderate-review']),
            403,
        );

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

            $oldReport = $lockedReport->only(['status', 'admin_note', 'resolved_at']);
            $oldReviewStatus = $review->status;
            $lockedReport->update([
                'status' => 'resolved',
                'admin_note' => $request->validated('admin_note'),
                'resolved_at' => now(),
            ]);

            AdminLog::log(
                $request->user(),
                'resolve_listing_review_report',
                'reviews',
                'Traitement du signalement d’avis #'.$lockedReport->id,
                ['report' => $oldReport, 'review_status' => $oldReviewStatus],
                [
                    'report_status' => 'resolved',
                    'decision' => $request->validated('decision'),
                    'review_status' => $review->status,
                    'admin_note' => $request->validated('admin_note'),
                ],
            );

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
