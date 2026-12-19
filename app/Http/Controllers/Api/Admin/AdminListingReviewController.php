<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListingReview\ResolveListingReviewReportRequest;
use App\Models\ListingReviewReport;
use App\Services\Admin\AdminAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminListingReviewController extends Controller
{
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
            $beforeReviewStatus = $review->status;
            $beforeReportStatus = $lockedReport->status;

            $review->update([
                'status' => $request->validated('decision') === 'hide' ? 'hidden' : 'published',
            ]);

            $lockedReport->update([
                'status' => 'resolved',
                'admin_note' => $request->validated('admin_note'),
                'resolved_at' => now(),
            ]);

            app(AdminAuditService::class)->record(
                request: $request,
                actor: $request->user(),
                action: 'resolve_listing_review_report',
                module: 'listing_reviews',
                target: $lockedReport,
                before: [
                    'report_status' => $beforeReportStatus,
                    'review_status' => $beforeReviewStatus,
                ],
                after: [
                    'report_status' => 'resolved',
                    'review_status' => $review->status,
                ],
                reason: $request->validated('admin_note'),
                description: 'Traitement administratif d’un signalement d’avis immobilier.',
            );

            return [$lockedReport->fresh(), $review->fresh()];
        });

        return response()->json([
            'success' => true,
            'message' => 'Le signalement a été traité.',
            'data' => [
                'report_id' => $result[0]->id,
                'report_status' => $result[0]->status,
                'review_status' => $result[1]->status,
                'resolved_at' => $result[0]->resolved_at?->toISOString(),
            ],
        ]);
    }
}
