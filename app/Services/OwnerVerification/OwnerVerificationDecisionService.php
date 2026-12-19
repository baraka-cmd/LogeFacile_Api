<?php

namespace App\Services\OwnerVerification;

use App\Models\Admin\AdminLog;
use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\OwnerVerification\OwnerVerificationEvent;
use App\Models\Support\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ForbiddenHttpException;

class OwnerVerificationDecisionService
{
    public function __construct(private readonly OwnerVerificationDocumentService $documents) {}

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

            $this->documents->assertRequiredDocuments($locked, true);
            $locked->update([
                'status' => 'approved',
                'identity_status' => 'verified',
                'authority_status' => 'verified',
                'decided_at' => now(),
                'decision_reason' => null,
            ]);
            $this->record($locked, $actor, 'case_approved', 'under_review', 'approved');
            $this->recordAdminAudit($actor, 'owner_verification_approved', $locked, [
                'status' => 'under_review',
                'identity_status' => 'verified',
                'authority_status' => 'verified',
            ], [
                'status' => 'approved',
                'identity_status' => 'verified',
                'authority_status' => 'verified',
            ]);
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
            $this->recordAdminAudit($actor, 'owner_verification_rejected', $locked, [
                'status' => 'under_review',
            ], [
                'status' => 'rejected',
                'reason_recorded' => true,
            ]);
            $this->notifyAfterCommit($locked, 'Décision sur votre vérification', 'Votre dossier n’a pas été approuvé. Connectez-vous à LogeFacile pour consulter le motif et les suites possibles.');

            return $locked->fresh(['documents', 'requests', 'assignedAgent']);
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
            'description' => "Décision administrative sur le dossier {$case->reference}.",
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
