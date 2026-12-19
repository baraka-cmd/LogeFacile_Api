<?php

namespace App\\Http\\Controllers\\Api\\Listing;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Api\\Listing\\StoreListingReportRequest;
use App\\Models\\Listing;
use App\\Services\\ListingReportService;
use Illuminate\\Http\\JsonResponse;

class ListingReportController extends Controller
{
    public function __construct(private readonly ListingReportService $service)
    {
    }

    public function store(StoreListingReportRequest $request, Listing $listing): JsonResponse
    {
        $report = $this->service->create(
            $listing,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre signalement a été transmis à l’équipe de modération.',
            'data' => ['id' => $report->id, 'status' => $report->status],
        ], 201);
    }
}
