<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Support\Notification;
use App\Models\User;
use App\Models\User\UserNotificationPreference;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VisitService
{
    private const SLOT_MINUTES = 60;

    public function request(User $tenant, array $data): Visit
    {
        return DB::transaction(function () use ($tenant, $data) {
            $listing = Listing::query()
                ->visibleInCatalog()
                ->lockForUpdate()
                ->findOrFail($data['listing_id']);

            if ($listing->owner_id === $tenant->id) {
                throw ValidationException::withMessages([
                    'listing_id' => 'Vous ne pouvez pas demander une visite de votre propre logement.',
                ]);
            }

            $requestedFor = Carbon::parse($data['requested_for']);
            if ($requestedFor->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'requested_for' => 'La date souhaitée doit être dans le futur.',
                ]);
            }

            // Serialize requests for the same listing via the listing row lock above.
            // This prevents an identical active request from being created twice.
            $duplicate = Visit::query()
                ->where('listing_id', $listing->id)
                ->where('tenant_id', $tenant->id)
                ->where('requested_for', $requestedFor)
                ->whereIn('status', [
                    'pending',
                    'awaiting_tenant_confirmation',
                    'reschedule_pending',
                    'confirmed',
                ])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'requested_for' => 'Une demande active existe déjà pour ce logement et ce créneau.',
                ]);
            }

            $visit = Visit::create([
                'reference' => 'VST-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'listing_id' => $listing->id,
                'tenant_id' => $tenant->id,
                'owner_id' => $listing->owner_id,
                'requested_for' => $requestedFor,
                'message' => $data['message'] ?? null,
                'status' => 'pending',
            ]);

            $this->record(
                $visit,
                'requested',
                null,
                'pending',
                $tenant,
                metadata: ['requested_for' => $requestedFor->toISOString()],
            );
            $this->notify(
                $visit,
                [$visit->owner_id],
                'Nouvelle demande de visite',
                'Un locataire souhaite visiter « '.$listing->title.' ». ',
                'requested',
            );

            return $this->loadDetails($visit);
        });
    }

    public function accept(Visit $visit, User $owner): Visit
    {
        return DB::transaction(function () use ($visit, $owner) {
            $visit = $this->lockVisit($visit, $owner);
            $this->ensure($visit->owner_id === $owner->id && $visit->status === 'pending');
            $this->assertListingStillVisitEligible($visit);
            if (! $visit->requested_for || $visit->requested_for->isPast()) {
                throw ValidationException::withMessages([
                    'requested_for' => 'Le créneau demandé est déjà passé. Proposez une nouvelle date.',
                ]);
            }

            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'awaiting_tenant_confirmation',
                'proposed_for' => $visit->requested_for,
                'proposed_by' => $owner->id,
            ])->save();
            $this->record($visit, 'owner_accepted', $oldStatus, $visit->status, $owner);
            $this->notify(
                $visit,
                [$visit->tenant_id],
                'Votre demande a été acceptée',
                'Le propriétaire est disponible à la date proposée. Confirmez le créneau.',
                'accepted',
            );

            return $this->loadDetails($visit);
        });
    }

    public function confirm(Visit $visit, User $actor): Visit
    {
        return DB::transaction(function () use ($visit, $actor) {
            $visit = $this->lockVisit($visit, $actor);
            $isTenant = $actor->id === $visit->tenant_id;
            $isInitialConfirmation = $visit->status === 'awaiting_tenant_confirmation'
                && $isTenant;
            $isCounterpartyConfirmation = $visit->status === 'reschedule_pending'
                && $visit->proposed_by !== $actor->id;

            $this->ensure($isInitialConfirmation || $isCounterpartyConfirmation);

            $this->assertListingStillVisitEligible($visit);

            $scheduledAt = $visit->proposed_for;
            if (! $scheduledAt || $scheduledAt->isPast()) {
                throw ValidationException::withMessages([
                    'visit' => 'Aucun créneau n’est proposé pour cette visite.',
                ]);
            }

            $this->lockOwner($visit->owner_id);
            if ($this->hasScheduleConflict($visit, $scheduledAt)) {
                throw ValidationException::withMessages([
                    'proposed_for' => 'Ce créneau chevauche une autre visite confirmée.',
                ]);
            }

            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'confirmed',
                'scheduled_at' => $scheduledAt,
                'confirmed_at' => now(),
                'proposed_for' => null,
                'proposed_by' => null,
            ])->save();
            $this->record(
                $visit,
                'confirmed',
                $oldStatus,
                $visit->status,
                $actor,
                metadata: ['scheduled_at' => $scheduledAt->toISOString()],
            );
            $this->notify(
                $visit,
                [$actor->id === $visit->tenant_id ? $visit->owner_id : $visit->tenant_id],
                'Visite confirmée',
                'Les deux parties ont confirmé le créneau de la visite.',
                'confirmed',
            );

            return $this->loadDetails($visit);
        });
    }

    public function reject(Visit $visit, User $owner, ?string $reason): Visit
    {
        return DB::transaction(function () use ($visit, $owner, $reason) {
            $visit = $this->lockVisit($visit, $owner);
            $this->ensure($visit->owner_id === $owner->id && $visit->status === 'pending');

            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
            ])->save();
            $this->record($visit, 'rejected', $oldStatus, $visit->status, $owner, $reason);
            $this->notify(
                $visit,
                [$visit->tenant_id],
                'Demande de visite refusée',
                $reason ?: 'Le propriétaire ne peut pas accepter cette demande.',
                'rejected',
            );

            return $this->loadDetails($visit);
        });
    }

    public function proposeTime(
        Visit $visit,
        User $actor,
        Carbon $proposedFor,
        ?string $reason,
    ): Visit {
        return DB::transaction(function () use ($visit, $actor, $proposedFor, $reason) {
            $visit = $this->lockVisit($visit, $actor);
            $this->ensure(
                in_array($actor->id, [$visit->tenant_id, $visit->owner_id], true)
                && in_array($visit->status, [
                    'pending',
                    'awaiting_tenant_confirmation',
                    'confirmed',
                ], true),
            );

            $oldStatus = $visit->status;
            if ($proposedFor->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'proposed_for' => 'Le nouveau créneau doit être dans le futur.',
                ]);
            }

            $this->assertListingStillVisitEligible($visit);
            $previousScheduledAt = $visit->scheduled_at;

            $visit->forceFill([
                'status' => 'reschedule_pending',
                'proposed_for' => $proposedFor,
                'proposed_by' => $actor->id,
                // Keep the previous appointment in history, not as the active date.
                'scheduled_at' => null,
            ])->save();
            $this->record(
                $visit,
                'time_proposed',
                $oldStatus,
                $visit->status,
                $actor,
                $reason,
                [
                    'proposed_for' => $proposedFor->toISOString(),
                    'previous_scheduled_at' => $previousScheduledAt?->toISOString(),
                ],
            );

            $recipient = $actor->id === $visit->tenant_id
                ? $visit->owner_id
                : $visit->tenant_id;
            $this->notify(
                $visit,
                [$recipient],
                'Nouveau créneau proposé',
                'Une nouvelle date de visite vous est proposée. Consultez la demande pour répondre.',
                'time_proposed',
            );

            return $this->loadDetails($visit);
        });
    }

    public function cancel(Visit $visit, User $actor, ?string $reason): Visit
    {
        return DB::transaction(function () use ($visit, $actor, $reason) {
            $visit = $this->lockVisit($visit, $actor);
            $this->ensure(
                in_array($actor->id, [$visit->tenant_id, $visit->owner_id], true)
                && in_array($visit->status, [
                    'pending',
                    'awaiting_tenant_confirmation',
                    'reschedule_pending',
                    'confirmed',
                ], true),
            );

            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
                'proposed_for' => null,
                'proposed_by' => null,
            ])->save();
            $this->record($visit, 'cancelled', $oldStatus, $visit->status, $actor, $reason);
            $recipient = $actor->id === $visit->tenant_id
                ? $visit->owner_id
                : $visit->tenant_id;
            $this->notify(
                $visit,
                [$recipient],
                'Visite annulée',
                $reason ?: 'La visite a été annulée.',
                'cancelled',
            );

            return $this->loadDetails($visit);
        });
    }

    public function complete(Visit $visit, User $owner, bool $noShow, ?array $noShowDetails = null): Visit
    {
        return DB::transaction(function () use ($visit, $owner, $noShow, $noShowDetails) {
            $visit = $this->lockVisit($visit, $owner);
            $this->ensure(
                $visit->owner_id === $owner->id
                && $visit->status === 'confirmed'
                && $visit->scheduled_at?->isPast(),
            );

            $oldStatus = $visit->status;
            $newStatus = $noShow ? 'no_show' : 'completed';
            $visit->forceFill([
                'status' => $newStatus,
                'completed_at' => $noShow ? null : now(),
                'no_show_by' => $noShow ? ($noShowDetails['no_show_by'] ?? 'unknown') : null,
                'no_show_reason' => $noShow ? ($noShowDetails['reason'] ?? null) : null,
                'no_show_reported_by' => $noShow ? $owner->id : null,
            ])->save();
            $this->record(
                $visit,
                $newStatus,
                $oldStatus,
                $newStatus,
                $owner,
                $noShow ? ($noShowDetails['reason'] ?? null) : null,
                $noShow ? ['no_show_by' => $noShowDetails['no_show_by'] ?? 'unknown'] : null,
            );
            $this->notify(
                $visit,
                [$visit->tenant_id],
                $noShow ? 'Visite non honorée' : 'Visite terminée',
                $noShow
                    ? 'Le propriétaire a indiqué que la visite n’a pas eu lieu.'
                    : 'Le propriétaire a marqué la visite comme terminée.',
                $newStatus,
            );

            return $this->loadDetails($visit);
        });
    }

    public function expireIfOverdue(Visit $candidate, int $responseHours): bool
    {
        return DB::transaction(function () use ($candidate, $responseHours) {
            $visit = Visit::query()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->first();

            if (! $visit
                || $visit->status !== 'pending'
                || ! $visit->created_at
                || $visit->created_at->gt(now()->subHours($responseHours))) {
                return false;
            }

            $oldStatus = $visit->status;
            $visit->forceFill(['status' => 'expired'])->save();
            $this->record($visit, 'expired', $oldStatus, 'expired', null);
            $this->notify(
                $visit,
                [$visit->tenant_id, $visit->owner_id],
                'Demande de visite expirée',
                'La demande de visite est arrivée à échéance sans réponse.',
                'expired',
            );

            return true;
        });
    }

    public function loadDetails(Visit $visit): Visit
    {
        return $visit->load([
            'listing.image',
            'tenant.profile',
            'owner.profile',
            'histories.actor.profile',
        ]);
    }

    private function lockVisit(Visit $visit, User $actor): Visit
    {
        return Visit::query()
            ->whereKey($visit->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockOwner(int $ownerId): void
    {
        User::query()->whereKey($ownerId)->lockForUpdate()->firstOrFail();
    }

    private function hasScheduleConflict(Visit $visit, Carbon $start): bool
    {
        // Fixed-duration overlap: existing_start < candidate_end AND
        // existing_start > candidate_start - slot_duration.
        $slotMinutes = max(1, (int) config('visits.slot_duration_minutes', self::SLOT_MINUTES));
        $end = $start->copy()->addMinutes($slotMinutes);
        $earliestNonOverlappingStart = $start->copy()->subMinutes($slotMinutes);

        return Visit::query()
            ->where('owner_id', $visit->owner_id)
            ->where('status', 'confirmed')
            ->whereNotNull('scheduled_at')
            ->where('id', '!=', $visit->id)
            ->where('scheduled_at', '<', $end)
            ->where('scheduled_at', '>', $earliestNonOverlappingStart)
            ->exists();
    }

    private function assertListingStillVisitEligible(Visit $visit): void
    {
        $listing = Listing::query()
            ->whereKey($visit->listing_id)
            ->lockForUpdate()
            ->first();

        if (! $listing || ! $listing->isVisibleInCatalog()) {
            throw ValidationException::withMessages([
                'listing_id' => 'Ce logement n’est plus disponible pour organiser une visite.',
            ]);
        }
    }

    private function record(
        Visit $visit,
        string $action,
        ?string $oldStatus,
        string $newStatus,
        ?User $actor,
        ?string $reason = null,
        ?array $metadata = null,
    ): void {
        VisitStatusHistory::create([
            'visit_id' => $visit->id,
            'action' => $action,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by' => $actor?->id,
            'reason' => $reason,
            'metadata' => $metadata,
        ]);
    }

    private function notify(
        Visit $visit,
        array $recipientIds,
        string $title,
        string $body,
        string $event,
    ): void {
        $historyId = $visit->histories()->latest('id')->value('id');
        foreach (array_unique($recipientIds) as $recipientId) {
            if (! $this->notificationsEnabled((int) $recipientId, 'visit_updates')) {
                continue;
            }

            Notification::create([
                'user_id' => $recipientId,
                'title' => $title,
                'body' => trim($body),
                'data' => ['visit_id' => $visit->id, 'action' => $event],
                'deduplication_key' => "visit:{$visit->id}:history:{$historyId}:user:{$recipientId}",
                'type' => 'system',
                'target_type' => 'visit',
                'target_id' => (string) $visit->id,
                'is_read' => false,
                'is_active' => true,
                'received_at' => now(),
            ]);
        }
    }

    private function notificationsEnabled(int $userId, string $eventKey): bool
    {
        $globalEnabled = UserNotificationPreference::query()
            ->where('user_id', $userId)
            ->where('event_key', 'all_notifications')
            ->value('in_app_enabled');
        if ($globalEnabled !== null && ! (bool) $globalEnabled) {
            return false;
        }

        $enabled = UserNotificationPreference::query()
            ->where('user_id', $userId)
            ->where('event_key', $eventKey)
            ->value('in_app_enabled');

        return $enabled === null || (bool) $enabled;
    }

    private function ensure(bool $condition): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([
                'visit' => 'Cette action n’est pas autorisée pour le statut actuel de la visite.',
            ]);
        }
    }
}
