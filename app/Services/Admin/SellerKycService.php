<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminLog;
use App\Models\Seller\SellerKycDocument;
use App\Models\Seller\SellerKycReview;
use App\Models\Seller\SellerKycSubmission;
use App\Models\Seller\SellerProfile;
use App\Models\Support\Notification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class SellerKycService
{
    public function submit(User $seller, array $data, array $files): SellerKycSubmission
    {
        $reference = 'KYC-' . Str::upper((string) Str::ulid());
        $directory = "seller-kyc/{$seller->id}/{$reference}";
        $storedPaths = [];

        try {
            foreach ([
                'id_document' => 'identity',
                'business_license' => 'business_license',
                'selfie' => 'selfie',
            ] as $field => $documentType) {
                if (!isset($files[$field]) || !$files[$field] instanceof UploadedFile) {
                    continue;
                }

                $file = $files[$field];
                $path = $file->store($directory, 'local');
                if (!is_string($path) || $path === '') {
                    throw new \RuntimeException('Le stockage privé du document a échoué.');
                }
                $storedPaths[] = $path;
                $files[$field] = $file;
                $data['_stored'][$documentType] = $path;
            }

            return DB::transaction(function () use ($seller, $data, $files, $reference) {
                $profile = SellerProfile::query()
                    ->where('user_id', $seller->id)
                    ->lockForUpdate()
                    ->first();

                if (!$profile) {
                    throw new NotFoundHttpException('Profil vendeur introuvable.');
                }

                if ($profile->kyc_status === SellerProfile::KYC_VERIFIED) {
                    throw new ConflictHttpException('Votre KYC est déjà validé.');
                }

                $latest = SellerKycSubmission::query()
                    ->where('seller_id', $seller->id)
                    ->orderByDesc('version')
                    ->lockForUpdate()
                    ->first();

                if ($latest && in_array($latest->status, [
                    SellerKycSubmission::STATUS_SUBMITTED,
                    SellerKycSubmission::STATUS_UNDER_REVIEW,
                ], true)) {
                    throw new ConflictHttpException('Votre dossier est déjà en cours d’examen.');
                }

                $submission = SellerKycSubmission::create([
                    'seller_id' => $seller->id,
                    'supersedes_id' => $latest?->id,
                    'reference' => $reference,
                    'version' => ($latest?->version ?? 0) + 1,
                    'identity_type' => $data['id_type'],
                    'status' => SellerKycSubmission::STATUS_SUBMITTED,
                    'seller_notes' => $data['kyc_notes'] ?? null,
                    'submitted_at' => now(),
                ]);

                foreach ([
                    'id_document' => 'identity',
                    'business_license' => 'business_license',
                    'selfie' => 'selfie',
                ] as $field => $documentType) {
                    if (!isset($files[$field]) || !$files[$field] instanceof UploadedFile) {
                        continue;
                    }

                    $file = $files[$field];
                    SellerKycDocument::create([
                        'submission_id' => $submission->id,
                        'document_type' => $documentType,
                        'document_path' => $data['_stored'][$documentType],
                        'original_name' => basename($file->getClientOriginalName()),
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'file_size' => $file->getSize(),
                        'document_number_encrypted' => $field === 'id_document'
                            ? $data['id_number']
                            : null,
                        'version' => $submission->version,
                        'uploaded_at' => now(),
                    ]);
                }

                SellerKycReview::create([
                    'submission_id' => $submission->id,
                    'actor_id' => $seller->id,
                    'action' => 'submitted',
                    'from_status' => $latest?->status,
                    'to_status' => SellerKycSubmission::STATUS_SUBMITTED,
                ]);

                $profile->update([
                    'kyc_status' => SellerProfile::KYC_PENDING,
                    'kyc_rejection_reason' => null,
                    'kyc_verified_at' => null,
                    'is_verified' => false,
                ]);

                return $submission->load(['seller.profile', 'documents']);
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                try {
                    Storage::disk('local')->delete($storedPaths);
                } catch (Throwable $cleanupException) {
                    Log::error('Échec du nettoyage de fichiers KYC après une erreur', [
                        'seller_id' => $seller->id,
                        'reference' => $reference,
                        'error' => $cleanupException->getMessage(),
                    ]);
                }
            }

            throw $exception;
        }
    }

    public function claim(SellerKycSubmission $submission, User $actor): SellerKycSubmission
    {
        return DB::transaction(function () use ($submission, $actor) {
            $locked = SellerKycSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            if (!in_array($locked->status, [
                SellerKycSubmission::STATUS_SUBMITTED,
                SellerKycSubmission::STATUS_UNDER_REVIEW,
            ], true)) {
                throw new ConflictHttpException('Ce dossier n’est plus disponible pour examen.');
            }
            if ($locked->claimed_by && $locked->claimed_by !== $actor->id) {
                throw new ConflictHttpException('Ce dossier est déjà pris en charge par un autre administrateur.');
            }
            if ($locked->status === SellerKycSubmission::STATUS_UNDER_REVIEW) {
                throw new ConflictHttpException('Ce dossier est déjà pris en charge par vous.');
            }

            $from = $locked->status;
            $locked->update([
                'status' => SellerKycSubmission::STATUS_UNDER_REVIEW,
                'claimed_by' => $actor->id,
                'claimed_at' => $locked->claimed_at ?? now(),
            ]);
            $this->recordReview($locked, $actor, 'claimed', $from, $locked->status);
            $this->recordAdminAudit($actor, 'claim_kyc', $locked, ['status' => $from], [
                'status' => $locked->status,
                'reference' => $locked->reference,
            ]);

            return $locked->fresh(['seller.profile', 'documents', 'reviewer', 'claimer']);
        });
    }

    public function requestCorrection(
        SellerKycSubmission $submission,
        User $actor,
        string $reason
    ): SellerKycSubmission {
        return $this->decide(
            $submission,
            $actor,
            SellerKycSubmission::STATUS_CORRECTION_REQUESTED,
            'correction_requested',
            $reason
        );
    }

    public function approve(SellerKycSubmission $submission, User $actor): SellerKycSubmission
    {
        return DB::transaction(function () use ($submission, $actor) {
            $locked = $this->lockActionableSubmission($submission);
            if (!$locked->documents()->where('document_type', 'identity')->exists()) {
                throw new ConflictHttpException('Le document d’identité obligatoire est absent.');
            }

            $from = $locked->status;
            $locked->update([
                'status' => SellerKycSubmission::STATUS_VERIFIED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'decision_reason' => null,
            ]);
            $locked->seller->sellerProfile()->update([
                'kyc_status' => SellerProfile::KYC_VERIFIED,
                'kyc_verified_at' => now(),
                'kyc_rejection_reason' => null,
                'is_verified' => true,
            ]);

            $this->recordReview($locked, $actor, 'approved', $from, $locked->status);
            $this->recordAdminAudit($actor, 'approve_kyc', $locked, ['status' => $from], [
                'status' => $locked->status,
                'reference' => $locked->reference,
            ]);
            $this->notifySeller($locked, 'Vérification terminée', 'Votre identité a été vérifiée. Vous pouvez maintenant utiliser les fonctionnalités vendeur autorisées.');

            return $locked->fresh(['seller.profile', 'documents', 'reviewer']);
        });
    }

    public function reject(
        SellerKycSubmission $submission,
        User $actor,
        string $reason
    ): SellerKycSubmission {
        return $this->decide(
            $submission,
            $actor,
            SellerKycSubmission::STATUS_REJECTED,
            'rejected',
            $reason
        );
    }

    private function decide(
        SellerKycSubmission $submission,
        User $actor,
        string $status,
        string $action,
        string $reason
    ): SellerKycSubmission {
        return DB::transaction(function () use ($submission, $actor, $status, $action, $reason) {
            $locked = $this->lockActionableSubmission($submission);
            $from = $locked->status;
            $locked->update([
                'status' => $status,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'decision_reason' => $reason,
            ]);

            if ($status === SellerKycSubmission::STATUS_REJECTED) {
                $locked->seller->sellerProfile()->update([
                    'kyc_status' => SellerProfile::KYC_REJECTED,
                    'kyc_verified_at' => null,
                    'kyc_rejection_reason' => $reason,
                    'is_verified' => false,
                ]);
                $this->notifySeller($locked, 'Dossier KYC refusé', "Votre dossier KYC a été refusé. Motif : {$reason}");
            } else {
                $this->notifySeller($locked, 'Correction KYC demandée', "Une correction est nécessaire pour votre dossier KYC : {$reason}");
            }

            $this->recordReview($locked, $actor, $action, $from, $status, $reason);
            $this->recordAdminAudit($actor, $action . '_kyc', $locked, ['status' => $from], [
                'status' => $status,
                'reference' => $locked->reference,
                'reason' => $reason,
            ]);

            return $locked->fresh(['seller.profile', 'documents', 'reviewer']);
        });
    }

    private function lockActionableSubmission(SellerKycSubmission $submission): SellerKycSubmission
    {
        $locked = SellerKycSubmission::query()
            ->with('seller.sellerProfile')
            ->lockForUpdate()
            ->findOrFail($submission->id);

        if (!in_array($locked->status, [
            SellerKycSubmission::STATUS_SUBMITTED,
            SellerKycSubmission::STATUS_UNDER_REVIEW,
        ], true)) {
            throw new ConflictHttpException('Une décision a déjà été prise pour ce dossier.');
        }
        if (!$locked->seller?->sellerProfile) {
            throw new ConflictHttpException('Le profil boutique de ce vendeur est introuvable.');
        }

        return $locked;
    }

    private function recordReview(
        SellerKycSubmission $submission,
        User $actor,
        string $action,
        ?string $from,
        string $to,
        ?string $reason = null
    ): void {
        SellerKycReview::create([
            'submission_id' => $submission->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
        ]);
    }

    private function recordAdminAudit(
        User $actor,
        string $action,
        SellerKycSubmission $submission,
        array $oldData,
        array $newData
    ): void {
        AdminLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'kyc',
            'description' => "Action KYC sur le dossier {$submission->reference}.",
            'target_type' => SellerKycSubmission::class,
            'target_id' => (string) $submission->id,
            'old_data' => $oldData,
            'new_data' => $newData,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'is_successful' => true,
        ]);
    }

    private function notifySeller(SellerKycSubmission $submission, string $title, string $body): void
    {
        Notification::create([
            'user_id' => $submission->seller_id,
            'title' => $title,
            'body' => $body,
            'type' => 'system',
            'target_type' => 'seller_kyc_submission',
            'target_id' => (string) $submission->id,
            'is_read' => false,
            'received_at' => now(),
            'is_active' => true,
        ]);
    }
}
