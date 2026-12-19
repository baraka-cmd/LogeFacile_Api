<?php

namespace App\\Http\\Controllers\\Api\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Api\\Admin\\ResolveListingReportRequest;
use App\\Http\\Resources\\Api\\Admin\\ListingReportResource;
use App\\Models\\ListingReport;
use App\\Services\\ListingReportService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;

class AdminListingReportController extends Controller
{
    public function __construct(private readonly ListingReportService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:open,in_review,resolved,dismissed'],
            'reason_code' => ['nullable', 'string', 'in:'.implode(',', ListingReport::REASONS)],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $reports = $this->service->paginate($filters);

        return response()->json([
            'success' => true,
            'data' => ListingReportResource::collection($reports->items()),
            'pagination' => [
                'total' => $reports->total(),
                'count' => $reports->count(),
                'per_page' => $reports->perPage(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'has_more' => $reports->hasMorePages(),
            ],
        ]);
    }

    public function show(ListingReport $report): JsonResponse
    {
        $report->load(['listing', 'reporter:id,name', 'assignee:id,name', 'reviewer:id,name']);

        return response()->json([
            'success' => true,
            'data' => new ListingReportResource($report),
        ]);
    }

    public function assign(ListingReport $report, Request $request): JsonResponse
    {
        $report = $this->service->assignToSelf($report, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Signalement attribué à votre compte.',
            'data' => new ListingReportResource($report),
        ]);
    }

    public function resolve(ResolveListingReportRequest $request, ListingReport $report): JsonResponse
    {
        $report = $this->service->resolve($report, $request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Signalement résolu.',
            'data' => new ListingReportResource($report),
        ]);
    }

    public function dismiss(ResolveListingReportRequest $request, ListingReport $report): JsonResponse
    {
        $report = $this->service->resolve($report, $request->user(), $request->validated(), true);

        return response()->json([
            'success' => true,
            'message' => 'Signalement classé sans suite.',
            'data' => new ListingReportResource($report),
        ]);
    }
}
