<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Listing\StoreListingReportRequest;
use App\Http\Resources\Api\Owner\OwnerListingReportResource;
use App\Models\Listing;
use App\Services\ListingReportService;
use Illuminate\Http\JsonResponse;

class ListingReportController extends Controller
{
    public function store(
        StoreListingReportRequest $request,
        Listing $listing,
        ListingReportService $service,
    ): JsonResponse {
        $report = $service->create(
            $listing,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre signalement a été transmis à la modération.',
            'data' => new OwnerListingReportResource($report),
        ], 201);
    }
}
