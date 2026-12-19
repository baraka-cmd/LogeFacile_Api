<?php

namespace App\Http\Controllers\Api\Visit;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Visit\CancelVisitRequest;
use App\Http\Requests\Api\Visit\DeclineVisitProposalRequest;
use App\Http\Requests\Api\Visit\ProposeVisitTimeRequest;
use App\Http\Requests\Api\Visit\RejectVisitRequest;
use App\Http\Requests\Api\Visit\StoreVisitRequest;
use App\Http\Requests\Api\Visit\VisitIndexRequest;
use App\Http\Requests\Api\Visit\MarkVisitNoShowRequest;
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

    public function tenantIndex(VisitIndexRequest $request): JsonResponse
    {
        return $this->indexFor($request, 'tenant_id');
    }

    public function ownerIndex(VisitIndexRequest $request): JsonResponse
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
            $this->visits->reject($visit, $request->user(), $request->validated('reason')),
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

    public function declineProposal(DeclineVisitProposalRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('declineProposal', $visit);

        return $this->success(
            $this->visits->declineProposal($visit, $request->user(), $request->validated('reason')),
            'La proposition de créneau a été refusée.',
        );
    }

    public function cancel(CancelVisitRequest $request, Visit $visit): JsonResponse
    {
        Gate::authorize('cancel', $visit);

        return $this->success(
            $this->visits->cancel($visit, $request->user(), $request->validated('reason')),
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

    private function indexFor(VisitIndexRequest $request, string $participantColumn): JsonResponse
    {
        $filters = $request->validated();
        $participantId = $request->user()->id;

        $baseQuery = Visit::query()->where($participantColumn, $participantId);
        $summary = $this->summaryFor(clone $baseQuery, $participantColumn);

        $query = (clone $baseQuery)->with([
            'listing.image',
            'tenant.profile',
            'owner.profile',
            'proposer.profile',
        ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['listing_id'])) {
            $query->where('listing_id', $filters['listing_id']);
        }

        if (! empty($filters['search']) && empty($filters['q'])) {
            $filters['q'] = $filters['search'];
        }

        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($builder) use ($term) {
                $builder->where('reference', 'like', "%{$term}%")
                    ->orWhereHas('listing', function ($listing) use ($term) {
                        $listing->where('title', 'like', "%{$term}%")
                            ->orWhere('neighborhood', 'like', "%{$term}%");
                    })
                    ->orWhereHas('tenant.profile', function ($profile) use ($term) {
                        $profile->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%");
                    })
                    ->orWhereHas('tenant', fn ($tenant) => $tenant->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('owner.profile', function ($profile) use ($term) {
                        $profile->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%");
                    })
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', "%{$term}%"));
            });
        }

        $appointmentDate = "CASE
            WHEN status IN ('confirmed', 'completed', 'no_show', 'cancelled')
                AND scheduled_at IS NOT NULL THEN scheduled_at
            WHEN status IN ('awaiting_tenant_confirmation', 'reschedule_pending')
                AND proposed_for IS NOT NULL THEN proposed_for
            ELSE requested_for
        END";
        $dateExpression = ($filters['date_field'] ?? 'appointment') === 'requested'
            ? 'created_at'
            : $appointmentDate;

        if (($filters['period'] ?? null) === 'today') {
            $query->where('status', 'confirmed')->whereDate('scheduled_at', now()->toDateString());
        } elseif (($filters['period'] ?? null) === 'upcoming') {
            $query->where('status', 'confirmed')->where('scheduled_at', '>', now());
        } elseif (($filters['period'] ?? null) === 'past') {
            $query->where(function ($builder) {
                $builder->whereIn('status', ['completed', 'no_show', 'cancelled', 'rejected', 'expired'])
                    ->orWhere(function ($confirmed) {
                        $confirmed->where('status', 'confirmed')->where('scheduled_at', '<', now());
                    });
            });
        }

        if (! empty($filters['date_from'])) {
            $query->whereRaw("DATE({$dateExpression}) >= ?", [$filters['date_from']]);
        }
        if (! empty($filters['date_to'])) {
            $query->whereRaw("DATE({$dateExpression}) <= ?", [$filters['date_to']]);
        }

        if (($filters['category'] ?? null) === 'action_required') {
            $query->where(function ($builder) use ($participantColumn) {
                if ($participantColumn === 'owner_id') {
                    $builder->where('status', 'pending')
                        ->orWhere(function ($reschedule) {
                            $reschedule->where('status', 'reschedule_pending')
                                ->whereColumn('proposed_by', '!=', 'owner_id');
                        });
                } else {
                    $builder->where('status', 'awaiting_tenant_confirmation')
                        ->orWhere(function ($reschedule) {
                            $reschedule->where('status', 'reschedule_pending')
                                ->whereColumn('proposed_by', '!=', 'tenant_id');
                        });
                }
            });
        } elseif (($filters['category'] ?? null) === 'pending') {
            $query->whereIn('status', [
                'pending',
                'awaiting_tenant_confirmation',
                'reschedule_pending',
            ]);
        } elseif (($filters['category'] ?? null) === 'confirmed') {
            $query->where('status', 'confirmed');
        } elseif (($filters['category'] ?? null) === 'today') {
            $query->where('status', 'confirmed')
                ->whereDate('scheduled_at', now()->toDateString());
        } elseif (($filters['category'] ?? null) === 'upcoming') {
            $query->where('status', 'confirmed')->where('scheduled_at', '>', now());
        } elseif (($filters['category'] ?? null) === 'completed') {
            $query->whereIn('status', ['completed', 'no_show']);
        } elseif (($filters['category'] ?? null) === 'history') {
            $query->whereIn('status', ['rejected', 'cancelled', 'expired', 'completed', 'no_show']);
        }

        $sort = $filters['sort'] ?? 'newest';
        $direction = match ($sort) {
            'oldest', 'appointment_asc' => 'asc',
            'appointment_desc' => 'desc',
            default => (($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc'),
        };
        if (in_array($sort, ['appointment', 'appointment_asc', 'appointment_desc'], true)) {
            $query->orderByRaw("{$appointmentDate} {$direction}");
        } else {
            $query->orderBy('created_at', $direction);
        }

        $visits = $query->orderBy('id', 'desc')
            ->paginate(
                (int) ($filters['per_page'] ?? 20),
                ['*'],
                'page',
                (int) ($filters['page'] ?? 1),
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
            'summary' => $summary,
        ]);
    }

    private function summaryFor($query, string $participantColumn): array
    {
        $today = now()->toDateString();
        $now = now();

        $counts = $query->selectRaw("
            COALESCE(SUM(CASE WHEN status IN ('pending', 'awaiting_tenant_confirmation', 'reschedule_pending') THEN 1 ELSE 0 END), 0) AS in_progress,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_action,
            COALESCE(SUM(CASE WHEN status = 'awaiting_tenant_confirmation' THEN 1 ELSE 0 END), 0) AS tenant_confirmation,
            COALESCE(SUM(CASE WHEN status = 'reschedule_pending' AND proposed_by <> {$participantColumn} THEN 1 ELSE 0 END), 0) AS reschedule_action,
            COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed,
            COALESCE(SUM(CASE WHEN status = 'confirmed' AND DATE(scheduled_at) = ? THEN 1 ELSE 0 END), 0) AS today,
            COALESCE(SUM(CASE WHEN status = 'confirmed' AND scheduled_at > ? THEN 1 ELSE 0 END), 0) AS upcoming,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed,
            COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled,
            COALESCE(SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END), 0) AS no_show,
            COALESCE(SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected,
            COALESCE(SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END), 0) AS expired
        ", [$today, $now])->first();

        return [
            'in_progress' => (int) $counts->in_progress,
            'pending_action' => (int) $counts->pending_action,
            'tenant_confirmation' => (int) $counts->tenant_confirmation,
            'reschedule_action' => (int) $counts->reschedule_action,
            'confirmed' => (int) $counts->confirmed,
            'today' => (int) $counts->today,
            'upcoming' => (int) $counts->upcoming,
            'completed' => (int) $counts->completed,
            'cancelled' => (int) $counts->cancelled,
            'no_show' => (int) $counts->no_show,
            'rejected' => (int) $counts->rejected,
            'expired' => (int) $counts->expired,
        ];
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
