<?php

namespace App\\Services;

use App\\Models\\Listing;
use App\\Models\\User;
use App\\Models\\Visit;

trait ListingModerationVisitActions
{
    /**
     * Apply the visit policy for an administrative listing removal.
     *
     * Pending/proposed visits are cancelled for every removal. Confirmed future
     * appointments are cancelled only for a permanent removal. Completed and
     * historical visits are never deleted or rewritten.
     */
    public function cancelForListingModeration(
        Listing $listing,
        User $admin,
        string $reason,
        bool $includeConfirmed,
    ): int {
        $visits = Visit::query()
            ->where('listing_id', $listing->id)
            ->where(function ($query) use ($includeConfirmed) {
                $query->whereIn('status', [
                    'pending',
                    'awaiting_tenant_confirmation',
                    'reschedule_pending',
                ]);

                if ($includeConfirmed) {
                    $query->orWhere(function ($confirmed) {
                        $confirmed->where('status', 'confirmed')
                            ->whereNotNull('scheduled_at')
                            ->where('scheduled_at', '>', now());
                    });
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($visits as $visit) {
            $oldStatus = $visit->status;
            $visit->forceFill([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
                'proposed_for' => null,
                'proposed_by' => null,
            ])->save();

            $this->record(
                $visit,
                'cancelled',
                $oldStatus,
                'cancelled',
                $admin,
                $reason,
                [
                    'reason_code' => 'listing_moderation_removed',
                    'removal_scope' => $includeConfirmed ? 'permanent' : 'temporary',
                    'listing_id' => $listing->id,
                ],
            );

            $this->notify(
                $visit,
                [$visit->tenant_id, $visit->owner_id],
                'Visite annulée par la plateforme',
                'La visite liée à ce logement a été annulée à la suite d’une décision de modération.',
                'listing_moderation_cancelled',
            );
        }

        return $visits->count();
    }
}
