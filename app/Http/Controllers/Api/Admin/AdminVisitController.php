<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminVisitIndexRequest;
use App\Http\Resources\Api\Admin\AdminVisitResource;
use App\Models\Visit;
use App\Models\Admin\AdminLog;
use App\Models\Admin\Setting;
use App\Services\Admin\AdminVisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminVisitController extends Controller
{
    public function __construct(private readonly AdminVisitService $visits) {}

    public function stats(?Request $request = null): JsonResponse
    {
        $request ??= request();
        $actor = $request->user();
        if ($actor !== null) {
            Gate::authorize('adminViewAny', Visit::class);
        }
        $result = $this->visits->paginate([], $actor);

        $byStatus = Visit::query()
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        $summary = $result['summary'];
        $summary['by_status'] = $byStatus;
        $summary['absence_reported'] = Visit::query()
            ->whereNotNull('no_show_reported_by')
            ->count();
        $responseTargetHours = (int) Setting::get('real_estate.visit_response_target_hours', 24);
        $summary['response_target_hours'] = $responseTargetHours;
        $summary['pending_response_overdue'] = Visit::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours($responseTargetHours))
            ->count();

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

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
        AdminLog::log(request()->user(), 'view_visit_details', 'visits', 'Consultation du détail d’une visite.', null, ['visit_id' => $visit->id]);
        $data = (new AdminVisitResource($this->visits->find($visit, request()->user())))->resolve(request());

        return response()->json([
            'success' => true,
            'data' => $data,
            'history' => $data['history'] ?? [],
        ]);
    }

    public function history(Visit $visit): JsonResponse
    {
        Gate::authorize('adminViewHistory', $visit);
        AdminLog::log(request()->user(), 'view_visit_history', 'visits', 'Consultation de l’historique d’une visite.', null, ['visit_id' => $visit->id]);
        $visit = $this->visits->find($visit);
        return response()->json([
            'success' => true,
            'data' => AdminVisitResource::make($visit)->resolve(request())['history'],
        ]);
    }
}