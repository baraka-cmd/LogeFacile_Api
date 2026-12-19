<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ResolveVisitDisputeRequest;
use App\Models\User;
use App\Models\VisitDispute;
use App\Models\VisitDisputeEvidence;
use App\Models\Visit;
use App\Models\Admin\SecurityEvent;
use App\Services\Admin\AdminVisitService;
use App\Services\VisitDisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

class AdminVisitDisputeController extends Controller
{
    public function __construct(
        private readonly VisitDisputeService $disputes,
        private readonly AdminVisitService $visits,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', VisitDispute::class);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(VisitDispute::STATUSES)],
            'category' => ['nullable', Rule::in(VisitDispute::CATEGORIES)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'visit_id' => ['nullable', 'integer', 'exists:visits,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = VisitDispute::query()->with(['visit.listing', 'visit.tenant.profile', 'visit.owner.profile', 'opener', 'assignee', 'subject', 'messages' => fn ($q) => $q->whereIn('message_type', ['request', 'evidence_request'])->whereNull('responded_at')->whereNotNull('response_due_at')->orderBy('response_due_at')])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['assigned_to'] ?? null, fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($filters['visit_id'] ?? null, fn ($q, $v) => $q->where('visit_id', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($filters['search'] ?? null, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('description', 'like', '%'.$term.'%')
                        ->orWhereHas('visit', fn ($v) => $v->where('reference', 'like', '%'.$term.'%')
                            ->orWhereHas('listing', fn ($l) => $l->where('title', 'like', '%'.$term.'%'))
                            ->orWhereHas('tenant', fn ($u) => $u->where('name', 'like', '%'.$term.'%')
                                ->orWhereHas('profile', fn ($p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%')))
                            ->orWhereHas('owner', fn ($u) => $u->where('name', 'like', '%'.$term.'%')
                                ->orWhereHas('profile', fn ($p) => $p->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'))));
                });
            });
        $rows = $query
            ->orderByRaw("CASE WHEN EXISTS (SELECT 1 FROM visit_dispute_messages pending_messages WHERE pending_messages.dispute_id = visit_disputes.id AND pending_messages.message_type IN ('request', 'evidence_request') AND pending_messages.responded_at IS NULL AND pending_messages.response_due_at < ?) THEN 0 ELSE 1 END", [now()])
            ->latest()->paginate($filters['per_page'] ?? 25);
        $items = $rows->getCollection()->map(fn ($d) => [
            'id' => $d->id, 'visit_id' => $d->visit_id,
            'visit_reference' => $d->visit?->reference,
            'listing_title' => $d->visit?->listing?->title,
            'category' => $d->category, 'status' => $d->status,
            'description' => $d->description,
            'opener_name' => $d->opener?->name,
            'tenant_name' => $d->visit?->tenant?->profile?->full_name ?: $d->visit?->tenant?->name,
            'owner_name' => $d->visit?->owner?->profile?->full_name ?: $d->visit?->owner?->name,
            'assignee' => $d->assignee ? ['id' => $d->assignee->id, 'name' => $d->assignee->name] : null,
            'created_at' => $d->created_at?->toISOString(),
            'response_due_at' => in_array($d->status, ['awaiting_response', 'awaiting_evidence'], true)
                ? $d->messages->first()?->response_due_at?->toISOString() : null,
            'is_overdue' => in_array($d->status, ['awaiting_response', 'awaiting_evidence'], true)
                && ($d->messages->first()?->response_due_at?->isPast() ?? false),
        ])->values();
        return response()->json([
            'success' => true, 'data' => $items,
            'pagination' => ['total' => $rows->total(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'has_more' => $rows->hasMorePages()],
        ]);
    }

    public function forVisit(Visit $visit): JsonResponse
    {
        Gate::authorize('adminView', $visit);
        Gate::authorize('viewAny', VisitDispute::class);
        $rows = $visit->disputes()->with(['opener', 'assignee'])->latest()->paginate(20);
        return response()->json([
            'success' => true,
            'data' => $rows->getCollection()->map(fn ($d) => [
                'id' => $d->id, 'category' => $d->category, 'status' => $d->status,
                'description' => $d->description, 'opener_name' => $d->opener?->name,
                'assigned_to' => $d->assigned_to, 'created_at' => $d->created_at?->toISOString(),
            ])->values(),
            'pagination' => ['total' => $rows->total(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage()],
        ]);
    }

    public function open(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('adminView', $visit);
        Gate::authorize('open', VisitDispute::class);
        $data = $request->validate([
            'category' => ['required', Rule::in(VisitDispute::CATEGORIES)],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'subject_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'contested_event_ids' => ['sometimes', 'array', 'max:10'],
            'contested_event_ids.*' => ['integer', 'distinct', 'exists:visit_status_histories,id'],
        ]);
        $dispute = $this->disputes->openByAdmin($visit, $request->user(), $data);
        return response()->json(['success' => true, 'data' => [
            'id' => $dispute->id, 'visit_id' => $dispute->visit_id,
            'category' => $dispute->category, 'status' => $dispute->status,
            'description' => $dispute->description, 'opened_by' => $dispute->opened_by,
            'subject_user_id' => $dispute->subject_user_id, 'created_at' => $dispute->created_at?->toISOString(),
        ]], 201);
    }

    public function show(VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('view', $dispute);
        $dispute->loadMissing('visit');
        Gate::authorize('adminView', $dispute->visit);
        $this->visits->find($dispute->visit, request()->user());
        SecurityEvent::create([
            'user_id' => request()->user()->id, 'event_type' => 'admin_visit_dispute_viewed',
            'severity' => 'info', 'description' => 'Consultation d’un dossier de contestation.',
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(), 'method' => request()->method(),
            'metadata' => ['dispute_id' => $dispute->id], 'created_at' => now(),
        ]);
        $dispute->load([
            'visit.listing', 'visit.tenant.profile', 'visit.owner.profile',
            'visit.histories.actor.profile', 'visit.disputes',
            'opener', 'subject', 'assignee', 'resolver', 'escalatedTo',
            'messages.sender', 'messages.recipient', 'evidences.submitter', 'events.actor',
        ]);
        if (
            method_exists(User::class, 'latestOwnerVerificationCase')
            && (request()->user()->isAdmin()
                || request()->user()->hasAnyPermission(['admin.owners.verification.view']))
        ) {
            $dispute->load('visit.owner.latestOwnerVerificationCase');
        }
        $visitData = (new \App\Http\Resources\Api\Admin\AdminVisitResource($dispute->visit))->resolve(request());
        $data = [
            'id' => $dispute->id, 'visit_id' => $dispute->visit_id,
            'category' => $dispute->category, 'description' => $dispute->description,
            'status' => $dispute->status, 'subject_type' => $dispute->subject_type,
            'subject_user_id' => $dispute->subject_user_id,
            'contested_event_ids' => $dispute->contested_event_ids ?? [],
            'opened_by' => $dispute->opened_by, 'opener_name' => $dispute->opener?->name,
            'assigned_to' => $dispute->assigned_to,
            'assignee_name' => $dispute->assignee?->name,
            'escalated_to' => $dispute->escalated_to,
            'escalated_to_name' => $dispute->escalatedTo?->name,
            'resolution_type' => $dispute->resolution_type,
            'resolution_reason' => $dispute->resolution_reason,
            'resolved_by' => $dispute->resolved_by, 'resolved_at' => $dispute->resolved_at?->toISOString(),
            'visit' => $visitData,
            'evidence_access' => request()->user()?->isAdmin() || request()->user()?->hasAnyPermission(['admin.visit_disputes.view_evidence']),
            'messages' => $dispute->messages->map(fn ($m) => [
                'id' => $m->id, 'sender_id' => $m->sender_id, 'recipient_id' => $m->recipient_id,
                'sender_name' => $m->sender?->name, 'recipient_name' => $m->recipient?->name,
                'response_to_message_id' => $m->response_to_message_id,
                'message_type' => $m->message_type, 'visibility' => $m->visibility,
                'body' => $m->body, 'response_due_at' => $m->response_due_at?->toISOString(),
                'responded_at' => $m->responded_at?->toISOString(), 'created_at' => $m->created_at?->toISOString(),
            ])->values(),
            'evidence_access' => request()->user()?->isAdmin()
                || request()->user()?->hasAnyPermission(['admin.visit_disputes.view_evidence']),
            'evidences' => (request()->user()?->isAdmin() || request()->user()?->hasAnyPermission(['admin.visit_disputes.view_evidence']))
                ? $dispute->evidences->map(fn ($e) => [
                'id' => $e->id, 'submitted_by' => $e->submitted_by,
                'request_message_id' => $e->request_message_id,
                'submitter_name' => $e->submitter?->name, 'original_name' => $e->original_name,
                'mime_type' => $e->mime_type, 'size' => $e->size,
                'created_at' => $e->created_at?->toISOString(),
            ])->values() : [],
            'events' => $dispute->events->map(fn ($e) => [
                'id' => $e->id, 'event_type' => $e->event_type,
                'actor_id' => $e->actor_id, 'actor_name' => $e->actor?->name,
                'old_values' => $e->old_values, 'new_values' => $e->new_values,
                'reason' => $e->reason, 'created_at' => $e->created_at?->toISOString(),
            ])->values(),
            'created_at' => $dispute->created_at?->toISOString(),
            'updated_at' => $dispute->updated_at?->toISOString(),
        ];
        return response()->json(['success' => true, 'data' => $data]);
    }

    public function assign(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('assign', $dispute);
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', 'exists:users,id']]);
        $assignee = isset($data['assigned_to']) ? User::findOrFail($data['assigned_to']) : null;
        $result = $this->disputes->assign($dispute, $request->user(), $assignee);
        return response()->json(['success' => true, 'data' => [
            'id' => $result->id, 'status' => $result->status,
            'assigned_to' => $result->assigned_to, 'assignee_name' => $result->assignee?->name,
        ]]);
    }

    public function requestExplanation(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('requestInformation', $dispute);
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            'response_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);
        $message = $this->disputes->requestExplanation(
            $dispute, $request->user(), User::findOrFail($data['recipient_id']),
            $data['body'], $data['response_hours'] ?? 72,
        );
        return response()->json(['success' => true, 'data' => [
            'id' => $message->id, 'dispute_id' => $message->dispute_id,
            'sender_id' => $message->sender_id, 'recipient_id' => $message->recipient_id,
            'message_type' => $message->message_type, 'body' => $message->body,
            'response_due_at' => $message->response_due_at?->toISOString(),
            'created_at' => $message->created_at?->toISOString(),
        ]], 201);
    }

    public function messages(VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('view', $dispute);
        SecurityEvent::create([
            'user_id' => request()->user()->id, 'event_type' => 'admin_visit_dispute_messages_viewed',
            'severity' => 'info', 'description' => 'Consultation des échanges d’une contestation.',
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(), 'method' => request()->method(),
            'metadata' => ['dispute_id' => $dispute->id], 'created_at' => now(),
        ]);
        return response()->json(['success' => true, 'data' => $dispute->messages()->with(['sender', 'recipient'])->get()->map(fn ($m) => [
            'id' => $m->id, 'sender_id' => $m->sender_id, 'recipient_id' => $m->recipient_id,
            'sender_name' => $m->sender?->name, 'recipient_name' => $m->recipient?->name,
            'message_type' => $m->message_type, 'body' => $m->body,
            'response_due_at' => $m->response_due_at?->toISOString(),
            'responded_at' => $m->responded_at?->toISOString(), 'created_at' => $m->created_at?->toISOString(),
        ])->values()]);
    }

    public function requestEvidence(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('requestInformation', $dispute);
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            'response_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);
        $message = $this->disputes->requestEvidence(
            $dispute, $request->user(), User::findOrFail($data['recipient_id']),
            $data['body'], $data['response_hours'] ?? 72,
        );
        return response()->json(['success' => true, 'data' => [
            'id' => $message->id, 'dispute_id' => $message->dispute_id,
            'sender_id' => $message->sender_id, 'recipient_id' => $message->recipient_id,
            'message_type' => $message->message_type, 'body' => $message->body,
            'response_due_at' => $message->response_due_at?->toISOString(),
            'created_at' => $message->created_at?->toISOString(),
        ]], 201);
    }

    public function dismiss(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('resolve', $dispute);
        $data = $request->validate(['reason' => ['required', 'string', 'min:20', 'max:3000']]);
        $result = $this->disputes->dismiss($dispute, $request->user(), $data['reason']);
        return response()->json(['success' => true, 'data' => [
            'id' => $result->id, 'status' => $result->status,
            'resolution_reason' => $result->resolution_reason,
            'resolved_by' => $result->resolved_by, 'resolved_at' => $result->resolved_at?->toISOString(),
        ]]);
    }

    public function resolve(ResolveVisitDisputeRequest $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('resolve', $dispute);
        $data = $request->validated();
        $result = $this->disputes->resolve(
            $dispute,
            $request->user(),
            $data['resolution'],
            $data['reason'],
            (bool) ($data['notify_participants'] ?? true),
        );
        return response()->json(['success' => true, 'message' => 'La décision a été enregistrée.', 'data' => [
            'id' => $result->id, 'status' => $result->status,
            'resolution_type' => $result->resolution_type,
            'resolution_reason' => $result->resolution_reason,
            'resolved_by' => $result->resolved_by, 'resolved_at' => $result->resolved_at?->toISOString(),
        ]]);
    }

    public function escalationRecipients(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->isAdmin()
                || $request->user()->hasAnyPermission(['admin.visit_disputes.escalate']),
            403
        );

        $recipients = User::query()
            ->where('id', '!=', $request->user()->id)
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (User $user) => $user->isAdmin() && $user->canAccessApplication())
            ->values()
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name]);

        return response()->json(['success' => true, 'data' => $recipients]);
    }

    public function escalate(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('escalate', $dispute);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $recipient = User::findOrFail($data['recipient_id']);
        $result = $this->disputes->escalate($dispute, $request->user(), $recipient, $data['reason']);
        return response()->json(['success' => true, 'data' => [
            'id' => $result->id, 'status' => $result->status,
            'escalated_to' => $result->escalated_to,
            'escalated_to_name' => $result->escalatedTo?->name,
        ]]);
    }

    public function downloadEvidence(VisitDispute $dispute, VisitDisputeEvidence $evidence)
    {
        Gate::authorize('viewEvidence', $dispute);
        abort_unless($evidence->dispute_id === $dispute->id, 404);
        SecurityEvent::create([
            'user_id' => request()->user()->id, 'event_type' => 'admin_visit_dispute_evidence_downloaded',
            'severity' => 'warning', 'description' => 'Téléchargement d’une preuve de contestation de visite.',
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(), 'method' => request()->method(),
            'metadata' => ['dispute_id' => $dispute->id, 'evidence_id' => $evidence->id], 'created_at' => now(),
        ]);
        return $this->disputes->download($evidence);
    }
}