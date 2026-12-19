<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingFavorite;
use App\Models\ListingReview;
use App\Models\VisitDispute;
use App\Models\Support\Notification;
use App\Models\User\UserNotificationPreference;
use Illuminate\Support\Facades\DB;

class NotificationService
{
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
            'visit_dispute_'.$event,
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
            $hidden ? 'listing_review_hidden' : 'listing_review_restored',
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
        ) {
            $existing = Notification::query()
                ->where('user_id', $userId)
                ->where('deduplication_key', $deduplicationKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            return Notification::create([
                'user_id' => $userId,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'deduplication_key' => $deduplicationKey,
                'type' => $type,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'is_read' => false,
                'is_active' => true,
                'received_at' => now(),
            ]);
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
