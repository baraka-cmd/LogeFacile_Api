<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminVisitIndexRequest;
use App\Http\Resources\Api\Admin\AdminVisitResource;
use App\Models\Visit;
use App\Models\Admin\SecurityEvent;
use App\Services\Admin\AdminVisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminVisitController extends Controller
{
    public function __construct(private readonly AdminVisitService $visits) {}

    public function index(AdminVisitIndexRequest $request): JsonResponse
    {
        Gate::authorize('adminViewAny', Visit::class);
        $result = $this->visits->paginate($request->validated(), $request->user());
        return response()->json([
            'success' => true,
            'data' => AdminVisitResource::collection($result['visits']->items())->resolve($request),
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
        Gate::authorize('adminView', $visit);
        SecurityEvent::create([
            'user_id' => request()->user()->id, 'event_type' => 'admin_visit_details_viewed',
            'severity' => 'info', 'description' => 'Consultation du détail d’une visite.',
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(), 'method' => request()->method(),
            'metadata' => ['visit_id' => $visit->id], 'created_at' => now(),
        ]);
        return response()->json([
            'success' => true,
            'data' => (new AdminVisitResource($this->visits->find($visit, request()->user())))->resolve(request()),
        ]);
    }

    public function history(Visit $visit): JsonResponse
    {
        Gate::authorize('adminViewHistory', $visit);
        SecurityEvent::create([
            'user_id' => request()->user()->id, 'event_type' => 'admin_visit_history_viewed',
            'severity' => 'info', 'description' => 'Consultation de l’historique d’une visite.',
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(), 'method' => request()->method(),
            'metadata' => ['visit_id' => $visit->id], 'created_at' => now(),
        ]);
        $visit = $this->visits->find($visit);
        return response()->json([
            'success' => true,
            'data' => AdminVisitResource::make($visit)->resolve(request())['history'],
        ]);
    }
}