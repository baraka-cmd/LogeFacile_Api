<?php

namespace App\Services;

use App\Models\User;
use App\Models\Visit;
use App\Models\VisitDispute;
use App\Models\VisitDisputeEvent;
use App\Models\VisitDisputeMessage;
use App\Models\VisitDisputeEvidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class VisitDisputeService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function openByAdmin(Visit $visit, User $actor, array $data): VisitDispute
    {
        $subjectId = $data['subject_user_id'] ?? null;
        if ($subjectId !== null && !in_array((int) $subjectId, [$visit->tenant_id, $visit->owner_id], true)) {
            throw ValidationException::withMessages(['subject_user_id' => 'Le participant ne correspond pas à cette visite.']);
        }
        $eventIds = $data['contested_event_ids'] ?? [];
        if ($eventIds && $visit->histories()->whereIn('id', $eventIds)->count() !== count(array_unique($eventIds))) {
            throw ValidationException::withMessages(['contested_event_ids' => 'Un événement ne correspond pas à cette visite.']);
        }
        return DB::transaction(function () use ($visit, $actor, $data, $subjectId, $eventIds) {
            $dispute = VisitDispute::create([
                'visit_id' => $visit->id, 'opened_by' => $actor->id,
                'subject_type' => $subjectId ? 'participant' : 'administrative',
                'subject_user_id' => $subjectId, 'category' => $data['category'],
                'description' => $data['description'], 'status' => 'open',
                'contested_event_ids' => $eventIds,
            ]);
            $this->event($dispute, $actor, 'opened_by_administration', null, ['status' => 'open'], $data['description']);
            foreach ([$visit->tenant_id, $visit->owner_id] as $recipientId) {
                $this->notifications->notifyVisitDisputeUpdate(
                    $dispute, (int) $recipientId, 'opened_by_admin',
                    'Incident de visite en cours d’examen',
                    'L’administration a ouvert un dossier concernant une visite à laquelle vous participez.',
                );
            }
            return $dispute->fresh(['visit', 'events']);
        });
    }

    public function open(Visit $visit, User $actor, array $data): VisitDispute
    {
        abort_unless(in_array($actor->id, [$visit->tenant_id, $visit->owner_id], true), 403);
        $eventIds = $data['contested_event_ids'] ?? [];
        if ($eventIds && $visit->histories()->whereIn('id', $eventIds)->count() !== count(array_unique($eventIds))) {
            throw ValidationException::withMessages(['contested_event_ids' => 'Un événement ne correspond pas à cette visite.']);
        }

        return DB::transaction(function () use ($visit, $actor, $data, $eventIds) {
            $dispute = VisitDispute::create([
                'visit_id' => $visit->id,
                'opened_by' => $actor->id,
                'subject_type' => 'participant',
                'subject_user_id' => $actor->id === $visit->tenant_id ? $visit->owner_id : $visit->tenant_id,
                'category' => $data['category'],
                'description' => $data['description'],
                'status' => 'open',
                'contested_event_ids' => $eventIds,
            ]);
            $this->event($dispute, $actor, 'opened', null, ['status' => 'open'], $data['description']);
            $recipientId = $dispute->subject_user_id;
            $this->notifications->notifyVisitDisputeUpdate(
                $dispute, (int) $recipientId, 'opened',
                'Contestation liée à une visite',
                'Une contestation a été ouverte au sujet d’une visite à laquelle vous participez.',
            );
            return $dispute->fresh(['visit', 'messages', 'events']);
        });
    }

    public function assign(VisitDispute $dispute, User $actor, ?User $assignee): VisitDispute
    {
        return DB::transaction(function () use ($dispute, $actor, $assignee) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            if ($assignee && (!($assignee->isAdmin() || $assignee->hasRole('admin_staff')) || !$assignee->canAccessApplication())) {
                throw ValidationException::withMessages(['assigned_to' => 'Le compte sélectionné ne peut pas traiter les dossiers administratifs.']);
            }
            $old = ['assigned_to' => $locked->assigned_to];
            $locked->assigned_to = $assignee?->id;
            $locked->save();
            $assignmentEvent = $this->event($locked, $actor, 'assigned', $old, ['assigned_to' => $locked->assigned_to]);
            if ($assignee && $assignee->id !== $actor->id) {
                $this->notifications->notifyVisitDisputeUpdate(
                    $locked, (int) $assignee->id, 'assigned',
                    'Nouveau dossier de contestation attribué',
                    'Un dossier de contestation de visite vous a été attribué.',
                    ['event_id' => $assignmentEvent->id],
                );
            }
            return $locked->fresh(['assignee', 'visit']);
        });
    }

    public function requestExplanation(VisitDispute $dispute, User $actor, User $recipient, string $body, ?int $hours): VisitDisputeMessage
    {
        return DB::transaction(function () use ($dispute, $actor, $recipient, $body, $hours) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            $visit = $locked->visit;
            abort_unless(in_array($recipient->id, [$visit->tenant_id, $visit->owner_id], true), 422);
            $message = VisitDisputeMessage::create([
                'dispute_id' => $locked->id, 'sender_id' => $actor->id, 'recipient_id' => $recipient->id,
                'message_type' => 'request', 'visibility' => 'recipient', 'body' => $body,
                'response_due_at' => $hours ? now()->addHours($hours) : null, 'created_at' => now(),
            ]);
            $this->refreshPendingStatus($locked, $actor, true);
            $this->event($locked, $actor, 'explanation_requested', null, [
                'status' => $locked->status,
                'message_id' => $message->id,
            ]);
            $this->notifications->notifyVisitDisputeUpdate(
                $locked, $recipient->id, 'explanation_requested',
                'Explications demandées',
                'L’administration demande des précisions au sujet d’une visite.',
                ['message_id' => $message->id],
            );
            return $message->fresh(['sender', 'recipient']);
        });
    }

    public function respond(VisitDisputeMessage $requestMessage, User $actor, string $body): VisitDisputeMessage
    {
        return DB::transaction(function () use ($requestMessage, $actor, $body) {
            $messageReference = VisitDisputeMessage::query()->findOrFail($requestMessage->id);
            $dispute = VisitDispute::query()->lockForUpdate()->findOrFail($messageReference->dispute_id);
            $locked = VisitDisputeMessage::query()->lockForUpdate()->findOrFail($messageReference->id);
            $this->ensureOpen($dispute);
            abort_unless(in_array($locked->message_type, ['request', 'evidence_request'], true) && $locked->recipient_id === $actor->id && $locked->responded_at === null, 403);
            $response = VisitDisputeMessage::create([
                'dispute_id' => $locked->dispute_id, 'sender_id' => $actor->id,
                'recipient_id' => $locked->sender_id, 'response_to_message_id' => $locked->id,
                'message_type' => 'response', 'visibility' => 'recipient', 'body' => $body, 'created_at' => now(),
            ]);
            $locked->responded_at = now();
            $locked->save();
            $this->refreshPendingStatus($dispute, $actor);
            $this->event(
                $dispute,
                $actor,
                $locked->message_type === 'evidence_request' ? 'evidence_response_received' : 'explanation_received',
                null,
                ['message_id' => $response->id],
            );
            $staffRecipients = array_unique(array_filter([
                $dispute->assigned_to,
                $locked->sender_id,
            ]));
            foreach ($staffRecipients as $recipientId) {
                if ((int) $recipientId === $actor->id) {
                    continue;
                }
                $this->notifications->notifyVisitDisputeUpdate(
                    $dispute, (int) $recipientId, 'response_received',
                    'Réponse reçue sur une contestation',
                    'Un participant a répondu à votre demande d’explications ou de preuve.',
                    ['message_id' => $response->id],
                );
            }
            return $response->fresh(['sender', 'recipient']);
        });
    }

    public function requestEvidence(VisitDispute $dispute, User $actor, User $recipient, string $body, ?int $hours): VisitDisputeMessage
    {
        return DB::transaction(function () use ($dispute, $actor, $recipient, $body, $hours) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            abort_unless(in_array($recipient->id, [$locked->visit->tenant_id, $locked->visit->owner_id], true), 422);
            $message = VisitDisputeMessage::create([
                'dispute_id' => $locked->id, 'sender_id' => $actor->id, 'recipient_id' => $recipient->id,
                'message_type' => 'evidence_request', 'visibility' => 'recipient', 'body' => $body,
                'response_due_at' => $hours ? now()->addHours($hours) : null, 'created_at' => now(),
            ]);
            $this->refreshPendingStatus($locked, $actor, true);
            $this->event($locked, $actor, 'evidence_requested', null, [
                'status' => $locked->status,
                'message_id' => $message->id,
            ]);
            $this->notifications->notifyVisitDisputeUpdate(
                $locked, $recipient->id, 'evidence_requested',
                'Preuve complémentaire demandée',
                'L’administration demande un élément complémentaire pour une contestation.',
                ['message_id' => $message->id],
            );
            return $message->fresh(['sender', 'recipient']);
        });
    }

    public function dismiss(VisitDispute $dispute, User $actor, string $reason): VisitDispute
    {
        return DB::transaction(function () use ($dispute, $actor, $reason) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            $old = ['status' => $locked->status];
            $locked->forceFill(['status' => 'dismissed', 'resolution_reason' => $reason, 'resolved_by' => $actor->id, 'resolved_at' => now()])->save();
            $this->event($locked, $actor, 'dismissed', $old, ['status' => 'dismissed', 'resolved_by' => $actor->id], $reason);
            foreach ([$locked->visit->tenant_id, $locked->visit->owner_id] as $recipientId) {
                $this->notifications->notifyVisitDisputeUpdate(
                    $locked, (int) $recipientId, 'dismissed',
                    'Contestation clôturée',
                    'L’administration a clôturé le dossier de contestation.',
                );
            }
            return $locked->fresh(['visit', 'resolver', 'events']);
        });
    }

    public function addEvidence(VisitDispute $dispute, User $actor, UploadedFile $file): VisitDisputeEvidence
    {
        $this->ensureOpen($dispute);
        abort_unless(in_array($actor->id, [$dispute->visit->tenant_id, $dispute->visit->owner_id], true), 403);

        $path = $file->store('visit-disputes/'.$dispute->id, 'local');
        if (!$path) {
            throw new \RuntimeException('Le stockage privé de la preuve a échoué.');
        }

        try {
            return DB::transaction(function () use ($dispute, $actor, $file, $path) {
                $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
                $this->ensureOpen($locked);
                abort_unless(in_array($actor->id, [$locked->visit->tenant_id, $locked->visit->owner_id], true), 403);

                $pendingEvidenceRequest = VisitDisputeMessage::query()
                    ->where('dispute_id', $locked->id)
                    ->where('message_type', 'evidence_request')
                    ->where('recipient_id', $actor->id)
                    ->whereNull('responded_at')
                    ->latest('created_at')
                    ->lockForUpdate()
                    ->first();

                $evidence = VisitDisputeEvidence::create([
                    'dispute_id' => $locked->id, 'submitted_by' => $actor->id,
                    'request_message_id' => $pendingEvidenceRequest?->id,
                    'storage_disk' => 'local', 'storage_path' => $path,
                    'original_name' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                    'mime_type' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(),
                    'created_at' => now(),
                ]);

                if ($pendingEvidenceRequest) {
                    $pendingEvidenceRequest->responded_at = now();
                    $pendingEvidenceRequest->save();
                }

                $previousStatus = $locked->status;
                $this->refreshPendingStatus($locked, $actor);
                if ($previousStatus !== $locked->status && $locked->status === 'under_review') {
                    $this->event($locked, $actor, 'evidence_request_fulfilled', ['status' => $previousStatus], [
                        'status' => 'under_review',
                        'evidence_id' => $evidence->id,
                        'message_id' => $pendingEvidenceRequest?->id,
                    ]);
                }

                $this->event($locked, $actor, 'evidence_added', null, [
                    'evidence_id' => $evidence->id,
                    'request_message_id' => $pendingEvidenceRequest?->id,
                ]);

                $staffRecipients = array_unique(array_filter([
                    $locked->assigned_to,
                    $pendingEvidenceRequest?->sender_id,
                    $locked->opened_by,
                ]));
                foreach ($staffRecipients as $recipientId) {
                    if ((int) $recipientId === $actor->id) {
                        continue;
                    }
                    $this->notifications->notifyVisitDisputeUpdate(
                        $locked, (int) $recipientId, 'evidence_received',
                        'Nouvelle preuve reçue',
                        'Un participant a ajouté une pièce justificative à un dossier de contestation.',
                        ['evidence_id' => $evidence->id],
                    );
                }

                return $evidence;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function resolve(VisitDispute $dispute, User $actor, string $resolution, string $reason, bool $notifyParticipants = true): VisitDispute
    {
        return DB::transaction(function () use ($dispute, $actor, $resolution, $reason, $notifyParticipants) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            $old = ['status' => $locked->status, 'resolution_type' => $locked->resolution_type];
            $locked->forceFill([
                'status' => 'resolved', 'resolution_type' => $resolution,
                'resolution_reason' => $reason, 'resolved_by' => $actor->id, 'resolved_at' => now(),
            ])->save();
            $this->event($locked, $actor, 'resolved', $old, [
                'status' => 'resolved', 'resolution_type' => $resolution,
                'resolved_by' => $actor->id, 'resolved_at' => $locked->resolved_at?->toISOString(),
                'participants_notified' => $notifyParticipants,
            ], $reason);
            if ($notifyParticipants) {
                foreach ([$locked->visit->tenant_id, $locked->visit->owner_id] as $recipientId) {
                    $this->notifications->notifyVisitDisputeUpdate(
                        $locked, (int) $recipientId, 'resolved',
                        'Décision sur une contestation de visite',
                        'Une décision administrative a été enregistrée pour une visite.',
                    );
                }
            }
            return $locked->fresh(['visit', 'resolver', 'events']);
        });
    }

    public function escalate(VisitDispute $dispute, User $actor, User $recipient, string $reason)
    {
        return DB::transaction(function () use ($dispute, $actor, $recipient, $reason) {
            $locked = VisitDispute::query()->lockForUpdate()->findOrFail($dispute->id);
            $this->ensureOpen($locked);
            if (! $recipient->isAdmin() || ! $recipient->canAccessApplication() || $recipient->id === $actor->id) {
                throw ValidationException::withMessages([
                    'recipient_id' => 'L’escalade doit être transmise à un administrateur actif distinct de l’agent courant.',
                ]);
            }
            $old = ['status' => $locked->status, 'escalated_to' => $locked->escalated_to];
            $locked->forceFill(['status' => 'escalated', 'escalated_to' => $recipient->id])->save();
            $escalationEvent = $this->event($locked, $actor, 'escalated', $old, ['status' => 'escalated', 'escalated_to' => $locked->escalated_to], $reason);
            if ($recipient->id !== $actor->id) {
                $this->notifications->notifyVisitDisputeUpdate(
                    $locked, (int) $recipient->id, 'escalated_assignment',
                    'Dossier de contestation transmis',
                    'Un dossier de contestation de visite vous a été transmis pour examen.',
                    ['event_id' => $escalationEvent->id],
                );
            }
            foreach ([$locked->visit->tenant_id, $locked->visit->owner_id] as $recipientId) {
                $this->notifications->notifyVisitDisputeUpdate(
                    $locked, (int) $recipientId, 'escalated',
                    'Contestation transmise à un niveau supérieur',
                    'Votre dossier de contestation a été transmis pour un examen complémentaire.',
                    ['event_id' => $escalationEvent->id],
                );
            }
            return $locked->fresh(['visit', 'assignee']);
        });
    }

    public function download(VisitDisputeEvidence $evidence)
    {
        abort_unless(Storage::disk($evidence->storage_disk)->exists($evidence->storage_path), 404);
        return Storage::disk($evidence->storage_disk)->download($evidence->storage_path, $evidence->original_name);
    }

    private function refreshPendingStatus(
        VisitDispute $dispute,
        ?User $actor,
        bool $hasNewRequest = false,
    ): void {
        if ($dispute->status === 'escalated') {
            return;
        }

        if (! $hasNewRequest && ! in_array($dispute->status, ['awaiting_response', 'awaiting_evidence'], true)) {
            return;
        }

        $pendingMessages = $dispute->messages()
            ->whereIn('message_type', ['request', 'evidence_request'])
            ->whereNull('responded_at')
            ->get(['message_type']);

        $newStatus = $pendingMessages->contains(
            fn (VisitDisputeMessage $message) => $message->message_type === 'evidence_request'
        )
            ? 'awaiting_evidence'
            : ($pendingMessages->isNotEmpty() ? 'awaiting_response' : 'under_review');

        if ($dispute->status === $newStatus) {
            return;
        }

        $oldStatus = $dispute->status;
        $dispute->status = $newStatus;
        $dispute->save();
        $this->event($dispute, $actor, 'pending_requests_status_updated', ['status' => $oldStatus], [
            'status' => $newStatus,
        ]);
    }

    private function ensureOpen(VisitDispute $dispute): void
    {
        abort_if(in_array($dispute->status, ['resolved', 'dismissed'], true), 409, 'Ce dossier est déjà clôturé.');
    }

    private function event(VisitDispute $dispute, ?User $actor, string $type, ?array $old, ?array $new, ?string $reason = null): VisitDisputeEvent
    {
        return VisitDisputeEvent::create([
            'dispute_id' => $dispute->id, 'actor_id' => $actor?->id,
            'event_type' => $type, 'old_values' => $old, 'new_values' => $new,
            'reason' => $reason, 'created_at' => now(),
        ]);
    }
}