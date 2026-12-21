<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\VisitDispute;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Models\Message;
use App\Models\Support\Notification;
use App\Models\User\UserNotificationPreference;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    public function notifyAccountRegistered(User $user): void
    {
        $this->createOnce(
            (int) $user->id,
            'system',
            'Bienvenue sur LogeFacile',
            'Votre compte est créé. Vous pouvez maintenant découvrir les logements et gérer vos demandes de visite.',
            ['account_id' => $user->id, 'account_type' => $user->isOwner() ? 'owner' : 'tenant'],
            'account:'.$user->id.':registered',
            'account',
            (string) $user->id,
        );
    }

    /**
     * A public support reply is an essential service notification and is not
     * controlled by optional marketing or chat notification preferences.
     */

    /**
     * A public support reply is an essential service notification and is not
     * controlled by optional marketing or chat notification preferences.
     */
    public function notifySupportTicketReply(TicketMessage $message): void
    {
        if ($message->sender_type !== 'admin') {
            return;
        }

        $message->loadMissing('ticket.user');
        $ticket = $message->ticket;
        $recipientId = $ticket?->user_id;
        if (! $ticket || ! $recipientId) {
            return;
        }

        $this->createOnce(
            (int) $recipientId,
            'system',
            'Réponse du support LogeFacile',
            'Une réponse a été ajoutée à votre demande '.$ticket->ticket_number.'.',
            ['support_ticket_id' => $ticket->id, 'message_id' => $message->id],
            'support-ticket:'.$ticket->id.':reply:'.$message->id,
            'support_ticket',
            (string) $ticket->id,
        );
    }

    /**
     * Notify the assigned agent; if the ticket is unassigned, notify only
     * active staff members who actually have support-read permission.
     */
    public function notifySupportTicketRequesterReply(TicketMessage $message): void
    {
        if ($message->sender_type !== 'user') {
            return;
        }

        $message->loadMissing('ticket.assignedAgent');
        $ticket = $message->ticket;
        if (! $ticket) {
            return;
        }

        $assignedAgent = $ticket->assignedAgent;
        $assignedAgentCanReceive = $assignedAgent
            && $assignedAgent->canAccessApplication()
            && ($assignedAgent->isAdmin()
                || ($assignedAgent->hasRole('admin_staff') && $assignedAgent->hasPermission('admin.support.view')));

        $recipients = $assignedAgentCanReceive
            ? collect([$assignedAgent])
            : User::query()
                ->where('is_active', true)
                ->where('account_status', 'active')
                ->whereHas('roles', fn ($roles) => $roles
                    ->where('roles.is_active', true)
                    ->whereIn('roles.name', ['admin', 'admin_staff']))
                ->where(function ($query) {
                    $query->whereHas('roles', fn ($roles) => $roles->where('roles.name', 'admin')->where('roles.is_active', true))
                        ->orWhereHas('roles.permissions', fn ($permissions) => $permissions
                            ->where('permissions.is_active', true)
                            ->where('permissions.name', 'admin.support.view'));
                })
                ->get();

        foreach ($recipients as $recipient) {
            if (! $recipient->canAccessApplication()) {
                continue;
            }

            $this->createOnce(
                (int) $recipient->id,
                'system',
                'Nouvelle réponse à un ticket',
                'Le demandeur a répondu au ticket '.$ticket->ticket_number.'.',
                ['support_ticket_id' => $ticket->id, 'message_id' => $message->id],
                'support-ticket:'.$ticket->id.':requester-reply:'.$message->id.':user:'.$recipient->id,
                'support_ticket',
                (string) $ticket->id,
            );
        }
    }

    public function notifySupportTicketStatusChanged(
        SupportTicket $ticket,
        string $previousStatus,
        string $newStatus,
    ): void {
        if ($previousStatus === $newStatus || ! $ticket->user_id) {
            return;
        }

        $labels = [
            'open' => 'ouvert',
            'pending' => 'en attente de traitement',
            'in_progress' => 'en cours de traitement',
            'waiting_user' => 'en attente de votre réponse',
            'resolved' => 'résolu',
            'closed' => 'fermé',
            'reopened' => 'rouvert',
        ];
        $label = $labels[$newStatus] ?? $newStatus;

        $this->createOnce(
            (int) $ticket->user_id,
            'system',
            'Mise à jour de votre demande',
            'Le statut de votre ticket '.$ticket->ticket_number.' est maintenant : '.$label.'.',
            [
                'support_ticket_id' => $ticket->id,
                'previous_status' => $previousStatus,
                'status' => $newStatus,
            ],
            'support-ticket:'.$ticket->id.':status:'.$newStatus.':'.now()->format('YmdHis.u'),
            'support_ticket',
            (string) $ticket->id,
        );
    }

    public function notifySupportTicketAssigned(SupportTicket $ticket, User $agent): void
    {
        if (! $agent->canAccessApplication()) {
            return;
        }

        $this->createOnce(
            (int) $agent->id,
            'system',
            'Ticket de support affecté',
            'Le ticket '.$ticket->ticket_number.' vous a été affecté.',
            ['support_ticket_id' => $ticket->id],
            'support-ticket:'.$ticket->id.':assigned:'.$agent->id.':'.now()->format('YmdHis.u'),
            'support_ticket',
            (string) $ticket->id,
        );
    }

    public function notifyUrgentSupportTicketCreated(SupportTicket $ticket): void
    {
        if ($ticket->priority !== 'urgent') {
            return;
        }

        $staff = User::query()
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->where(function ($query) {
                $query->whereHas('roles', fn ($roles) => $roles
                    ->where('roles.name', 'admin')
                    ->where('roles.is_active', true))
                    ->orWhereHas('roles', fn ($roles) => $roles
                        ->where('roles.is_active', true)
                        ->whereHas('permissions', fn ($permissions) => $permissions
                            ->where('permissions.is_active', true)
                            ->where('permissions.name', 'admin.support.view')));
            })
            ->get();

        foreach ($staff as $recipient) {
            if (! $recipient->canAccessApplication()) {
                continue;
            }

            $this->createOnce(
                (int) $recipient->id,
                'system',
                'Ticket urgent à traiter',
                'Un ticket urgent '.$ticket->ticket_number.' nécessite une prise en charge.',
                ['support_ticket_id' => $ticket->id],
                'support-ticket:'.$ticket->id.':urgent-created:user:'.$recipient->id,
                'support_ticket',
                (string) $ticket->id,
                'urgent',
            );
        }
    }
    public function notifyMessageReceived(Message $message): void
    {
        $message->loadMissing('conversation');
        $conversation = $message->conversation;
        if (! $conversation) {
            return;
        }

        $recipientId = $message->sender_id === $conversation->tenant_id
            ? $conversation->owner_id
            : $conversation->tenant_id;
        if (! $this->notificationsEnabled($recipientId, 'messages')) {
            return;
        }

        $sender = $message->sender()->with('profile')->first();
        $senderName = $sender?->profile?->full_name ?: ($sender?->name ?: 'Un membre');
        $this->createOnce(
            $recipientId,
            'chat',
            'Nouveau message',
            'Vous avez reçu un nouveau message de '.$senderName.'.',
            [
                'conversation_uuid' => $conversation->uuid,
                'message_id' => $message->id,
            ],
            'conversation:'.$conversation->uuid.':message:'.$message->id,
            'conversation',
            $conversation->uuid,
        );
    }

    public function notifyListingPublished(Listing $listing): void
    {
        if (
            ! $listing->owner_id
            || ! $this->notificationsEnabled($listing->owner_id, 'listing_updates')
        ) {
            return;
        }

        $this->createOnce(
            $listing->owner_id,
            'listing_published',
            'Annonce publiée',
            'Votre logement a été publié et est visible dans le catalogue.',
            [
                'annonce_id' => $listing->id,
                'listing_id' => $listing->id,
            ],
            'listing:'.$listing->id.':published',
            'listing',
            (string) $listing->id,
        );
    }

    public function notifyAvailabilityChanged(Listing $listing, string $availabilityStatus): void
    {
        $tenantIds = ListingFavorite::query()
            ->where('listing_id', $listing->id)
            ->pluck('user_id')
            ->unique();

        foreach ($tenantIds as $tenantId) {
            if (! $this->notificationsEnabled((int) $tenantId, 'favorite_availability')) {
                continue;
            }

            $isRented = $availabilityStatus === 'rented';
            $this->createOnce(
                (int) $tenantId,
                $isRented ? 'favorite_listing_rented' : 'favorite_listing_available',
                $isRented ? 'Logement devenu indisponible' : 'Logement de nouveau disponible',
                $isRented
                    ? 'Un logement enregistré dans vos favoris est maintenant loué.'
                    : 'Un logement enregistré dans vos favoris est de nouveau disponible.',
                ['annonce_id' => $listing->id, 'listing_id' => $listing->id],
                'favorite:'.$listing->id.':'.$availabilityStatus,
                'listing',
                (string) $listing->id,
            );
        }
    }

    public function notifyOwnerListingModerated(Listing $listing, string $status): void
    {
        if (! $listing->owner_id
            || ! $this->notificationsEnabled($listing->owner_id, 'listing_updates')) {
            return;
        }

        $published = $status === 'published';
        $this->createOnce(
            $listing->owner_id,
            $published ? 'listing_restored' : 'listing_hidden',
            $published ? 'Annonce remise en ligne' : 'Annonce masquée',
            $published
                ? 'Votre annonce est de nouveau visible dans le catalogue.'
                : 'Votre annonce a été masquée après modération.',
            ['annonce_id' => $listing->id, 'listing_id' => $listing->id],
            'listing:'.$listing->id.':moderation:'.$status,
            'listing',
            (string) $listing->id,
        );
    }


    public function notifyOwnerModerationDecision(
        Listing $listing,
        string $action,
        int $eventId,
    ): void {
        if (! $listing->owner_id
            || ! $this->notificationsEnabled($listing->owner_id, 'listing_updates')) {
            return;
        }

        [$title, $body, $type] = match ($action) {
            'mark_compliant' => [
                'Annonce examinée',
                'Votre annonce a été déclarée conforme. Sa visibilité dépend toujours de son état de publication et de disponibilité.',
                'listing_moderation_compliant',
            ],
            'flag' => [
                'Annonce signalée pour examen',
                'Votre annonce nécessite une vérification complémentaire et peut être temporairement masquée.',
                'listing_moderation_flagged',
            ],
            'start_review' => [
                'Examen de votre annonce en cours',
                'Votre annonce est en cours d’examen par l’équipe de modération.',
                'listing_moderation_review',
            ],
            'remove' => [
                'Annonce retirée par la plateforme',
                'Votre annonce a été retirée à la suite d’une décision de modération. Consultez votre espace pour connaître les suites possibles.',
                'listing_moderation_removed',
            ],
            'reinstate' => [
                'Restriction administrative levée',
                'La restriction administrative a été levée. La publication reste soumise à votre propre état de publication et de disponibilité.',
                'listing_moderation_reinstated',
            ],
            default => [
                'Mise à jour de modération',
                'La situation administrative de votre annonce a été mise à jour.',
                'listing_moderation_updated',
            ],
        };

        $this->createOnce(
            $listing->owner_id,
            $type,
            $title,
            $body,
            ['annonce_id' => $listing->id, 'listing_id' => $listing->id, 'moderation_event_id' => $eventId],
            'listing:'.$listing->id.':moderation-event:'.$eventId,
            'listing',
            (string) $listing->id,
        );
    }

    public function notifyListingReviewReported(ListingReviewReport $report): void
    {
        $report->loadMissing('review.listing');
        $review = $report->review;
        if (! $review) {
            return;
        }

        $staff = User::query()
            ->where('is_active', true)
            ->where('account_status', 'active')
            ->where(function ($query) {
                $query->whereHas('roles', fn ($roles) => $roles
                    ->where('roles.name', 'admin')
                    ->where('roles.is_active', true))
                    ->orWhereHas('roles', fn ($roles) => $roles
                        ->where('roles.is_active', true)
                        ->whereHas('permissions', fn ($permissions) => $permissions
                            ->where('permissions.is_active', true)
                            ->whereIn('permissions.name', ['admin.listing_reviews.view_reports', 'admin.listing_reviews.moderate', 'moderate-review'])));
            })
            ->get();

        foreach ($staff as $recipient) {
            if (! $recipient->canAccessApplication()) {
                continue;
            }
            $this->createOnce(
                (int) $recipient->id,
                'system',
                'Nouvel avis signalé',
                'Un avis sur un logement a été signalé et nécessite un examen.',
                ['review_report_id' => $report->id, 'review_id' => $review->id, 'listing_id' => $review->listing_id],
                'listing-review-report:'.$report->id.':staff:'.$recipient->id,
                'listing_review_report',
                (string) $report->id,
            );
        }
    }


    public function notifyListingReviewPublished(ListingReview $review): void
    {
        $review->loadMissing('listing');
        $listing = $review->listing;

        if (! $listing?->owner_id || ! $this->notificationsEnabled($listing->owner_id, 'review_updates')) {
            return;
        }

        $this->createOnce(
            $listing->owner_id,
            'listing_review_published',
            'Nouvel avis reçu',
            'Un locataire a publié un avis sur « '.$listing->title.' ». ',
            [
                'review_id' => $review->id,
                'listing_id' => $listing->id,
            ],
            'review:'.$review->id.':published',
            'listing',
            (string) $listing->id,
        );
    }

    public function notifyListingReviewResponded(ListingReview $review, int $responseId): void
    {
        $review->loadMissing('listing');
        $listing = $review->listing;

        if (! $listing || ! $this->notificationsEnabled((int) $review->tenant_id, 'review_updates')) {
            return;
        }

        $this->createOnce(
            (int) $review->tenant_id,
            'listing_review_responded',
            'Réponse à votre avis',
            'Le propriétaire a répondu à votre avis sur « '.$listing->title.' ». ',
            [
                'review_id' => $review->id,
                'response_id' => $responseId,
                'listing_id' => $listing->id,
            ],
            'review:'.$review->id.':response',
            'listing',
            (string) $listing->id,
        );
    }

    public function notifyVisitDisputeUpdate(
        VisitDispute $dispute,
        int $userId,
        string $event,
        string $title,
        string $body,
        array $extraData = [],
    ): void {
        if (! $this->notificationsEnabled($userId, 'visit_disputes')) {
            return;
        }

        $deduplicationReference = $extraData['message_id']
            ?? $extraData['evidence_id']
            ?? $extraData['event_id']
            ?? $event;

        $this->createOnce(
            $userId,
            'system',
            $title,
            $body,
            ['visit_dispute_id' => $dispute->id, 'visit_id' => $dispute->visit_id] + $extraData,
            'visit-dispute:'.$dispute->id.':'.$event.':'.$deduplicationReference.':'.$userId,
            'visit_dispute',
            (string) $dispute->id,
        );
    }

    public function notifyListingReviewModerated(ListingReview $review, string $status, int $eventId): void
    {
        if (! $this->notificationsEnabled((int) $review->tenant_id, 'review_updates')) {
            return;
        }

        $hidden = $status === 'hidden';
        $this->createOnce(
            (int) $review->tenant_id,
            'review',
            $hidden ? 'Votre avis a été masqué' : 'Votre avis a été rétabli',
            $hidden
                ? 'Après examen, votre avis a été masqué pour non-conformité aux règles de publication.'
                : 'Après réexamen, votre avis est de nouveau publié.',
            ['review_id' => $review->id, 'listing_id' => $review->listing_id],
            'review:'.$review->id.':moderation:'.$eventId,
            'listing',
            (string) $review->listing_id,
        );
    }

    private function createOnce(
        int $userId,
        string $type,
        string $title,
        string $body,
        array $data,
        string $deduplicationKey,
        string $targetType,
        string $targetId,
        string $priority = 'normal',
    ): Notification {
        return DB::transaction(function () use (
            $userId,
            $type,
            $title,
            $body,
            $data,
            $deduplicationKey,
            $targetType,
            $targetId,
            $priority,
        ) {
            $notification = Notification::withTrashed()->firstOrCreate([
                'user_id' => $userId,
                'deduplication_key' => $deduplicationKey,
            ], [
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'type' => $type,
                'priority' => $priority,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'is_read' => false,
                'is_active' => true,
                'received_at' => now(),
            ]);

            if ($notification->trashed()) {
                $notification->restore();
            }

            return $notification;
        });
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
}
