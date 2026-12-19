<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\Admin\SecurityEvent;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Services\OwnerVerification\OwnerVerificationService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Http\Requests\Api\Admin\AssignOwnerVerificationCaseRequest;
use App\Http\Requests\Api\Admin\ReviewOwnerVerificationDocumentRequest;
use App\Http\Requests\Api\Admin\RequestOwnerVerificationCorrectionRequest;
use App\Http\Requests\Api\Admin\RejectOwnerVerificationCaseRequest;
use App\Http\Requests\Api\Admin\RequestOwnerReverificationRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdminOwnerVerificationController extends Controller
{
    public function __construct(private readonly OwnerVerificationService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', OwnerVerificationCase::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(OwnerVerificationCase::STATUSES)],
            'identity_status' => ['nullable', Rule::in(['pending', 'verified', 'not_established'])],
            'authority_status' => ['nullable', Rule::in(['pending', 'verified', 'not_established'])],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'unassigned' => ['nullable', 'boolean'],
            'submitted_from' => ['nullable', 'date'],
            'submitted_to' => ['nullable', 'date', 'after_or_equal:submitted_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $actor = $request->user();
        $query = OwnerVerificationCase::query()
            ->with([
                'owner' => fn ($owner) => $owner->withCount('listings'),
                'owner.profile',
                'assignedAgent',
            ])
            ->withCount(['documents', 'requests as open_corrections_count' => fn ($q) => $q->where('status', 'open')])
            ->withMax('events', 'created_at');

        $query->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['identity_status'] ?? null, fn (Builder $q, $v) => $q->where('identity_status', $v))
            ->when($filters['authority_status'] ?? null, fn (Builder $q, $v) => $q->where('authority_status', $v))
            ->when($filters['assigned_to'] ?? null, fn (Builder $q, $v) => $q->where('assigned_to', $v))
            ->when(($filters['unassigned'] ?? false) === true, fn (Builder $q) => $q->whereNull('assigned_to'))
            ->when($filters['submitted_from'] ?? null, fn (Builder $q, $v) => $q->whereDate('submitted_at', '>=', $v))
            ->when($filters['submitted_to'] ?? null, fn (Builder $q, $v) => $q->whereDate('submitted_at', '<=', $v))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $q->where(function (Builder $nested) use ($search) {
                    $nested->where('reference', 'like', "%{$search}%")
                        ->orWhereHas('owner', fn (Builder $owner) => $owner
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhereHas('profile', fn (Builder $profile) => $profile->where('phone', 'like', "%{$search}%")));
                });
            });

        $cases = $query->orderByRaw("CASE WHEN status IN ('submitted','resubmitted','under_review','correction_required') THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at')
            ->paginate($filters['per_page'] ?? 20, ['*'], 'page', $filters['page'] ?? 1);

        return response()->json([
            'success' => true,
            'data' => collect($cases->items())->map(fn ($case) => $this->formatCase($case, false, $actor)),
            'pagination' => [
                'total' => $cases->total(),
                'count' => $cases->count(),
                'per_page' => $cases->perPage(),
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'has_more' => $cases->hasMorePages(),
            ],
        ]);
    }

    public function agents()
    {
        Gate::authorize('viewAny', OwnerVerificationCase::class);
        $agents = User::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->where('account_status', 'active')->orWhereNull('account_status'))
            ->whereHas('roles', fn ($q) => $q
                ->whereIn('roles.name', ['admin_staff', 'admin'])
                ->where('roles.is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json(['success' => true, 'data' => $agents]);
    }

    public function stats()
    {
        Gate::authorize('viewAny', OwnerVerificationCase::class);

        $counts = OwnerVerificationCase::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $processedCases = OwnerVerificationCase::query()
            ->whereNotNull('submitted_at')
            ->whereNotNull('decided_at')
            ->get(['submitted_at', 'decided_at']);
        $averageProcessingSeconds = $processedCases->isEmpty()
            ? null
            : (int) round($processedCases->avg(
                fn (OwnerVerificationCase $case) => $case->submitted_at->diffInSeconds($case->decided_at)
            ));

        $byAgent = OwnerVerificationCase::query()
            ->select('assigned_to')
            ->selectRaw('COUNT(*) as total')
            ->whereNotNull('assigned_to')
            ->groupBy('assigned_to')
            ->with('assignedAgent:id,name')
            ->get()
            ->map(fn (OwnerVerificationCase $case) => [
                'agent_id' => $case->assigned_to,
                'agent_name' => $case->assignedAgent?->name,
                'total' => (int) $case->total,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => (int) $counts->sum(),
                'submitted' => (int) ($counts['submitted'] ?? 0),
                'under_review' => (int) ($counts['under_review'] ?? 0),
                'correction_required' => (int) ($counts['correction_required'] ?? 0),
                'resubmitted' => (int) ($counts['resubmitted'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'unassigned' => OwnerVerificationCase::query()->whereNull('assigned_to')
                    ->whereIn('status', ['submitted', 'under_review', 'correction_required', 'resubmitted'])
                    ->count(),
                'identity_pending' => OwnerVerificationCase::query()->where('identity_status', 'pending')->count(),
                'authority_pending' => OwnerVerificationCase::query()->where('authority_status', 'pending')->count(),
                'submitted_last_30_days' => OwnerVerificationCase::query()
                    ->where('submitted_at', '>=', now()->subDays(30))
                    ->count(),
                'average_processing_seconds' => $averageProcessingSeconds,
                'by_agent' => $byAgent,
            ],
        ]);
    }

    public function show(Request $request, OwnerVerificationCase $case)
    {
        $this->assertCaseVisible($request->user(), $case);
        Gate::authorize('view', $case);
        $case->load([
            'owner' => fn ($owner) => $owner->withCount('listings'),
            'owner.profile',
            'assignedAgent',
            'documents.reviewer',
            'requests.requester',
            'requests.document',
        ]);
        $case->loadMax('events', 'created_at');

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function history(Request $request, OwnerVerificationCase $case)
    {
        $this->assertCaseVisible($request->user(), $case);
        Gate::authorize('viewHistory', $case);
        $events = $case->events()->with('actor:id,name')->oldest('id')->paginate(50);

        return response()->json([
            'success' => true,
            'data' => collect($events->items())->map(fn ($event) => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'reason' => $event->reason,
                'metadata' => $event->metadata,
                'actor' => $event->actor ? ['id' => $event->actor->id, 'name' => $event->actor->name] : null,
                'created_at' => $event->created_at?->toIso8601String(),
            ]),
            'pagination' => [
                'total' => $events->total(),
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
            ],
        ]);
    }

    public function assign(AssignOwnerVerificationCaseRequest $request, OwnerVerificationCase $case)
    {
        Gate::authorize('assign', $case);
        $data = $request->validated();
        $case = $this->service->assign($case, $request->user(), $data['assigned_to'] ?? null);

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function startReview(Request $request, OwnerVerificationCase $case)
    {
        Gate::authorize('review', $case);
        $case = $this->service->startReview($case, $request->user());

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function reviewDocument(ReviewOwnerVerificationDocumentRequest $request, OwnerVerificationCase $case, OwnerVerificationDocument $document)
    {
        $this->assertCaseVisible($request->user(), $case);
        Gate::authorize('review', $case);
        if ((int) $document->verification_case_id !== (int) $case->id) {
            $this->recordDeniedAccess($request->user(), [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'document_case_mismatch',
            ]);
            throw new NotFoundHttpException('Document introuvable.');
        }
        if ($document->scan_status !== 'clean') {
            $this->recordDeniedAccess($request->user(), [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'security_scan_not_clean',
            ]);
            abort(409, 'Le document ne peut pas être examiné avant une analyse antivirus réussie.');
        }
        if (!$request->user()->isAdmin() && !$request->user()->hasPermission('admin.owners.verification.documents.view')) {
            $this->recordDeniedAccess($request->user(), [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'missing_document_view_permission',
            ]);
            abort(403);
        }
        Gate::authorize('viewDocument', [$case, $document]);
        Gate::authorize('view', $document);
        $data = $request->validated();
        $case = $this->service->reviewDocument($case, $document, $request->user(), $data['review_status'], $data['reason'] ?? null);

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function requestCorrection(RequestOwnerVerificationCorrectionRequest $request, OwnerVerificationCase $case)
    {
        Gate::authorize('correct', $case);
        $data = $request->validated();
        if (!empty($data['document_id'])) {
            $document = $case->documents()->findOrFail((int) $data['document_id']);
            if (!$request->user()->isAdmin() && !$request->user()->hasPermission('admin.owners.verification.documents.view')) {
                $this->recordDeniedAccess($request->user(), [
                    'case_id' => $case->id,
                    'document_id' => $document->id,
                    'reason' => 'missing_document_view_permission',
                ]);
                abort(403);
            }
            Gate::authorize('viewDocument', [$case, $document]);
            Gate::authorize('view', $document);
        }
        $case = $this->service->requestCorrection(
            $case,
            $request->user(),
            $data['category'],
            trim($data['reason']),
            $data['expected_action'] ?? null,
            isset($data['document_id']) ? (int) $data['document_id'] : null,
            $data['due_at'] ?? null,
        );

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function requestReverification(RequestOwnerReverificationRequest $request, OwnerVerificationCase $case)
    {
        Gate::authorize('view', $case);
        Gate::authorize('reverify', $case);
        $newCase = $this->service->requestReverification(
            $case,
            $request->user(),
            $request->validated()['reason'],
        );

        return response()->json([
            'success' => true,
            'message' => 'Une nouvelle vérification a été créée pour ce propriétaire.',
            'data' => $this->formatCase($newCase, true, $request->user()),
        ], 201);
    }

    public function approve(Request $request, OwnerVerificationCase $case)
    {
        Gate::authorize('approve', $case);
        $case = $this->service->approve($case, $request->user());

        return response()->json(['success' => true, 'message' => 'Dossier immobilier approuvé.', 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function reject(RejectOwnerVerificationCaseRequest $request, OwnerVerificationCase $case)
    {
        Gate::authorize('reject', $case);
        $data = $request->validated();
        $case = $this->service->reject($case, $request->user(), trim($data['reason']));

        return response()->json(['success' => true, 'message' => 'Dossier immobilier rejeté.', 'data' => $this->formatCase($case, true, $request->user())]);
    }

    public function downloadDocument(Request $request, OwnerVerificationCase $case, OwnerVerificationDocument $document)
    {
        $actor = $request->user();
        $this->assertCaseVisible($actor, $case);
        if ((int) $document->verification_case_id !== (int) $case->id) {
            $this->recordDeniedAccess($actor, [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'document_case_mismatch',
            ]);
            throw new NotFoundHttpException('Document introuvable.');
        }
        if ($document->scan_status !== 'clean') {
            $this->recordDeniedAccess($actor, [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'security_scan_not_clean',
            ]);
            abort(409, 'Le document ne peut pas être téléchargé avant une analyse antivirus réussie.');
        }
        Gate::authorize('download', $document);

        return $this->service->streamDocument($case, $document, $actor, true);
    }

    public function document(Request $request, OwnerVerificationCase $case, OwnerVerificationDocument $document)
    {
        $actor = $request->user();
        $this->assertCaseVisible($actor, $case);
        if ((int) $document->verification_case_id !== (int) $case->id) {
            $this->recordDeniedAccess($actor, [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'document_case_mismatch',
            ]);
            throw new NotFoundHttpException('Document introuvable.');
        }
        if ($document->scan_status !== 'clean') {
            $case->events()->create([
                'actor_id' => $actor->id,
                'event_type' => 'document_access_denied',
                'from_status' => $case->status,
                'to_status' => $case->status,
                'reason' => 'security_scan_not_clean',
                'metadata' => ['document_id' => $document->id, 'scan_status' => $document->scan_status],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);
            $this->recordDeniedAccess($actor, [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'security_scan_not_clean',
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Le document n’est pas disponible avant une analyse de sécurité réussie.');
        }
        Gate::authorize('viewDocument', [$case, $document]);
        Gate::authorize('view', $document);
        if (!$actor->isAdmin() && (int) $case->assigned_to !== (int) $actor->id) {
            throw new NotFoundHttpException('Document introuvable.');
        }

        return $this->service->streamDocument($case, $document, $actor);
    }

    private function recordDeniedAccess(User $actor, array $metadata): void
    {
        SecurityEvent::create([
            'user_id' => $actor->id,
            'event_type' => 'owner_verification_access_denied',
            'severity' => 'warning',
            'description' => 'Tentative d’accès refusée à un dossier de vérification immobilière.',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    private function assertCaseVisible(User $actor, OwnerVerificationCase $case): void
    {
        if (!$actor->isAdmin() && !$actor->hasPermission('admin.owners.verification.view')) {
            $this->recordDeniedAccess($actor, [
                'case_id' => $case->id,
                'reason' => 'missing_case_view_permission',
            ]);
            throw new NotFoundHttpException('Dossier introuvable.');
        }
    }

    private function formatCase(OwnerVerificationCase $case, bool $details, ?User $actor = null): array
    {
        $owner = $case->owner;
        $data = [
            'id' => $case->id,
            'reference' => $case->reference,
            'status' => $case->status,
            'representation_type' => $case->representation_type,
            'identity_status' => $case->identity_status,
            'authority_status' => $case->authority_status,
            'submitted_at' => $case->submitted_at?->toIso8601String(),
            'review_started_at' => $case->review_started_at?->toIso8601String(),
            'decided_at' => $case->decided_at?->toIso8601String(),
            'last_activity_at' => $case->events_max_created_at
                ? \Illuminate\Support\Carbon::parse($case->events_max_created_at)->toIso8601String()
                : $case->updated_at?->toIso8601String(),
            'decision_reason' => $case->decision_reason,
            'assigned_agent' => $case->assignedAgent ? [
                'id' => $case->assignedAgent->id,
                'name' => $case->assignedAgent->name,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->name,
                'email' => ($actor?->isAdmin() || $actor?->hasPermission('admin.owners.view'))
                    ? $owner->email
                    : null,
                'phone' => ($actor?->isAdmin() || $actor?->hasPermission('admin.owners.view'))
                    ? $owner->profile?->phone
                    : null,
                'created_at' => $owner->created_at?->toIso8601String(),
                'account_status' => $owner->account_status,
                'is_active' => (bool) $owner->is_active,
                'listings_count' => (int) ($owner->listings_count ?? 0),
            ] : null,
            'documents_count' => $case->documents_count ?? $case->documents->count(),
            'open_corrections_count' => $case->open_corrections_count ?? $case->requests->where('status', 'open')->count(),
        ];

        if ($details) {
            $data['documents'] = $case->documents->map(function ($document) use ($actor, $case) {
                $canAccessDocument = $document->scan_status === 'clean'
                    && $actor !== null
                    && Gate::forUser($actor)->allows('viewDocument', [$case, $document]);

                return [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'category' => $document->category,
                    'original_filename' => $canAccessDocument ? $document->original_filename : null,
                    'mime_type' => $canAccessDocument ? $document->mime_type : null,
                    'file_size' => $canAccessDocument ? $document->file_size : null,
                    'scan_status' => $document->scan_status,
                    'review_status' => $document->review_status,
                    'review_reason' => $canAccessDocument ? $document->review_reason : null,
                    'uploaded_at' => $document->uploaded_at?->toIso8601String(),
                    'reviewed_at' => $document->reviewed_at?->toIso8601String(),
                    'access_available' => $canAccessDocument,
                ];
            })->values();
            $canViewCorrectionDetails = $actor?->isAdmin()
                || $actor?->hasPermission('admin.owners.verification.review')
                || $actor?->hasPermission('admin.owners.verification.correct');

            $data['corrections'] = $case->requests->map(fn ($item) => [
                'id' => $item->id,
                'document_id' => $item->document_id,
                'category' => $item->category,
                'reason' => $canViewCorrectionDetails ? $item->reason : null,
                'expected_action' => $canViewCorrectionDetails ? $item->expected_action : null,
                'status' => $item->status,
                'due_at' => $item->due_at?->toIso8601String(),
                'response_note' => $canViewCorrectionDetails ? $item->response_note : null,
                'responded_at' => $item->responded_at?->toIso8601String(),
                'requester' => $item->requester ? ['id' => $item->requester->id, 'name' => $item->requester->name] : null,
            ])->values();
        }

        return $data;
    }
}
