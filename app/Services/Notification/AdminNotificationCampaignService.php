<?php

namespace App\Services\Notification;

use App\Jobs\Notification\SendNotificationCampaignJob;
use App\Models\Support\NotificationCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AdminNotificationCampaignService
{
    public function audienceQuery(string $audience): Builder
    {
        $roleNames = match ($audience) {
            'all' => ['tenant', 'owner', 'client', 'seller', 'delivery_driver'],
            'client' => ['tenant', 'client'],
            'tenant' => ['tenant', 'client'],
            'seller' => ['owner', 'seller'],
            'owner' => ['owner', 'seller'],
            default => [$audience],
        };

        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles
                ->whereIn('roles.name', $roleNames)
                ->where('roles.is_active', true));
    }

    public function dispatch(NotificationCampaign $campaign): void
    {
        $pending = SendNotificationCampaignJob::dispatch($campaign->id)->afterCommit();

        if ($campaign->scheduled_at?->isFuture()) {
            $pending->delay($campaign->scheduled_at);
        }
    }
}