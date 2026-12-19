<?php

namespace App\Services\Notification;

use App\Jobs\Notification\SendNotificationCampaignJob;
use App\Models\Support\NotificationCampaign;

class AdminNotificationCampaignService
{
    public function __construct(private readonly CampaignAudienceService $audiences) {}

    public function audienceQuery(string $audience)
    {
        return $this->audiences->query($audience);
    }

    public function preview(string $audience): array
    {
        return $this->audiences->preview($audience);
    }

    public function snapshot(NotificationCampaign $campaign): int
    {
        return $this->audiences->snapshot($campaign);
    }

    public function dispatch(NotificationCampaign $campaign): void
    {
        SendNotificationCampaignJob::dispatch($campaign->id)->afterCommit();
    }
}
