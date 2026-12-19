<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationRequest;
use App\Services\OwnerVerification\OwnerVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OwnerVerificationController extends Controller
{
    public function __construct(private readonly OwnerVerificationService $service) {}

    public function show(Request $request)
    {
        $case = $this->service->current($request->user());

        return response()->json([
            'success' => true,
            'data' => $case ? $this->formatCase($case, true) : null,
            'document_types' => config('owner_verification.document_types', []),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'representation_type' => ['required', Rule::in(['owner', 'mandatary'])],
        ]);
        $case = $this->service->createDraft($request->user(), $data);

        return response()->json([
            'success' => true,
            'message' => 'Brouillon de vérification créé.',
            'data' => $this->formatCase($case, true),
        ], 201);
    }

    public function update(Request $request, OwnerVerificationCase $case)
    {
        $data = $request->validate([
            'representation_type' => ['sometimes', 'required', Rule::in(['owner', 'mandatary'])],
        ]);
        $case = $this->service->updateDraft($case, $request->user(), $data);

        return response()->json(['success' => true, 'data' => $this->formatCase($case, true)]);
    }

    public function uploadDocument(Request $request, OwnerVerificationCase $case)
    {
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'document' => ['required', 'file'],
            'replaces_document_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $document = $this->service->uploadDocument(
            $case,
            $request->user(),
            $request->file('document'),
            $data['document_type'],
            isset($data['replaces_document_id']) ? (int) $data['replaces_document_id'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Justificatif reçu. Son analyse de sécurité doit être terminée avant toute soumission.',
            'data' => $this->formatDocument($document),
        ], 201);
    }

    public function removeDocument(Request $request, OwnerVerificationCase $case, int $document)
    {
        $this->service->removeDraftDocument($case, $request->user(), $document);

        return response()->json(['success' => true, 'message' => 'Justificatif retiré du brouillon.']);
    }

    public function submit(Request $request, OwnerVerificationCase $case)
    {
        $case = $this->service->submit($case, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Votre dossier a été soumis.',
            'data' => $this->formatCase($case, true),
        ]);
    }

    public function respondCorrection(Request $request, OwnerVerificationCase $case, OwnerVerificationRequest $correction)
    {
        $data = $request->validate([
            'response_note' => ['required', 'string', 'min:3', 'max:1500'],
        ]);
        $case = $this->service->respondToCorrection(
            $case,
            $correction,
            $request->user(),
            trim($data['response_note']),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre réponse a été enregistrée.',
            'data' => $this->formatCase($case, true),
        ]);
    }

    public function history(Request $request)
    {
        $case = $this->service->current($request->user());
        if (!$case) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            'data' => $case->events()->with('actor:id,name')->oldest('id')->get()->map(fn ($event) => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'reason' => $event->reason,
                'actor' => $event->actor ? ['id' => $event->actor->id, 'name' => $event->actor->name] : null,
                'created_at' => $event->created_at?->toIso8601String(),
            ]),
        ]);
    }

    private function formatCase(OwnerVerificationCase $case, bool $details): array
    {
        $data = [
            'id' => $case->id,
            'reference' => $case->reference,
            'representation_type' => $case->representation_type,
            'status' => $case->status,
            'identity_status' => $case->identity_status,
            'authority_status' => $case->authority_status,
            'submitted_at' => $case->submitted_at?->toIso8601String(),
            'decided_at' => $case->decided_at?->toIso8601String(),
            'decision_reason' => $case->decision_reason,
            'assigned_agent' => $case->assignedAgent ? [
                'id' => $case->assignedAgent->id,
                'name' => $case->assignedAgent->name,
            ] : null,
        ];

        if ($details) {
            $data['documents'] = $case->documents->map(fn ($document) => $this->formatDocument($document))->values();
            $data['corrections'] = $case->requests->map(fn ($item) => [
                'id' => $item->id,
                'document_id' => $item->document_id,
                'category' => $item->category,
                'reason' => $item->reason,
                'expected_action' => $item->expected_action,
                'status' => $item->status,
                'due_at' => $item->due_at?->toIso8601String(),
                'response_note' => $item->response_note,
                'responded_at' => $item->responded_at?->toIso8601String(),
            ])->values();
        }

        return $data;
    }

    private function formatDocument($document): array
    {
        return [
            'id' => $document->id,
            'document_type' => $document->document_type,
            'category' => $document->category,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'scan_status' => $document->scan_status,
            'review_status' => $document->review_status,
            'review_reason' => $document->review_reason,
            'uploaded_at' => $document->uploaded_at?->toIso8601String(),
            'can_replace' => in_array($document->verificationCase?->status, ['draft', 'correction_required'], true),
        ];
    }
}
