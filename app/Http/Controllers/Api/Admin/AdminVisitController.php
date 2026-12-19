<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminVisitIndexRequest;
use App\Http\Resources\Api\Admin\AdminVisitResource;
use App\Models\Visit;
use App\Services\Admin\AdminVisitService;
use Illuminate\Http\JsonResponse;

class AdminVisitController extends Controller
{
    public function __construct(private readonly AdminVisitService $visits) {}

    public function index(AdminVisitIndexRequest $request): JsonResponse
    {
        $result = $this->visits->paginate($request->validated(), $request->user());
        return response()->json([
            'success' => true,
            'data' => AdminVisitResource::collection($result['visits']->items()),
            'summary' => $result['summary'],
            'pagination' => [
                'total' => $result['visits']->total(),
                'current_page' => $result['visits']->currentPage(),
                'last_page' => $result['visits']->lastPage(),
                'per_page' => $result['visits']->perPage(),
                'has_more' => $result['visits']->hasMorePages(),
            ],
        ]);
    }

    public function show(Visit $visit): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new AdminVisitResource($this->visits->find($visit)),
        ]);
    }

    public function history(Visit $visit): JsonResponse
    {
        $visit = $this->visits->find($visit);
        return response()->json([
            'success' => true,
            'data' => AdminVisitResource::make($visit)->resolve(request())['history'],
        ]);
    }
}