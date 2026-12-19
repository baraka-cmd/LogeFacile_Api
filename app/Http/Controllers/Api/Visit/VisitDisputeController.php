<?php

namespace App\Http\Controllers\Api\Visit;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\VisitDisputeMessage;
use App\Models\VisitDisputeEvidence;
use App\Services\VisitDisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

class VisitDisputeController extends Controller
{
    public function __construct(private readonly VisitDisputeService $disputes) {}

    public function store(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('view', $visit);
        $data = $request->validate([
            'category' => ['required', Rule::in(VisitDispute::CATEGORIES)],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'contested_event_ids' => ['sometimes', 'array', 'max:10'],
            'contested_event_ids.*' => ['integer', 'distinct', 'exists:visit_status_histories,id'],
        ]);
        $dispute = $this->disputes->open($visit, $request->user(), $data);
        return response()->json(['success' => true, 'data' => [
            'id' => $dispute->id, 'visit_id' => $dispute->visit_id,
            'category' => $dispute->category, 'description' => $dispute->description,
            'status' => $dispute->status, 'created_at' => $dispute->created_at?->toISOString(),
        ]], 201);
    }

    public function forVisit(Request $request, Visit $visit): JsonResponse
    {
        Gate::authorize('view', $visit);
        abort_unless(in_array($request->user()->id, [$visit->tenant_id, $visit->owner_id], true), 403);

        $disputes = $visit->disputes()
            ->with('opener')
            ->latest()
            ->get()
            ->filter(fn (VisitDispute $dispute) => Gate::forUser($request->user())->allows('viewParticipant', $dispute))
            ->map(fn (VisitDispute $dispute) => [
                'id' => $dispute->id,
                'visit_id' => $dispute->visit_id,
                'category' => $dispute->category,
                'description' => $dispute->description,
                'status' => $dispute->status,
                'resolution_type' => $dispute->resolution_type,
                'resolution_reason' => $dispute->resolution_reason,
                'created_at' => $dispute->created_at?->toISOString(),
                'resolved_at' => $dispute->resolved_at?->toISOString(),
            ])->values();

        return response()->json(['success' => true, 'data' => $disputes]);
    }

    public function participantShow(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('viewParticipant', $dispute);
        abort_unless(in_array($request->user()->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true), 403);
        $messages = $dispute->messages()->where(function ($q) use ($request) {
            $q->where('sender_id', $request->user()->id)->orWhere('recipient_id', $request->user()->id);
        })->with(['sender', 'recipient'])->get();
        return response()->json(['success' => true, 'data' => [
            'id' => $dispute->id, 'visit_id' => $dispute->visit_id,
            'category' => $dispute->category, 'description' => $dispute->description,
            'status' => $dispute->status, 'resolution_type' => $dispute->resolution_type,
            'resolution_reason' => $dispute->resolution_reason,
            'created_at' => $dispute->created_at?->toISOString(),
            'messages' => $messages->map(fn ($m) => [
                'id' => $m->id, 'sender_id' => $m->sender_id, 'recipient_id' => $m->recipient_id,
                'message_type' => $m->message_type, 'body' => $m->body,
                'response_due_at' => $m->response_due_at?->toISOString(),
                'responded_at' => $m->responded_at?->toISOString(), 'created_at' => $m->created_at?->toISOString(),
            ])->values(),
            'evidences' => $dispute->evidences()->where('submitted_by', $request->user()->id)->get()->map(fn ($e) => [
                'id' => $e->id, 'request_message_id' => $e->request_message_id,
                'original_name' => $e->original_name,
                'mime_type' => $e->mime_type, 'size' => $e->size,
                'created_at' => $e->created_at?->toISOString(),
            ])->values(),
        ]]);
    }

    public function participantMessages(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('viewParticipant', $dispute);
        abort_unless(in_array($request->user()->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true), 403);
        $messages = $dispute->messages()->where(function ($q) use ($request) {
            $q->where('sender_id', $request->user()->id)->orWhere('recipient_id', $request->user()->id);
        })->get()->map(fn ($m) => [
            'id' => $m->id, 'sender_id' => $m->sender_id, 'recipient_id' => $m->recipient_id,
            'message_type' => $m->message_type, 'body' => $m->body,
            'response_due_at' => $m->response_due_at?->toISOString(),
            'responded_at' => $m->responded_at?->toISOString(), 'created_at' => $m->created_at?->toISOString(),
        ])->values();
        return response()->json(['success' => true, 'data' => $messages]);
    }

    public function respond(Request $request, VisitDisputeMessage $message): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:5', 'max:3000']]);
        $response = $this->disputes->respond($message, $request->user(), $data['body']);
        return response()->json(['success' => true, 'data' => [
            'id' => $response->id, 'dispute_id' => $response->dispute_id,
            'sender_id' => $response->sender_id, 'recipient_id' => $response->recipient_id,
            'response_to_message_id' => $response->response_to_message_id,
            'message_type' => $response->message_type, 'body' => $response->body,
            'created_at' => $response->created_at?->toISOString(),
        ]], 201);
    }

    public function downloadEvidence(Request $request, VisitDispute $dispute, VisitDisputeEvidence $evidence)
    {
        Gate::authorize('viewParticipant', $dispute);
        abort_unless($evidence->dispute_id === $dispute->id
            && $evidence->submitted_by === $request->user()->id, 404);
        return $this->disputes->download($evidence);
    }

    public function evidence(Request $request, VisitDispute $dispute): JsonResponse
    {
        Gate::authorize('viewParticipant', $dispute);
        abort_unless(in_array($request->user()->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,txt'],
        ]);
        $evidence = $this->disputes->addEvidence($dispute, $request->user(), $data['file']);
        return response()->json(['success' => true, 'data' => [
            'id' => $evidence->id, 'original_name' => $evidence->original_name,
            'mime_type' => $evidence->mime_type, 'size' => $evidence->size,
            'created_at' => $evidence->created_at?->toISOString(),
        ]], 201);
    }
}