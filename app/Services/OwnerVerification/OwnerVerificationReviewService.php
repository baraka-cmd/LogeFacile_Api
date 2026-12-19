<?php

namespace App\Services\OwnerVerification;

use App\Models\Admin\AdminLog;
use App\Models\Admin\SecurityEvent;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\OwnerVerification\OwnerVerificationEvent;
use App\Models\OwnerVerification\OwnerVerificationRequest;
use App\Models\Support\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ForbiddenHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Validation\ValidationException;

class OwnerVerificationReviewService
{
    public function respondToCorrection(
        OwnerVerificationCase $case,
        OwnerVerificationRequest $request,
        User $owner,
        string $responseNote,
    ): OwnerVerificationCase {
        $this->assertOwner($case, $owner);
        if ((int) $request->verification_case_id !== (int) $case->id || $request->status !== 'open') {
            throw new NotFoundHttpException('Demande de correction introuvable ou déjà traitée.');
        }

        return DB::transaction(function () use ($case, $request, $owner, $responseNote) {
            $lockedCase = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            $lockedRequest = OwnerVerificationRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ((int) $lockedRequest->verification_case_id !== (int) $lockedCase->id || $lockedRequest->status !== 'open') {
                throw new NotFoundHttpException('Demande de correction introuvable ou déjà traitée.');
            }
            if ($lockedCase->status !== 'correction_required') {
                throw new ConflictHttpException('Le dossier n’attend pas de correction.');
            }

            if ($lockedRequest->document_id) {
                $replacement = $lockedCase->documents()
                    ->where('supersedes_document_id', $lockedRequest->document_id)
                    ->latest('id')
                    ->first();
                while ($replacement) {
                    $nextReplacement = $lockedCase->documents()
                        ->where('supersedes_document_id', $replacement->id)
                        ->latest('id')
                        ->first();
                    if (!$nextReplacement) break;
                    $replacement = $nextReplacement;
                }
                if (!$replacement || $replacement->scan_status !== 'clean') {
                    throw ValidationException::withMessages([
                        'document' => ['Veuillez remplacer le justificatif concerné par un fichier ayant passé l’analyse de sécurité.'],
                    ]);
                }
            }

            $lockedRequest->update([
                'status' => 'answered',
                'response_note' => trim($responseNote),
                'responded_at' => now(),
            ]);

            if (!$lockedCase->requests()->where('status', 'open')->exists()) {
                $from = $lockedCase->status;
                $lockedCase->update(['status' => 'resubmitted']);
                $this->record($lockedCase, $owner, 'corrections_resubmitted', $from, 'resubmitted');
            } else {
                $this->record($lockedCase, $owner, 'correction_answered', $lockedCase->status, $lockedCase->status, null, [
                    'request_id' => $lockedRequest->id,
                ]);
            }

            return $lockedCase->fresh(['documents', 'requests', 'assignedAgent']);
        });
    }

