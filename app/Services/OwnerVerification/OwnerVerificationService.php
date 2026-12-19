<?php

namespace App\Services\OwnerVerification;

use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\OwnerVerification\OwnerVerificationEvent;
use App\Models\OwnerVerification\OwnerVerificationRequest;
use App\Models\Support\Notification;
use App\Models\Admin\SecurityEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ForbiddenHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Validation\ValidationException;

class OwnerVerificationService
{
    public function __construct(
        private readonly OwnerVerificationDocumentService $documents,
        private readonly OwnerVerificationReviewService $review,
        private readonly OwnerVerificationDecisionService $decisions,
    ) {}

    public function current(User $owner): ?OwnerVerificationCase
    {
        return OwnerVerificationCase::query()
            ->where('owner_id', $owner->id)
            ->with(['documents' => fn ($q) => $q->latest('id'), 'requests.requester', 'assignedAgent'])
            ->latest('id')
            ->first();
    }

    public function createDraft(User $owner, array $data): OwnerVerificationCase
    {
        return DB::transaction(function () use ($owner, $data) {
            User::query()->lockForUpdate()->findOrFail($owner->id);
            $latest = OwnerVerificationCase::query()
                ->where('owner_id', $owner->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($latest && in_array($latest->status, [
                'draft', 'submitted', 'under_review', 'correction_required', 'resubmitted',
            ], true)) {
                throw new ConflictHttpException('Vous avez déjà un dossier de vérification actif.');
            }
            if ($latest?->status === 'approved') {
                throw new ConflictHttpException('Votre vérification est déjà approuvée. Une révision administrative est nécessaire.');
            }

            $case = OwnerVerificationCase::create([
                'owner_id' => $owner->id,
                'reference' => 'OV-' . Str::upper((string) Str::ulid()),
                'representation_type' => $data['representation_type'] ?? 'owner',
                'status' => 'draft',
                'identity_status' => 'pending',
                'authority_status' => 'pending',
            ]);

            $this->record($case, $owner, 'case_created', null, 'draft');
            return $case->load(['documents', 'requests']);
        });
    }

    public function updateDraft(OwnerVerificationCase $case, User $owner, array $data): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $owner, $data) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            $this->assertOwner($locked, $owner);
            if ($locked->status !== 'draft') {
                throw new ConflictHttpException('Seul un brouillon peut être modifié.');
            }

            $old = $locked->representation_type;
            $locked->update(['representation_type' => $data['representation_type'] ?? $old]);
            if ($old !== $locked->representation_type) {
                $locked->update(['identity_status' => 'pending', 'authority_status' => 'pending']);
                $this->record($locked, $owner, 'representation_updated', 'draft', 'draft', null, [
                    'representation_type' => $locked->representation_type,
                ]);
            }

