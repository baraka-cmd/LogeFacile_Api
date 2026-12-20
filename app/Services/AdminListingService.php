<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\User;
use App\Services\Admin\AdminAuditService;
use Illuminate\Support\Facades\DB;

class AdminListingService
{
    public function moderate(
        Listing $listing,
        array $data,
        User $admin,
    ): Listing {
        return DB::transaction(function () use ($listing, $data, $admin): Listing {
            $lockedListing = Listing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldData = [
                'moderation_status' => $lockedListing->moderation_status,
                'moderation_reason' => $lockedListing->moderation_reason,
            ];

            $lockedListing->update([
                'moderation_status' => $data['moderation_status'],
                'moderation_reason' => $data['moderation_status'] === 'removed'
                    ? trim($data['reason'])
                    : null,
                'moderated_at' => now(),
                'moderated_by' => $admin->id,
            ]);

            app(AdminAuditService::class)->record(
                request: request(),
                actor: $admin,
                action: 'moderate_listing',
                module: 'listings',
                target: $lockedListing,
                before: $oldData,
                after: [
                    'moderation_status' => $lockedListing->moderation_status,
                    'moderation_reason' => $lockedListing->moderation_reason,
                ],
                reason: $data['reason'] ?? null,
                description: 'Action de modération sur une annonce immobilière.',
            );

            return $lockedListing->load(['owner.profile', 'image']);
        });
    }
}
