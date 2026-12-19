<?php

namespace App\Services\OwnerVerification;

use App\Models\Admin\SecurityEvent;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationDocument;
use App\Models\OwnerVerification\OwnerVerificationEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ForbiddenHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OwnerVerificationDocumentService
{
    public function __construct(private readonly OwnerVerificationMalwareScanner $scanner) {}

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
            if ($case->documents()->where('supersedes_document_id', $supersedes->id)->exists()) {
                throw new ConflictHttpException('Ce justificatif a déjà été remplacé.');
            }
        }

        $disk = (string) config('owner_verification.disk', 'local');
        if ($disk === 'public') {
            throw new \RuntimeException('Le stockage public est interdit pour les justificatifs de vérification.');
        }
        $scanStatus = $this->scanner->scan($file->getRealPath());
        $directory = $scanStatus === 'clean'
            ? 'owner-verifications/cases/' . $case->id
            : 'owner-verifications/quarantine/cases/' . $case->id;
        $key = $directory . '/' . Str::uuid()->toString();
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
                if ($supersedes) {
                    $lockedSupersedes = $locked->documents()->lockForUpdate()->find($supersedes->id);
                    if (!$lockedSupersedes) {
                        throw new NotFoundHttpException('Le document à remplacer ne fait plus partie de ce dossier.');
                    }
                    if ($lockedSupersedes->document_type !== $documentType
                        || $locked->documents()->where('supersedes_document_id', $lockedSupersedes->id)->exists()) {
                        throw new ConflictHttpException('Le justificatif a changé ou a déjà été remplacé.');
                    }
                    $supersedes = $lockedSupersedes;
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

    public function assertRequiredDocuments(OwnerVerificationCase $case, bool $mustBeReviewed): void
    {
        if ($case->documents()
            ->where('scan_status', '!=', 'clean')
            ->where('review_status', '!=', 'superseded')
            ->exists()) {
            throw new ConflictHttpException('Tous les justificatifs du dossier doivent passer l’analyse antivirus avant la soumission ou la décision.');
        }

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
}