    public function assign(OwnerVerificationCase $case, User $actor, ?int $agentId): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $actor, $agentId) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->isFinal()) {
                throw new ConflictHttpException('Un dossier final ne peut plus être attribué.');
            }
            if (!in_array($locked->status, ['submitted', 'under_review', 'correction_required', 'resubmitted'], true)) {
                throw new ConflictHttpException('Seul un dossier soumis peut être attribué.');
            }
            if ($agentId !== null) {
                $agent = User::query()->findOrFail($agentId);
                $accountStatus = $agent->account_status;
                if (!$agent->is_active || !in_array($accountStatus, ['active', null], true)) {
                    throw ValidationException::withMessages(['assigned_to' => ['Un compte administratif inactif ou restreint ne peut pas recevoir de dossier.']]);
                }
                if (
                    (!$agent->hasRole('admin_staff') && !$agent->isAdmin())
                    || !$agent->canAccessApplication()
                ) {
                    throw ValidationException::withMessages(['assigned_to' => ['Le destinataire doit être un membre autorisé du personnel administratif.']]);
                }
            }
            $previous = $locked->assigned_to;
            $locked->update(['assigned_to' => $agentId]);
            $this->record($locked, $actor, $agentId === null ? 'assignment_removed' : 'case_assigned', $locked->status, $locked->status, null, [
                'previous_agent_id' => $previous,
                'assigned_agent_id' => $agentId,
            ]);
            $this->recordAdminAudit($actor, 'owner_verification_assignment', $locked, [
                'assigned_to' => $previous,
            ], [
                'assigned_to' => $agentId,
            ]);
            return $locked->fresh(['assignedAgent', 'documents', 'requests']);
        });
    }

    public function startReview(OwnerVerificationCase $case, User $actor): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $actor) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if (!in_array($locked->status, ['submitted', 'resubmitted'], true)) {
                throw new ConflictHttpException('Le dossier ne peut pas être pris en examen dans son état actuel.');
            }
            if (!$actor->isAdmin() && (int) $locked->assigned_to !== (int) $actor->id) {
                throw new ForbiddenHttpException('Ce dossier ne vous est pas attribué.');
            }
            $from = $locked->status;
            $locked->update([
                'status' => 'under_review',
                'review_started_at' => now(),
                'assigned_to' => $locked->assigned_to ?: $actor->id,
            ]);
            $this->record($locked, $actor, 'review_started', $from, 'under_review');
            $this->recordAdminAudit($actor, 'owner_verification_review_started', $locked, [
                'status' => $from,
            ], [
                'status' => 'under_review',
                'assigned_to' => $locked->assigned_to,
            ]);
            return $locked->fresh(['assignedAgent', 'documents', 'requests']);
        });
    }

    public function reviewDocument(
        OwnerVerificationCase $case,
        OwnerVerificationDocument $document,
        User $actor,
        string $reviewStatus,
        ?string $reason,
    ): OwnerVerificationCase {
        if ((int) $document->verification_case_id !== (int) $case->id) {
            throw new NotFoundHttpException('Document introuvable dans ce dossier.');
        }
        if ($case->status !== 'under_review') {
            throw new ConflictHttpException('Le dossier doit être en cours d’examen.');
        }
        if ($document->scan_status !== 'clean') {
            throw new ConflictHttpException('Le document ne peut pas être examiné avant une analyse antivirus réussie.');
        }
        if (!in_array($reviewStatus, ['accepted', 'insufficient', 'replacement_required'], true)) {
            throw ValidationException::withMessages(['review_status' => ['Décision documentaire invalide.']]);
        }
        if ($reviewStatus !== 'accepted' && blank($reason)) {
            throw ValidationException::withMessages(['reason' => ['Un motif est obligatoire pour refuser ou demander le remplacement du document.']]);
        }

        return DB::transaction(function () use ($case, $document, $actor, $reviewStatus, $reason) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->status !== 'under_review') {
                throw new ConflictHttpException('Le dossier a changé d’état pendant l’examen.');
            }
            if (!$actor->isAdmin() && (int) $locked->assigned_to !== (int) $actor->id) {
                throw new ForbiddenHttpException('Ce dossier ne vous est plus attribué.');
            }
            $lockedDocument = $locked->documents()->lockForUpdate()->findOrFail($document->id);
            if ($locked->documents()->where('supersedes_document_id', $lockedDocument->id)->exists()) {
                throw new ConflictHttpException('Ce justificatif a été remplacé et ne peut plus être examiné.');
            }
            $previousReviewStatus = $lockedDocument->review_status;
            $lockedDocument->update([
                'review_status' => $reviewStatus,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_reason' => $reason,
            ]);

            if ($lockedDocument->category === 'identity') {
                $latestIdentity = $locked->documents()
                    ->where('document_type', 'identity_document')
                    ->latest('id')
                    ->first();
                $locked->update([
                    'identity_status' => $latestIdentity?->review_status === 'accepted'
                        ? 'verified'
                        : ($reviewStatus === 'accepted' ? 'pending' : 'not_established'),
                ]);
            } elseif ($lockedDocument->category === 'authority') {
                $requiredAuthorityType = $locked->representation_type === 'mandatary'
                    ? 'management_authorization'
                    : 'property_right_document';
                if ($lockedDocument->document_type === $requiredAuthorityType) {
                    $latestAuthority = $locked->documents()
                        ->where('document_type', $requiredAuthorityType)
                        ->latest('id')
                        ->first();
                    $locked->update([
                        'authority_status' => $latestAuthority?->review_status === 'accepted'
                            ? 'verified'
                            : ($reviewStatus === 'accepted' ? 'pending' : 'not_established'),
                    ]);
                }
            }

            $this->record($locked, $actor, 'document_reviewed', $locked->status, $locked->status, $reason, [
                'document_id' => $lockedDocument->id,
                'document_type' => $lockedDocument->document_type,
                'review_status' => $reviewStatus,
            ]);
            $this->recordAdminAudit($actor, 'owner_verification_document_reviewed', $locked, [
                'document_id' => $lockedDocument->id,
                'review_status' => $previousReviewStatus,
            ], [
                'document_id' => $lockedDocument->id,
                'document_type' => $lockedDocument->document_type,
                'review_status' => $reviewStatus,
            ]);

            return $locked->fresh(['documents', 'requests', 'assignedAgent']);
        });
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
        return DB::transaction(function () use ($case, $actor, $category, $reason, $expectedAction, $documentId, $dueAt) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->status !== 'under_review') {
                throw new ConflictHttpException('Une correction ne peut être demandée que pendant l’examen.');
            }
            if (!$actor->isAdmin() && (int) $locked->assigned_to !== (int) $actor->id) {
                throw new ForbiddenHttpException('Ce dossier ne vous est pas attribué.');
            }
            if ($documentId !== null) {
                $targetDocument = $locked->documents()->find($documentId);
                if (!$targetDocument) {
                    throw new NotFoundHttpException('Document concerné introuvable dans ce dossier.');
                }
                if ($locked->documents()->where('supersedes_document_id', $targetDocument->id)->exists()) {
                    throw new ConflictHttpException('Le justificatif concerné a déjà été remplacé.');
                }
            }

            $request = $locked->requests()->create([
                'document_id' => $documentId,
                'requested_by' => $actor->id,
                'category' => $category,
                'reason' => trim($reason),
                'expected_action' => $expectedAction ? trim($expectedAction) : null,
                'status' => 'open',
                'due_at' => $dueAt,
            ]);

            $from = $locked->status;
            $locked->update(['status' => 'correction_required']);
            $this->record($locked, $actor, 'correction_requested', $from, 'correction_required', $reason, [
                'request_id' => $request->id,
                'document_id' => $documentId,
                'category' => $category,
            ]);
            $this->recordAdminAudit($actor, 'owner_verification_correction_requested', $locked, [
                'status' => $from,
            ], [
                'status' => 'correction_required',
                'request_id' => $request->id,
                'document_id' => $documentId,
                'category' => $category,
            ]);
            $this->notifyAfterCommit($locked, 'Action requise sur votre vérification', 'Votre dossier nécessite un complément. Connectez-vous à LogeFacile pour consulter les instructions.');

            return $locked->fresh(['documents', 'requests.requester', 'assignedAgent']);
        });
    }

    public function requestReverification(OwnerVerificationCase $case, User $actor, string $reason): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $actor, $reason) {
            $lockedCase = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($lockedCase->status !== 'approved') {
                throw new ConflictHttpException('Une nouvelle vérification ne peut être demandée que pour un dossier approuvé.');
            }

            $owner = User::query()->lockForUpdate()->findOrFail($lockedCase->owner_id);
            $latest = OwnerVerificationCase::query()
                ->where('owner_id', $owner->id)
                ->latest('id')
                ->first();

            if (!$latest || (int) $latest->id !== (int) $lockedCase->id) {
                throw new ConflictHttpException('Une vérification plus récente existe déjà pour ce propriétaire.');
            }

            $newCase = OwnerVerificationCase::create([
                'owner_id' => $owner->id,
                'reference' => 'OV-' . Str::upper((string) Str::ulid()),
                'representation_type' => $lockedCase->representation_type,
                'status' => 'draft',
                'identity_status' => 'pending',
                'authority_status' => 'pending',
            ]);

            $this->record($lockedCase, $actor, 'reverification_requested', 'approved', 'approved', trim($reason), [
                'new_case_id' => $newCase->id,
            ]);
            $this->record($newCase, $actor, 'case_created_for_reverification', null, 'draft', trim($reason), [
                'previous_case_id' => $lockedCase->id,
            ]);
            $this->recordAdminAudit($actor, 'owner_verification_reverification_requested', $lockedCase, [
                'status' => 'approved',
            ], [
                'status' => 'approved',
                'new_case_id' => $newCase->id,
            ]);
            $this->notifyAfterCommit(
                $newCase,
                'Nouvelle vérification requise',
                'LogeFacile demande une nouvelle vérification de votre dossier. Connectez-vous pour consulter les étapes à suivre.'
            );

            return $newCase->fresh(['documents', 'requests', 'assignedAgent']);
        });
    }

    private function recordAdminAudit(
        User $actor,
        string $action,
        OwnerVerificationCase $case,
        array $oldData,
        array $newData,
    ): void {
        AdminLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'owner_verification',
            'description' => "Action administrative sur le dossier {$case->reference}.",
            'target_type' => OwnerVerificationCase::class,
            'target_id' => (string) $case->id,
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'is_successful' => true,
        ]);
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
