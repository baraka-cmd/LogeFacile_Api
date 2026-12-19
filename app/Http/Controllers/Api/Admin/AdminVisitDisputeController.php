<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\ResolveVisitDisputeRequest;
use App\Models\User;
use App\Models\VisitDispute;
use App\Models\VisitDisputeEvidence;
use App\Services\VisitDisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminVisitDisputeController extends Controller
{
    public function __construct(private readonly VisitDisputeService $disputes) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(VisitDispute::STATUSES)],
            'category' => ['nullable', Rule::in(VisitDispute::CATEGORIES)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = VisitDispute::query()->with(['visit.listing', 'opener', 'assignee', 'subject'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['assigned_to'] ?? null, fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($filters['search'] ?? null, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('description', 'like', '%'.$term.'%')
                        ->orWhereHas('visit', fn ($v) => $v->where('reference', 'like', '%'.$term.'%'));
                });
            });
        $rows = $query->latest()->paginate($filters['per_page'] ?? 25);
        return response()->json([
            'success' => true, 'data' => $rows->items(),
            'pagination' => ['total' => $rows->total(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'has_more' => $rows->hasMorePages()],
        ]);
    }

    public function show(VisitDispute $dispute): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $dispute->load([
            'visit.listing', 'visit.tenant.profile', 'visit.owner.profile',
            'visit.histories.actor.profile', 'opener', 'subject', 'assignee', 'resolver',
            'messages.sender', 'messages.recipient', 'evidences.submitter', 'events.actor',
        ])]);
    }

    public function assign(Request $request, VisitDispute $dispute): JsonResponse
    {
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', 'exists:users,id']]);
        $assignee = isset($data['assigned_to']) ? User::findOrFail($data['assigned_to']) : null;
        $result = $this->disputes->assign($dispute, $request->user(), $assignee);
        return response()->json(['success' => true, 'data' => $result]);
    }

    public function requestExplanation(Request $request, VisitDispute $dispute): JsonResponse
    {
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'exists:users,id'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            'response_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);
        $message = $this->disputes->requestExplanation(
            $dispute, $request->user(), User::findOrFail($data['recipient_id']),
            $data['body'], $data['response_hours'] ?? 72,
        );
        return response()->json(['success' => true, 'data' => $message], 201);
    }

    public function messages(VisitDispute $dispute): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $dispute->messages()->with(['sender', 'recipient'])->get()]);
    }

    public function resolve(ResolveVisitDisputeRequest $request, VisitDispute $dispute): JsonResponse
    {
        $data = $request->validated();
        $result = $this->disputes->resolve($dispute, $request->user(), $data['resolution'], $data['reason']);
        return response()->json(['success' => true, 'message' => 'La décision a été enregistrée.', 'data' => $result]);
    }

    public function escalate(Request $request, VisitDispute $dispute): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'recipient_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $recipient = isset($data['recipient_id']) ? User::findOrFail($data['recipient_id']) : null;
        return response()->json(['success' => true, 'data' => $this->disputes->escalate($dispute, $request->user(), $recipient, $data['reason'])]);
    }

    public function downloadEvidence(VisitDispute $dispute, VisitDisputeEvidence $evidence)
    {
        abort_unless($evidence->dispute_id === $dispute->id, 404);
        return $this->disputes->download($evidence);
    }
}