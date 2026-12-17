<?php

namespace App\Services\Profile;

use App\Models\ListingReview;
use App\Models\User;
use Illuminate\Support\Arr;

class ProfileSummaryService
{
    /**
     * Return only the activity counters that belong to the authenticated role.
     *
     * Counters are calculated from their owning modules and never accepted
     * from the mobile client.
     *
     * @return array{role: string, activity: array<string, int>}
     */
    public function for(User $user): array
    {
        if ($user->isOwner() || $user->isSeller()) {
            return [
                'role' => 'owner',
                'activity' => [
                    'listings_total' => $user->listings()->count(),
                    'visits_received' => $user->visitsAsOwner()->count(),
                    'reviews_received' => ListingReview::query()
                        ->whereHas('listing', fn ($query) => $query->where('owner_id', $user->id))
                        ->where('status', 'published')
                        ->count(),
                    'notifications_unread' => $user->notifications()
                        ->where('is_read', false)
                        ->where('is_active', true)
                        ->count(),
                ],
            ];
        }

        if ($user->isTenant()) {
            return [
                'role' => 'tenant',
                'activity' => [
                    'visits_total' => $user->visitsAsTenant()->count(),
                    'visits_pending' => $user->visitsAsTenant()
                        ->whereIn('status', [
                            'pending',
                            'awaiting_tenant_confirmation',
                            'reschedule_pending',
                        ])
                        ->count(),
                    'favorites_total' => $user->listingFavorites()
                        ->whereHas('listing', fn ($query) => $query
                            ->where('status', 'published')
                            ->where('moderation_status', '!=', 'removed'))
                        ->count(),
                    'notifications_unread' => $user->notifications()
                        ->where('is_read', false)
                        ->where('is_active', true)
                        ->count(),
                ],
            ];
        }

        abort(403, 'Ce compte ne possède pas de profil locataire ou propriétaire.');
    }
}
