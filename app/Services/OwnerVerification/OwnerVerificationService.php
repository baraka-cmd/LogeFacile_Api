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
        private readonly OwnerVerificationMalwareScanner $scanner,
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
        $this->assertOwner($case, $owner);
        if (!in_array($case->status, ['draft', 'correction_required'], true)) {
            throw new ConflictHttpException('Les documents ne peuvent être modifiés que pendant la préparation ou après une demande de correction.');
        }

        $catalogue = config('owner_verification.document_types', []);
        $definition = $catalogue[$documentType] ?? null;
        if (!is_array($definition)) {
            throw ValidationException::withMessages(['document_type' => ['Type de document non accepté.']]);
        }
        if (!in_array($case->representation_type, $definition['required_for'] ?? [], true)
            && ($definition['category'] ?? '') === 'authority'
            && $documentType !== 'additional_supporting_document') {
            throw ValidationException::withMessages(['document_type' => ['Ce justificatif ne correspond pas à votre qualité déclarée.']]);
        }

        $mime = $file->getMimeType() ?: 'application/octet-stream';
        if (!in_array($mime, config('owner_verification.allowed_mimes', []), true)) {
            throw ValidationException::withMessages(['document' => ['Format de fichier non autorisé.']]);
        }

        $maxBytes = ((int) config('owner_verification.max_file_kilobytes', 5120)) * 1024;
        if (($file->getSize() ?: 0) > $maxBytes) {
            throw ValidationException::withMessages(['document' => ['Le fichier dépasse la taille maximale autorisée.']]);
        }
        $maxDocuments = (int) config('owner_verification.max_documents_per_case', 20);
        $maxTotalBytes = ((int) config('owner_verification.max_total_kilobytes', 51200)) * 1024;
        if ($case->documents()->count() >= $maxDocuments) {
            throw ValidationException::withMessages(['document' => ['Le nombre maximal de justificatifs pour ce dossier est atteint.']]);
        }
        if (((int) $case->documents()->sum('file_size') + (int) $file->getSize()) > $maxTotalBytes) {
            throw ValidationException::withMessages(['document' => ['La taille totale des justificatifs dépasse la limite autorisée.']]);
        }

        $supersedes = null;
        if ($replacesDocumentId !== null) {
            $supersedes = $case->documents()->find($replacesDocumentId);
            if (!$supersedes) {
                throw new NotFoundHttpException('Document à remplacer introuvable dans ce dossier.');
            }
            if ($supersedes->document_type !== $documentType) {
                throw ValidationException::withMessages(['document_type' => ['Le type du remplacement doit correspondre au document initial.']]);
            }
        }

        $disk = (string) config('owner_verification.disk', 'local');
        $scanStatus = $this->scanner->scan($file->getRealPath());
        $key = 'owner-verifications/' . $case->id . '/' . Str::uuid()->toString();
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
        $key .= '.' . $extension;

        $stored = Storage::disk($disk)->putFileAs(dirname($key), $file, basename($key), ['visibility' => 'private']);
        if (!is_string($stored) || $stored === '') {
            throw new \RuntimeException('Impossible de stocker le justificatif dans le stockage privé.');
        }

        try {
            return DB::transaction(function () use ($case, $owner, $file, $documentType, $definition, $mime, $disk, $stored, $scanStatus, $supersedes) {
                $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
                if (!in_array($locked->status, ['draft', 'correction_required'], true)) {
                    throw new ConflictHttpException('Le dossier est passé en examen. Le justificatif ne peut plus être remplacé.');
                }
                if ($supersedes && !$locked->documents()->whereKey($supersedes->id)->exists()) {
                    throw new NotFoundHttpException('Le document à remplacer ne fait plus partie de ce dossier.');
                }
                if ($locked->documents()->count() >= (int) config('owner_verification.max_documents_per_case', 20)) {
                    throw ValidationException::withMessages(['document' => ['Le nombre maximal de justificatifs pour ce dossier est atteint.']]);
                }
                $maxTotalBytes = ((int) config('owner_verification.max_total_kilobytes', 51200)) * 1024;
                if (((int) $locked->documents()->sum('file_size') + (int) $file->getSize()) > $maxTotalBytes) {
                    throw ValidationException::withMessages(['document' => ['La taille totale des justificatifs dépasse la limite autorisée.']]);
                }
                if ($supersedes) {
                    $supersedes->update(['review_status' => 'superseded']);
                }

                $document = $locked->documents()->create([
                    'supersedes_document_id' => $supersedes?->id,
                    'document_type' => $documentType,
                    'category' => $definition['category'],
                    'storage_disk' => $disk,
                    'storage_key' => $stored,
                    'original_filename' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'mime_type' => $mime,
                    'file_size' => (int) $file->getSize(),
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                    'scan_status' => $scanStatus,
                    'review_status' => 'pending',
                    'uploaded_at' => now(),
                ]);

                if ($document->category === 'identity') {
                    $locked->update(['identity_status' => 'pending']);
                } elseif ($document->category === 'authority') {
                    $locked->update(['authority_status' => 'pending']);
                }

                $this->record($locked, $owner, 'document_uploaded', $locked->status, $locked->status, null, [
                    'document_id' => $document->id,
                    'document_type' => $documentType,
                    'scan_status' => $scanStatus,
                    'replaces_document_id' => $supersedes?->id,
                ]);

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($stored);
            throw $exception;
        }
    }

    public function removeDraftDocument(OwnerVerificationCase $case, User $owner, int $documentId): void
    {
        $this->assertOwner($case, $owner);
        if ($case->status !== 'draft') {
            throw new ConflictHttpException('Un document ne peut être retiré que du brouillon.');
        }

        $storage = null;
        DB::transaction(function () use ($case, $owner, $documentId, &$storage) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            $this->assertOwner($locked, $owner);
            if ($locked->status !== 'draft') {
                throw new ConflictHttpException('Un document ne peut être retiré que du brouillon.');
            }
            $document = $locked->documents()->lockForUpdate()->findOrFail($documentId);
            $storage = [$document->storage_disk, $document->storage_key];
            $document->delete();
            $this->record($locked, $owner, 'document_removed', 'draft', 'draft', null, [
                'document_id' => $document->id,
                'document_type' => $document->document_type,
            ]);
        });
        if ($storage) {
            Storage::disk($storage[0])->delete($storage[1]);
        }
    }

    public function submit(OwnerVerificationCase $case, User $owner): OwnerVerificationCase
    {
        $this->assertOwner($case, $owner);

        return DB::transaction(function () use ($case, $owner) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if (!in_array($locked->status, ['draft', 'resubmitted'], true)) {
                throw new ConflictHttpException('Ce dossier ne peut pas être soumis dans son état actuel.');
            }

            $this->assertRequiredDocuments($locked, false);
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
                if (!$agent->hasRole('admin_staff') && !$agent->isAdmin()) {
                    throw ValidationException::withMessages(['assigned_to' => ['Le destinataire doit être un membre autorisé du personnel administratif.']]);
                }
            }
            $previous = $locked->assigned_to;
            $locked->update(['assigned_to' => $agentId]);
            $this->record($locked, $actor, $agentId === null ? 'assignment_removed' : 'case_assigned', $locked->status, $locked->status, null, [
                'previous_agent_id' => $previous,
                'assigned_agent_id' => $agentId,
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
            $this->notifyAfterCommit($locked, 'Action requise sur votre vérification', 'Votre dossier nécessite un complément. Connectez-vous à LogeFacile pour consulter les instructions.');

            return $locked->fresh(['documents', 'requests.requester', 'assignedAgent']);
        });
    }

    public function approve(OwnerVerificationCase $case, User $actor): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $actor) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->status !== 'under_review') {
                throw new ConflictHttpException('Seul un dossier en cours d’examen peut être approuvé.');
            }
            if (!$actor->isAdmin() && (int) $locked->assigned_to !== (int) $actor->id) {
                throw new ForbiddenHttpException('Ce dossier ne vous est pas attribué.');
            }
            if ($locked->requests()->where('status', 'open')->exists()) {
                throw new ConflictHttpException('Des demandes de correction sont encore ouvertes.');
            }
            if ($locked->identity_status !== 'verified' || $locked->authority_status !== 'verified') {
                throw new ConflictHttpException('L’identité et le droit de proposer le logement doivent être vérifiés séparément.');
            }

            $this->assertRequiredDocuments($locked, true);
            $locked->update([
                'status' => 'approved',
                'identity_status' => 'verified',
                'authority_status' => 'verified',
                'decided_at' => now(),
                'decision_reason' => null,
            ]);
            $this->record($locked, $actor, 'case_approved', 'under_review', 'approved');
            $this->notifyAfterCommit($locked, 'Vérification approuvée', 'Votre dossier de vérification a été approuvé. Vous pouvez publier des annonces si votre compte respecte les autres conditions de LogeFacile.');

            return $locked->fresh(['documents', 'requests', 'assignedAgent']);
        });
    }

    public function reject(OwnerVerificationCase $case, User $actor, string $reason): OwnerVerificationCase
    {
        return DB::transaction(function () use ($case, $actor, $reason) {
            $locked = OwnerVerificationCase::query()->lockForUpdate()->findOrFail($case->id);
            if ($locked->status !== 'under_review') {
                throw new ConflictHttpException('Seul un dossier en cours d’examen peut être rejeté.');
            }
            if (!$actor->isAdmin() && (int) $locked->assigned_to !== (int) $actor->id) {
                throw new ForbiddenHttpException('Ce dossier ne vous est pas attribué.');
            }
            $locked->update([
                'status' => 'rejected',
                'decided_at' => now(),
                'decision_reason' => trim($reason),
            ]);
            $this->record($locked, $actor, 'case_rejected', 'under_review', 'rejected', $reason);
            $this->notifyAfterCommit($locked, 'Décision sur votre vérification', 'Votre dossier n’a pas été approuvé. Connectez-vous à LogeFacile pour consulter le motif et les suites possibles.');

            return $locked->fresh(['documents', 'requests', 'assignedAgent']);
        });
    }

    public function streamDocument(OwnerVerificationCase $case, OwnerVerificationDocument $document, User $actor, bool $download = false)
    {
        if ((int) $document->verification_case_id !== (int) $case->id) {
            $this->recordSecurityEvent($actor, 'owner_verification_document_access_denied', [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'document_case_mismatch',
            ]);
            throw new NotFoundHttpException('Document introuvable dans ce dossier.');
        }
        if ($document->scan_status !== 'clean') {
            $this->record($case, $actor, 'document_access_denied', $case->status, $case->status, 'security_scan_not_clean', [
                'document_id' => $document->id,
                'scan_status' => $document->scan_status,
            ]);
            $this->recordSecurityEvent($actor, 'owner_verification_document_access_denied', [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'security_scan_not_clean',
            ]);
            throw new ConflictHttpException('Ce document n’est pas disponible : son analyse de sécurité n’est pas terminée ou a échoué.');
        }
        $disk = Storage::disk($document->storage_disk);
        if (!$disk->exists($document->storage_key)) {
            $this->record($case, $actor, 'document_access_denied', $case->status, $case->status, 'file_missing', [
                'document_id' => $document->id,
            ]);
            $this->recordSecurityEvent($actor, 'owner_verification_document_access_denied', [
                'case_id' => $case->id,
                'document_id' => $document->id,
                'reason' => 'file_missing',
            ]);
            throw new NotFoundHttpException('Fichier documentaire introuvable.');
        }

        $this->record($case, $actor, $download ? 'document_downloaded' : 'document_accessed', $case->status, $case->status, null, [
            'document_id' => $document->id,
            'document_type' => $document->document_type,
        ]);

        $stream = $disk->readStream($document->storage_key);
        if (!is_resource($stream)) {
            throw new NotFoundHttpException('Fichier documentaire indisponible.');
        }

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => ($download ? 'attachment' : 'inline') . '; filename="verification-document-' . $document->id . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    private function assertRequiredDocuments(OwnerVerificationCase $case, bool $mustBeReviewed): void
    {
        $catalogue = config('owner_verification.document_types', []);
        foreach ($catalogue as $type => $definition) {
            if (!in_array($case->representation_type, $definition['required_for'] ?? [], true)) {
                continue;
            }
            $document = $case->documents()->where('document_type', $type)->latest('id')->first();
            if (!$document) {
                throw ValidationException::withMessages([
                    'documents' => ['Le justificatif obligatoire « ' . ($definition['label'] ?? $type) . ' » est absent.'],
                ]);
            }
            if ($document->scan_status !== 'clean') {
                throw new ConflictHttpException('Un justificatif obligatoire n’a pas passé l’analyse antivirus.');
            }
            if ($mustBeReviewed && $document->review_status !== 'accepted') {
                throw new ConflictHttpException('Tous les justificatifs obligatoires doivent être acceptés par un agent.');
            }
        }
    }

    private function assertOwner(OwnerVerificationCase $case, User $owner): void
    {
        if ((int) $case->owner_id !== (int) $owner->id || !$owner->hasRole('owner')) {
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
