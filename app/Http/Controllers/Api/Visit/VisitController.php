<?php

namespace App\Http\Controllers\Api\Visit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Visit\CancelVisitRequest;
use App\Http\Requests\Api\Visit\ProposeVisitTimeRequest;
use App\Http\Requests\Api\Visit\RejectVisitRequest;
use App\Http\Requests\Api\Visit\StoreVisitRequest;
use App\Http\Resources\Api\Visit\VisitResource;
use App\Models\Visit;
use App\Services\VisitService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VisitController extends Controller
{
    public function __construct(private readonly VisitService $visits) {}

    public function tenantIndex(Request $request): JsonResponse
    {
        return $this->indexFor($request, 'tenant_id');
    }

    public function ownerIndex(Request $request): JsonResponse
    {
        return $this->indexFor($request, 'owner_id');
    }

    public function store(StoreVisitRequest $request): JsonResponse
    {
        Gate::authorize('create', Visit::class);
        $visit = $this->visits->request($request->user(), $request->validated());

        return $this->success($visit, 'Votre demande de visite a été envoyée.', 201);
    }

    public function show(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('view', $visit);

        return $this->success($this->visits->loadDetails($visit));
    }

    public function accept(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('accept', $visit);

        return $this->success(
            $this->visits->accept($visit, $request->user()),
            'La date proposée a été acceptée. Le locataire doit la confirmer.',
        );
    }

    public function reject(RejectVisitRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('reject', $visit);

        return $this->success(
            $this->visits->reject(
                $visit,
                $request->user(),
                $request->validated('reason'),
            ),
            'La demande de visite a été refusée.',
        );
    }

    public function confirm(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('confirm', $visit);

        return $this->success(
            $this->visits->confirm($visit, $request->user()),
            'Le créneau de visite est confirmé.',
        );
    }

    public function proposeTime(ProposeVisitTimeRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('proposeTime', $visit);
        $data = $request->validated();

        return $this->success(
            $this->visits->proposeTime(
                $visit,
                $request->user(),
                Carbon::parse($data['proposed_for']),
                $data['reason'] ?? null,
            ),
            'Votre proposition a été envoyée à l’autre participant.',
        );
    }

    public function cancel(CancelVisitRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('cancel', $visit);

        return $this->success(
            $this->visits->cancel(
                $visit,
                $request->user(),
                $request->validated('reason'),
            ),
            'La visite a été annulée.',
        );
    }

    public function complete(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('complete', $visit);

        return $this->success(
            $this->visits->complete($visit, $request->user(), false),
            'La visite a été marquée comme terminée.',
        );
    }

    public function noShow(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('markNoShow', $visit);

        return $this->success(
            $this->visits->complete($visit, $request->user(), true),
            'La visite a été marquée comme non honorée.',
        );
    }

    private function indexFor(Request $request, string $ownerColumn): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', Visit::STATUSES)],
            'listing_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = Visit::query()
            ->where($ownerColumn, $request->user()->id)
            ->with(['listing.image', 'tenant.profile', 'owner.profile']);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['listing_id'])) {
            $query->where('listing_id', $validated['listing_id']);
        }

        $visits = $query->latest()->paginate(
            (int) ($validated['per_page'] ?? 50),
            ['*'],
            'page',
            (int) ($validated['page'] ?? 1),
        );

        return response()->json([
            'success' => true,
            'data' => VisitResource::collection($visits->items()),
            'pagination' => [
                'total' => $visits->total(),
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'has_more' => $visits->hasMorePages(),
            ],
        ]);
    }

    private function success(Visit $visit, string $message = 'Visite récupérée.', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new VisitResource($visit),
        ], $status);
    }
}
