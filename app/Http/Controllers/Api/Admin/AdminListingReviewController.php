<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ListingReview\AdminListingReviewIndexRequest;
use App\Http\Requests\Api\Admin\ListingReview\AdminListingReviewReportIndexRequest;
use App\Http\Requests\Api\Admin\ListingReview\ModerateListingReviewRequest;
use App\Http\Requests\Api\Admin\ListingReview\ResolveListingReviewReportRequest;
use App\Http\Resources\Api\Admin\ListingReviewHistoryResource;
use App\Http\Resources\Api\Admin\ListingReviewReportResource;
use App\Http\Resources\Api\Admin\ListingReviewResource;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Services\Admin\AdminListingReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminListingReviewController extends Controller
{
    public function __construct(private readonly AdminListingReviewService $reviews) {}

    public function index(AdminListingReviewIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $paginator = $this->reviews->reviews($filters);

        return response()->json([
            'success' => true,
            'data' => ListingReviewResource::collection($paginator->items())->resolve($request),
            'statistics' => $this->reviews->statistics(),
            'pagination' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function show(ListingReview $review): JsonResponse
    {
        Gate::authorize('viewAdmin', $review);
        $review = $this->reviews->detail($review->id);
        if (! Gate::allows('viewReports', $review)) {
            $review->unsetRelation('reports');
        }

        return response()->json([
            'success' => true,
            'data' => (new ListingReviewResource($review))->resolve(request()),
        ]);
    }

    public function history(ListingReview $review): JsonResponse
    {
        Gate::authorize('viewHistory', $review);
        $review = $this->reviews->detail($review->id);

        return response()->json([
            'success' => true,
            'data' => ListingReviewHistoryResource::collection(
                $review->moderationEvents()->with('actor')->get(),
            )->resolve(request()),
        ]);
    }

    public function reportsForReview(ListingReview $review): JsonResponse
    {
        Gate::authorize('viewReports', $review);
        $reports = $review->reports()
            ->with(['reporter.profile', 'moderationEvents.actor.profile', 'review.tenant.profile', 'review.owner.profile', 'review.listing'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => ListingReviewReportResource::collection($reports)->resolve(request()),
        ]);
    }

    public function reports(AdminListingReviewReportIndexRequest $request): JsonResponse
    {
        $paginator = $this->reviews->reports($request->validated());

        return response()->json([
            'success' => true,
            'data' => ListingReviewReportResource::collection($paginator->items())->resolve($request),
            'pagination' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function reportDetail(ListingReviewReport $report): JsonResponse
    {
        $report->loadMissing('review');
        Gate::authorize('viewReports', $report->review);
        $report = $this->reviews->reportDetail($report->id);

        return response()->json([
            'success' => true,
            'data' => (new ListingReviewReportResource($report))->resolve(request()),
        ]);
    }

    public function resolve(
        ResolveListingReviewReportRequest $request,
        ListingReviewReport $report,
    ): JsonResponse {
        $report->loadMissing('review');
        if ($request->validated('decision') === 'hide') {
            Gate::authorize('hide', $report->review);
        } elseif ($request->validated('decision') === 'keep' && $report->review->status === 'hidden') {
            Gate::authorize('restore', $report->review);
        } else {
            Gate::authorize('moderate', $report->review);
        }

        $result = $this->reviews->resolveReport(
            $report->id,
            $request->user(),
            $request->validated('decision'),
            $request->validated('reason_code'),
            $request->validated('admin_note'),
        );

        return response()->json([
            'success' => true,
            'message' => 'Le signalement a été traité.',
            'data' => [
                'report_id' => $result['report']->id,
                'report_status' => $result['report']->status,
                'review_id' => $result['review']->id,
                'review_status' => $result['review']->status,
                'resolved_at' => $result['report']->resolved_at?->toISOString(),
            ],
        ]);
    }

    public function moderate(
        ModerateListingReviewRequest $request,
        ListingReview $review,
    ): JsonResponse {
        $action = $request->validated('action');
        if ($action === 'hide') {
            Gate::authorize('hide', $review);
        } elseif ($action === 'restore') {
            Gate::authorize('restore', $review);
        } else {
            Gate::authorize('moderate', $review);
        }

        $review = $this->reviews->moderate(
            $review->id,
            $request->user(),
            $action,
            $request->validated('reason_code'),
            $request->validated('admin_note'),
        );

        return response()->json([
            'success' => true,
            'message' => 'La décision de modération a été enregistrée.',
            'data' => [
                'review_id' => $review->id,
                'publication_status' => $review->status,
                'updated_at' => $review->updated_at?->toISOString(),
            ],
        ]);
    }
}
