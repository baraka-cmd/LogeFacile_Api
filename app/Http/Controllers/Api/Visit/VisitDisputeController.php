<?php

namespace App\Http\Controllers\Api\Visit;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\VisitDisputeMessage;
use App\Services\VisitDisputeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VisitDisputeController extends Controller
{
    public function __construct(private readonly VisitDisputeService $disputes) {}

    public function store(Request $request, Visit $visit): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(VisitDispute::CATEGORIES)],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'contested_event_ids' => ['sometimes', 'array', 'max:10'],
            'contested_event_ids.*' => ['integer', 'distinct', 'exists:visit_status_histories,id'],
        ]);
        $dispute = $this->disputes->open($visit, $request->user(), $data);
        return response()->json(['success' => true, 'data' => $dispute], 201);
    }

    public function respond(Request $request, VisitDisputeMessage $message): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:5', 'max:3000']]);
        $response = $this->disputes->respond($message, $request->user(), $data['body']);
        return response()->json(['success' => true, 'data' => $response], 201);
    }

    public function evidence(Request $request, VisitDispute $dispute): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,txt'],
        ]);
        $evidence = $this->disputes->addEvidence($dispute, $request->user(), $data['file']);
        return response()->json(['success' => true, 'data' => $evidence], 201);
    }
}