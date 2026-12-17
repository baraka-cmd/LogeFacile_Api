<?php

namespace App\Http\Controllers\Api\Visit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Visit\CancelVisitRequest;
use App\Http\Requests\Api\Visit\MarkVisitNoShowRequest;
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

    public function noShow(MarkVisitNoShowRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('markNoShow', $visit);

        return $this->success(
            $this->visits->complete($visit, $request->user(), true, $request->validated()),
            'La visite a été signalée comme non honorée. Le détail est conservé dans son historique.',
        );
    }

    private function indexFor(Request $request, string $ownerColumn): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', Visit::STATUSES)],
            'listing_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:100'],
            'period' => ['sometimes', 'string', 'in:today,upcoming,past'],
            'sort' => ['sometimes', 'string', 'in:newest,oldest,appointment_asc,appointment_desc'],
        ]);

        // The authenticated participant is always the scope boundary.
        // Client-supplied IDs and filters can narrow this scope, never widen it.
        $scope = Visit::query()->where($ownerColumn, $request->user()->id);
        if (! empty($validated['listing_id'])) {
            $scope->where('listing_id', $validated['listing_id']);
        }

        $statsQuery = clone $scope;
        $today = now()->toDateString();
        $actionRequiredStatuses = $ownerColumn === 'owner_id'
            ? ['pending']
            : ['awaiting_tenant_confirmation'];
        $actionRequired = (clone $statsQuery)
            ->where(function ($query) use ($actionRequiredStatuses, $ownerColumn, $request) {
                $query->whereIn('status', $actionRequiredStatuses);
                $query->orWhere(function ($query) use ($ownerColumn, $request) {
                    $query->where('status', 'reschedule_pending')
                        ->where('proposed_by', '!=', $request->user()->id);
                });
            })
            ->count();

        $statusCounts = (clone $statsQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $counts = [
            'action_required' => $actionRequired,
            'proposals_received' => (clone $statsQuery)
                ->where('status', 'reschedule_pending')
                ->where('proposed_by', '!=', $request->user()->id)
                ->count(),
            'confirmed' => (clone $statsQuery)->where('status', 'confirmed')->count(),
            'today' => (clone $statsQuery)
                ->where('status', 'confirmed')
                ->whereDate('scheduled_at', $today)
                ->count(),
            'upcoming' => (clone $statsQuery)
                ->where('status', 'confirmed')
                ->where('scheduled_at', '>', now())
                ->count(),
            'completed' => (clone $statsQuery)->where('status', 'completed')->count(),
            'statuses' => $statusCounts,
        ];

        $query = clone $scope;
        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
            if ($validated['status'] === 'reschedule_pending') {
                // Show only proposals received from the other participant.
                $query->where('proposed_by', '!=', $request->user()->id);
            }
        }
        if (! empty($validated['search'])) {
            $term = trim($validated['search']);
            $query->where(function ($query) use ($term, $ownerColumn) {
                $query->where('reference', 'like', "%{$term}%")
                    ->orWhereHas('listing', fn ($listing) => $listing
                        ->where('title', 'like', "%{$term}%"));

                $participant = $ownerColumn === 'owner_id' ? 'tenant' : 'owner';
                $query->orWhereHas($participant, function ($user) use ($term) {
                    $user->where('name', 'like', "%{$term}%")
                        ->orWhereHas('profile', fn ($profile) => $profile
                            ->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%"));
                });
            });
        }
        if (($validated['period'] ?? null) === 'today') {
            $query->where('status', 'confirmed')->whereDate('scheduled_at', $today);
        } elseif (($validated['period'] ?? null) === 'upcoming') {
            $query->where('status', 'confirmed')->where('scheduled_at', '>', now());
        } elseif (($validated['period'] ?? null) === 'past') {
            $query->where(function ($query) {
                $query->whereIn('status', ['completed', 'no_show', 'cancelled', 'rejected', 'expired'])
                    ->orWhere(function ($query) {
                        $query->where('status', 'confirmed')->where('scheduled_at', '<', now());
                    });
            });
        }

        $query->with(['listing.image', 'tenant.profile', 'owner.profile']);
        $sort = $validated['sort'] ?? 'newest';
        if ($sort === 'oldest') {
            $query->oldest();
        } elseif ($sort === 'appointment_asc') {
            $query->orderByRaw('COALESCE(scheduled_at, proposed_for, requested_for) ASC');
        } elseif ($sort === 'appointment_desc') {
            $query->orderByRaw('COALESCE(scheduled_at, proposed_for, requested_for) DESC');
        } else {
            $query->latest();
        }

        $visits = $query->paginate(
            (int) ($validated['per_page'] ?? 20),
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
                'per_page' => $visits->perPage(),
                'has_more' => $visits->hasMorePages(),
            ],
            'counts' => $counts,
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
