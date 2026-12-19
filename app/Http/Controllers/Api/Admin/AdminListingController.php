<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminListingIndexRequest;
use App\Http\Requests\Api\Admin\ModerateListingRequest;
use App\Http\Resources\Api\Admin\AdminListingResource;
use App\Http\Resources\Api\Admin\ListingModerationEventResource;
use App\Http\Resources\Api\Admin\ListingReportResource;
use App\Models\Listing;
use App\Services\AdminListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class AdminListingController extends Controller
{
    use AuthorizesRequests;
    public function __construct(private readonly AdminListingService $service)
    {
    }

    public function index(AdminListingIndexRequest $request): JsonResponse
    {
        $this->authorize('adminViewAny', Listing::class);
        $filters = $request->validated();
        $listings = $this->service->paginate($filters);

        return response()->json([
            'success' => true,
            'message' => 'Annonces récupérées.',
            'data' => AdminListingResource::collection($listings->items()),
            'statistics' => $this->service->statistics(),
            'pagination' => [
                'total' => $listings->total(),
                'count' => $listings->count(),
                'per_page' => $listings->perPage(),
                'current_page' => $listings->currentPage(),
                'last_page' => $listings->lastPage(),
                'has_more' => $listings->hasMorePages(),
            ],
        ]);
    }

    public function stats(): JsonResponse
    {
        $this->authorize('adminViewAny', Listing::class);

        return response()->json([
            'success' => true,
            'data' => $this->service->statistics(),
        ]);
    }

    public function show(int $listing): JsonResponse
    {
        $listing = $this->service->findForAdmin($listing);
        $this->authorize('adminView', $listing);
        $listing = $this->service->detail($listing);

        return response()->json([
            'success' => true,
            'message' => 'Annonce récupérée.',
            'data' => new AdminListingResource($listing),
        ]);
    }

    public function history(int $listing): JsonResponse
    {
        $listing = $this->service->findForAdmin($listing);
        $this->authorize('viewHistory', $listing);
        $events = $this->service->history($listing);

        return response()->json([
            'success' => true,
            'data' => ListingModerationEventResource::collection($events->items()),
            'pagination' => [
                'total' => $events->total(),
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'has_more' => $events->hasMorePages(),
            ],
        ]);
    }

    public function reports(int $listing): JsonResponse
    {
        $listing = $this->service->findForAdmin($listing);
        $this->authorize('viewReports', $listing);
        $reports = $this->service->reports($listing);

        return response()->json([
            'success' => true,
            'data' => ListingReportResource::collection($reports->items()),
            'pagination' => [
                'total' => $reports->total(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'has_more' => $reports->hasMorePages(),
            ],
        ]);
    }

    public function moderate(
        ModerateListingRequest $request,
        int $listing,
    ): JsonResponse {
        $listing = $this->service->findForAdmin($listing);
        abort_if($listing->trashed(), 409, 'Une annonce archivée doit être restaurée avant toute décision de modération.');
        $ability = match ($request->validated('action')) {
            'mark_compliant', 'start_review' => 'review',
            'flag' => 'flag',
            'remove' => 'remove',
            'reinstate' => 'reinstate',
        };
        $this->authorize($ability, $listing);

        $listing = $this->service->moderate(
            $listing,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Décision de modération enregistrée.',
            'data' => new AdminListingResource($listing),
        ]);
    }
}
