<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAuditService;
use App\Models\Seller\SellerKycDocument;
use App\Models\Seller\SellerKycSubmission;
use App\Services\Admin\SellerKycService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AdminKycController extends Controller
{
    public function __construct(private readonly SellerKycService $kycService)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:submitted,under_review,correction_requested,verified,rejected'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = SellerKycSubmission::query()
            ->with(['seller.profile', 'seller.sellerProfile', 'reviewer', 'claimer'])
            ->withCount('documents')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('reference', 'like', "%{$search}%")
                        ->orWhereHas('seller', function ($sellerQuery) use ($search) {
                            $sellerQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhereHas('sellerProfile', function ($profileQuery) use ($search) {
                                    $profileQuery->where('shop_name', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->orderByRaw("CASE WHEN status IN ('submitted', 'under_review', 'correction_requested') THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at');

        $submissions = $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1
        );

        return response()->json([
            'success' => true,
            'data' => collect($submissions->items())->map(fn (SellerKycSubmission $submission) => $this->formatSubmission($submission)),
            'pagination' => [
                'total' => $submissions->total(),
                'count' => $submissions->count(),
                'per_page' => $submissions->perPage(),
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'has_more' => $submissions->hasMorePages(),
            ],
        ]);
    }

    public function stats()
    {
        $counts = SellerKycSubmission::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return response()->json([
            'success' => true,
            'data' => [
                'submitted' => (int) ($counts[SellerKycSubmission::STATUS_SUBMITTED] ?? 0),
                'under_review' => (int) ($counts[SellerKycSubmission::STATUS_UNDER_REVIEW] ?? 0),
                'correction_requested' => (int) ($counts[SellerKycSubmission::STATUS_CORRECTION_REQUESTED] ?? 0),
                'verified' => (int) ($counts[SellerKycSubmission::STATUS_VERIFIED] ?? 0),
                'rejected' => (int) ($counts[SellerKycSubmission::STATUS_REJECTED] ?? 0),
                'total' => (int) $counts->sum(),
            ],
        ]);
    }

    public function show(int $id)
    {
        $submission = SellerKycSubmission::query()
            ->with([
                'seller.profile',
                'seller.sellerProfile',
                'documents',
                'reviewer',
                'claimer',
            ])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $this->formatSubmission($submission, true),
        ]);
    }

    public function history(int $id)
    {
        $submission = SellerKycSubmission::findOrFail($id);
        $reviews = $submission->reviews()
            ->with('actor:id,name,email')
            ->orderBy('created_at')
            ->get()
            ->map(fn ($review) => [
                'id' => $review->id,
                'action' => $review->action,
                'from_status' => $review->from_status,
                'to_status' => $review->to_status,
                'reason' => $review->reason,
                'actor' => $review->actor ? [
                    'id' => $review->actor->id,
                    'name' => $review->actor->name,
                    'email' => $review->actor->email,
                ] : null,
                'created_at' => $review->created_at?->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $reviews]);
    }

    public function document(int $id, int $documentId)
    {
        $submission = SellerKycSubmission::findOrFail($id);
        $document = $submission->documents()->findOrFail($documentId);

        abort_unless(Storage::disk('local')->exists($document->document_path), Response::HTTP_NOT_FOUND);

        app(AdminAuditService::class)->record(
            request: request(),
            actor: request()->user(),
            action: 'view_kyc_document',
            module: 'kyc',
            target: $submission,
            after: ['document_type' => $document->document_type],
            description: "Consultation d’un document du dossier {$submission->reference}.",
        );

        $extension = $document->mime_type === 'application/pdf' ? 'pdf' : 'image';

        return response(Storage::disk('local')->get($document->document_path), Response::HTTP_OK, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => "inline; filename=\"kyc-document-{$document->id}.{$extension}\"",
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function identityNumber(int $id)
    {
        $submission = SellerKycSubmission::findOrFail($id);
        $document = $submission->documents()
            ->where('document_type', 'identity')
            ->firstOrFail();
        $number = $document->document_number_encrypted;

        app(AdminAuditService::class)->record(
            request: request(),
            actor: request()->user(),
            action: 'view_kyc_identity_number',
            module: 'kyc',
            target: $submission,
            description: "Consultation du numéro d’identité du dossier {$submission->reference}.",
        );

        return response()->json([
            'success' => true,
            'data' => [
                'document_number' => $number,
                'document_number_masked' => $document->maskedDocumentNumber(),
            ],
        ]);
    }

    public function claim(int $id, Request $request)
    {
        return $this->respond($this->kycService->claim(
            SellerKycSubmission::findOrFail($id),
            $request->user()
        ));
    }

    public function requestCorrection(int $id, Request $request)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        return $this->respond($this->kycService->requestCorrection(
            SellerKycSubmission::findOrFail($id),
            $request->user(),
            trim($data['reason'])
        ));
    }

    public function approve(int $id, Request $request)
    {
        return $this->respond($this->kycService->approve(
            SellerKycSubmission::findOrFail($id),
            $request->user()
        ));
    }

    public function reject(int $id, Request $request)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        return $this->respond($this->kycService->reject(
            SellerKycSubmission::findOrFail($id),
            $request->user(),
            trim($data['reason'])
        ));
    }

    private function respond(SellerKycSubmission $submission)
    {
        return response()->json([
            'success' => true,
            'message' => 'Dossier KYC mis à jour.',
            'data' => $this->formatSubmission($submission, true),
        ]);
    }

    private function formatSubmission(SellerKycSubmission $submission, bool $includeDocuments = false): array
    {
        $seller = $submission->seller;
        $profile = $seller?->sellerProfile;

        $data = [
            'id' => $submission->id,
            'reference' => $submission->reference,
            'version' => $submission->version,
            'identity_type' => $submission->identity_type,
            'status' => $submission->status,
            'seller_notes' => $submission->seller_notes,
            'decision_reason' => $submission->decision_reason,
            'internal_notes' => $submission->internal_notes,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'claimed_at' => $submission->claimed_at?->toIso8601String(),
            'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
            'seller' => $seller ? [
                'id' => $seller->id,
                'name' => $seller->name,
                'email' => $seller->email,
                'phone' => $seller->profile?->phone,
                'created_at' => $seller->created_at?->toIso8601String(),
            ] : null,
            'store' => $profile ? [
                'id' => $profile->id,
                'shop_name' => $profile->shop_name,
                'shop_slug' => $profile->shop_slug,
                'address' => $profile->address,
                'city' => $profile->city,
                'country' => $profile->country,
            ] : null,
            'assigned_to' => $submission->claimer ? [
                'id' => $submission->claimer->id,
                'name' => $submission->claimer->name,
            ] : null,
            'reviewer' => $submission->reviewer ? [
                'id' => $submission->reviewer->id,
                'name' => $submission->reviewer->name,
            ] : null,
            'documents_count' => $submission->documents_count ?? $submission->documents->count(),
        ];

        if ($includeDocuments) {
            $data['documents'] = $submission->documents->map(fn (SellerKycDocument $document) => [
                'id' => $document->id,
                'document_type' => $document->document_type,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'file_size' => $document->file_size,
                'version' => $document->version,
                'uploaded_at' => $document->uploaded_at?->toIso8601String(),
                'document_number_masked' => $document->maskedDocumentNumber(),
                'preview_url' => url("/api/v1/admin/kyc/{$submission->id}/documents/{$document->id}"),
            ])->values();
        }

        return $data;
    }
}
