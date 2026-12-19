<?php

namespace App\Services;

use App\Models\Admin\AdminLog;
use App\Models\Listing;
use App\Models\User;

class AdminListingService
{
    public function moderate(
        Listing $listing,
        array $data,
        User $admin,
    ): Listing {
        $oldData = [
            'moderation_status' => $listing->moderation_status,
            'moderation_reason' => $listing->moderation_reason,
        ];

        $listing->update([
            'moderation_status' => $data['moderation_status'],
            'moderation_reason' => $data['moderation_status'] === 'removed'
                ? trim($data['reason'])
                : null,
            'moderated_at' => now(),
            'moderated_by' => $admin->id,
        ]);

        AdminLog::create([
            'user_id' => $admin->id,
            'action' => 'moderate_listing',
            'module' => 'listings',
            'description' => 'Action de modération sur une annonce immobilière.',
            'target_type' => Listing::class,
            'target_id' => (string) $listing->id,
            'old_data' => $oldData,
            'new_data' => [
                'moderation_status' => $listing->moderation_status,
                'moderation_reason' => $listing->moderation_reason,
            ],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->fullUrl(),
            'method' => request()->method(),
            'is_successful' => true,
        ]);

        if (in_array($listing->moderation_status, ['normal', 'removed'], true)) {
            try {
                app(NotificationService::class)->notifyOwnerListingModerated(
                    $listing,
                    $listing->moderation_status === 'normal' ? 'published' : 'hidden',
                );
            } catch (\\Throwable $notificationException) {
                report($notificationException);
            }
        }

        return $listing->load(['owner.profile', 'image']);
    }
}
