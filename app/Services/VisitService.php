<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Admin\Setting;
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
    use ListingModerationVisitActions;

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
            $hasActiveRequest = Visit::query()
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

            if ($hasActiveRequest) {
                throw ValidationException::withMessages([
                    'requested_for' => 'Cette même demande de visite a déjà été envoyée.',
                ]);
            }

            $visit = Visit::create([
                'reference' => 'VST-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'listing_id' => $listing->id,
                'tenant_id' => $tenant->id,
                'owner_id' => $listing->owner_id,
                'requested_for' => $requestedFor,
                'expires_at' => now()->addHours(max(1, (int) Setting::get('real_estate.visit_request_validity_hours', config('visits.expiration.owner_response_hours', 48)))),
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

            $scheduledAt = $visit->proposed_for;
            if (! $scheduledAt) {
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
                [$visit->tenant_id, $visit->owner_id],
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
            $canPropose = match ($visit->status) {
                'pending' => $actor->id === $visit->owner_id,
                'awaiting_tenant_confirmation' => $actor->id === $visit->tenant_id,
                'confirmed' => in_array($actor->id, [$visit->tenant_id, $visit->owner_id], true),
                default => false,
            };
            $this->ensure($canPropose);

            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'reschedule_pending',
                'proposed_for' => $proposedFor,
                'proposed_by' => $actor->id,
            ])->save();
            $this->record(
                $visit,
                'time_proposed',
                $oldStatus,
                $visit->status,
                $actor,
                $reason,
                [
                    'previous_scheduled_at' => $visit->getOriginal('scheduled_at'),
                    'previous_proposed_for' => $visit->getOriginal('proposed_for'),
                    'proposed_for' => $proposedFor->toISOString(),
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

    public function declineProposal(Visit $visit, User $actor, ?string $reason): Visit
    {
        return DB::transaction(function () use ($visit, $actor, $reason) {
            $visit = $this->lockVisit($visit, $actor);
            $this->ensure(
                in_array($visit->status, ['awaiting_tenant_confirmation', 'reschedule_pending'], true)
                && $visit->proposed_by !== $actor->id
                && in_array($actor->id, [$visit->tenant_id, $visit->owner_id], true),
            );

            $oldStatus = $visit->status;
            $declinedFor = $visit->proposed_for;
            $restoredStatus = $visit->scheduled_at ? 'confirmed' : 'pending';
            $proposerId = $visit->proposed_by;

            $visit->forceFill([
                'status' => $restoredStatus,
                'proposed_for' => null,
                'proposed_by' => null,
            ])->save();

            $this->record(
                $visit,
                'proposal_declined',
                $oldStatus,
                $restoredStatus,
                $actor,
                $reason,
                [
                    'declined_proposed_for' => $declinedFor?->toISOString(),
                    'restored_scheduled_at' => $visit->scheduled_at?->toISOString(),
                ],
            );
            $this->notify(
                $visit,
                [$proposerId],
                'Proposition de visite refusée',
                $reason ?: 'L’autre participant ne peut pas accepter ce créneau.',
                'proposal_declined',
            );

            return $this->loadDetails($visit);
        });
    }

    public function expireIfStale(Visit $visit): bool
    {
        return DB::transaction(function () use ($visit) {
            $locked = Visit::query()
                ->whereKey($visit->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return false;
            }

            $timeoutHours = match ($locked->status) {
                'pending' => (int) config('visits.expiration.owner_response_hours', 48),
                'awaiting_tenant_confirmation', 'reschedule_pending' =>
                    (int) config('visits.expiration.proposal_response_hours', 24),
                default => null,
            };

            if ($timeoutHours === null) {
                return false;
            }

            if ($locked->status === 'pending' && $locked->expires_at !== null) {
                if ($locked->expires_at->isFuture()) {
                    return false;
                }
            } else {
                $referenceTime = $locked->status === 'pending'
                    ? $locked->created_at
                    : $locked->updated_at;

                if (! $referenceTime || $referenceTime->gt(now()->subHours($timeoutHours))) {
                    return false;
                }
            }

            $oldStatus = $locked->status;
            $expiredProposal = $locked->proposed_for;
            $proposerId = $locked->proposed_by;
            $restoreConfirmedAppointment = $oldStatus === 'reschedule_pending'
                && $locked->scheduled_at !== null;
            $newStatus = $restoreConfirmedAppointment ? 'confirmed' : 'expired';

            $locked->forceFill([
                'status' => $newStatus,
                'proposed_for' => $restoreConfirmedAppointment ? null : $locked->proposed_for,
                'proposed_by' => $restoreConfirmedAppointment ? null : $locked->proposed_by,
            ])->save();

            $action = $restoreConfirmedAppointment ? 'proposal_expired' : 'expired';
            $reason = $restoreConfirmedAppointment
                ? 'La proposition de report a expiré. Le rendez-vous précédent est conservé.'
                : 'Le délai de réponse à cette demande ou proposition est dépassé.';

            $this->record(
                $locked,
                $action,
                $oldStatus,
                $newStatus,
                null,
                $reason,
                [
                    'expired_proposed_for' => $expiredProposal?->toISOString(),
                    'proposal_author_id' => $proposerId,
                    'timeout_hours' => $timeoutHours,
                    'restored_scheduled_at' => $restoreConfirmedAppointment
                        ? $locked->scheduled_at?->toISOString()
                        : null,
                ],
            );

            $this->notify(
                $locked,
                [$locked->tenant_id, $locked->owner_id],
                $restoreConfirmedAppointment ? 'Proposition de report expirée' : 'Demande de visite expirée',
                $reason,
                $action,
            );

            return true;
        });
    }

    public function cancelPendingForOwnerListingUnavailable(
        Listing $listing,
        User $owner,
        string $reason,
    ): int {
        return DB::transaction(function () use ($listing, $owner, $reason): int {
            $visits = Visit::query()
                ->where('listing_id', $listing->id)
                ->whereIn('status', [
                    'pending',
                    'awaiting_tenant_confirmation',
                    'reschedule_pending',
                ])
                ->lockForUpdate()
                ->get();

            foreach ($visits as $visit) {
                $this->cancel($visit, $owner, $reason);
            }

            return $visits->count();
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

    public function loadDetails(Visit $visit): Visit
    {
        return $visit->load([
            'listing.image',
            'tenant.profile',
            'owner.profile',
            'histories.actor.profile',
            'proposer.profile',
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
        $end = $start->copy()->addMinutes(self::SLOT_MINUTES);
        $earliestStart = $start->copy()->subMinutes(self::SLOT_MINUTES);

        return Visit::query()
            ->where('owner_id', $visit->owner_id)
            ->where('status', 'confirmed')
            ->whereNotNull('scheduled_at')
            ->where('id', '!=', $visit->id)
            ->where('scheduled_at', '<', $end)
            ->where('scheduled_at', '>', $earliestStart)
            ->exists();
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
            try {
                if (! $this->notificationsEnabled((int) $recipientId, 'visit_updates')) {
                    continue;
                }

                $notification = Notification::withTrashed()->firstOrCreate([
                    'user_id' => $recipientId,
                    'deduplication_key' => "visit:{$visit->id}:history:{$historyId}:user:{$recipientId}",
                ], [
                    'title' => $title,
                    'body' => trim($body),
                    'data' => ['visit_id' => $visit->id, 'action' => $event],
                    'type' => 'system',
                    'target_type' => 'visit',
                    'target_id' => (string) $visit->id,
                    'is_read' => false,
                    'is_active' => true,
                    'received_at' => now(),
                ]);

                if ($notification->trashed()) {
                    $notification->restore();
                }
            } catch (\Throwable $notificationException) {
                report($notificationException);
            }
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