            return $locked->fresh(['documents', 'requests']);
        });
    }

    public function uploadDocument(
        OwnerVerificationCase $case,
        User $owner,
        UploadedFile $file,
        string $documentType,
        ?int $replacesDocumentId = null,
    ): OwnerVerificationDocument {
        return $this->documents->uploadDocument($case, $owner, $file, $documentType, $replacesDocumentId);
    }

    public function removeDraftDocument(OwnerVerificationCase $case, User $owner, int $documentId): void
    {
        $this->documents->removeDraftDocument($case, $owner, $documentId);
    }

    public function submit(OwnerVerificationCase $case, User $owner): OwnerVerificationCase
    {
        $this->assertOwner($case, $owner);

        return DB::transaction(function () use ($case, $owner) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if (!in_array($locked->status, ['draft', 'resubmitted'], true)) {
                throw new ConflictHttpException('Ce dossier ne peut pas être soumis dans son état actuel.');
            }

            $this->documents->assertRequiredDocuments($locked, false);
            $from = $locked->status;
            $locked->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'decided_at' => null,
                'decision_reason' => null,
            ]);
            $this->record($locked, $owner, 'case_submitted', $from, 'submitted');
            $this->notifyAfterCommit($locked, 'Dossier reçu', 'Votre dossier de vérification a été transmis. Connectez-vous à LogeFacile pour suivre son traitement.');

            return $locked->fresh(['documents', 'requests', 'assignedAgent']);
        });
    }

    public function respondToCorrection(
        OwnerVerificationCase $case,
        OwnerVerificationRequest $request,
        User $owner,
        string $responseNote,
    ): OwnerVerificationCase {
        return $this->review->respondToCorrection($case, $request, $owner, $responseNote);
    }

    public function assign(OwnerVerificationCase $case, User $actor, ?int $agentId): OwnerVerificationCase
    {
        return $this->review->assign($case, $actor, $agentId);
    }

    public function startReview(OwnerVerificationCase $case, User $actor): OwnerVerificationCase
    {
        return $this->review->startReview($case, $actor);
    }

    public function reviewDocument(
        OwnerVerificationCase $case,
        OwnerVerificationDocument $document,
        User $actor,
        string $reviewStatus,
        ?string $reason,
    ): OwnerVerificationCase {
        return $this->review->reviewDocument($case, $document, $actor, $reviewStatus, $reason);
    }

    public function requestCorrection(
        OwnerVerificationCase $case,
        User $actor,
        string $category,
        string $reason,
        ?string $expectedAction,
        ?int $documentId,
        $dueAt = null,
    ): OwnerVerificationCase {
        return $this->review->requestCorrection($case, $actor, $category, $reason, $expectedAction, $documentId, $dueAt);
    }

    public function requestReverification(OwnerVerificationCase $case, User $actor, string $reason): OwnerVerificationCase
    {
        return $this->review->requestReverification($case, $actor, $reason);
    }

    public function approve(OwnerVerificationCase $case, User $actor): OwnerVerificationCase
    {
        return $this->decisions->approve($case, $actor);
    }

    public function reject(OwnerVerificationCase $case, User $actor, string $reason): OwnerVerificationCase
    {
        return $this->decisions->reject($case, $actor, $reason);
    }

    public function streamDocument(OwnerVerificationCase $case, OwnerVerificationDocument $document, User $actor, bool $download = false)
    {
        return $this->documents->streamDocument($case, $document, $actor, $download);
    }



    private function assertOwner(OwnerVerificationCase $case, User $owner): void
    {
        if ((int) $case->owner_id !== (int) $owner->id || !$owner->hasRole(['owner', 'seller'])) {
            $this->recordSecurityEvent($owner, 'owner_verification_case_access_denied', [
                'case_id' => $case->id,
                'reason' => 'owner_mismatch',
            ]);
            throw new NotFoundHttpException('Dossier de vérification introuvable.');
        }
    }

    private function record(
        OwnerVerificationCase $case,
        ?User $actor,
        string $event,
        ?string $from,
        ?string $to,
        ?string $reason = null,
        array $metadata = [],
    ): void {
        OwnerVerificationEvent::create([
            'verification_case_id' => $case->id,
            'actor_id' => $actor?->id,
            'event_type' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'metadata' => $metadata ?: null,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function recordSecurityEvent(User $actor, string $eventType, array $metadata): void
    {
        SecurityEvent::create([
            'user_id' => $actor->id,
            'event_type' => $eventType,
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

    private function notifyAfterCommit(OwnerVerificationCase $case, string $title, string $body): void
    {
        DB::afterCommit(function () use ($case, $title, $body) {
            try {
                Notification::create([
                    'user_id' => $case->owner_id,
                    'title' => $title,
                    'body' => $body,
                    'type' => 'system',
                    'target_type' => 'owner_verification_case',
                    'target_id' => (string) $case->id,
                    'is_read' => false,
                    'received_at' => now(),
                    'is_active' => true,
                ]);
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Owner verification notification could not be created.', [
                    'case_id' => $case->id,
                    'exception' => $exception::class,
                ]);
            }
        });
    }
}
