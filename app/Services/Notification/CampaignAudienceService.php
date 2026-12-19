<?php

namespace App\Services\Notification;

use App\Models\Support\NotificationCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignAudienceService
{
    public function query(string $audience): Builder
    {
        $roles = match ($audience) {
            'all' => ['tenant', 'owner', 'client', 'seller'],
            'tenant', 'client' => ['tenant', 'client'],
            'owner', 'seller' => ['owner', 'seller'],
            default => throw ValidationException::withMessages([
                'audience' => 'Le public sélectionné n’est pas autorisé.',
            ]),
        };

        return User::query()
            ->whereNull('users.deleted_at')
            ->where('users.is_active', true)
            ->where(function ($query) {
                $query->whereNull('users.account_status')
                    ->orWhere('users.account_status', 'active');
            })
            ->whereHas('roles', fn ($query) => $query
                ->whereIn('roles.name', $roles)
                ->where('roles.is_active', true));
    }

    public function preview(string $audience): array
    {
        $query = $this->query($audience);
        $matching = (clone $query)->count();
        $excludedByPreference = DB::table('user_notification_preferences')
            ->whereIn('event_key', ['all_notifications', 'platform_announcements'])
            ->where('in_app_enabled', false)
            ->select('user_id')
            ->distinct();

        $eligible = (clone $query)->whereNotIn('users.id', $excludedByPreference)->count();

        $tenantCount = (clone $query)->whereHas('roles', fn ($roles) => $roles
            ->whereIn('roles.name', ['tenant', 'client'])->where('roles.is_active', true))->count();
        $ownerCount = (clone $query)->whereHas('roles', fn ($roles) => $roles
            ->whereIn('roles.name', ['owner', 'seller'])->where('roles.is_active', true))->count();

        return [
            'audience_count' => $matching,
            'eligible_count' => $eligible,
            'excluded_count' => max(0, $matching - $eligible),
            'by_account_type' => ['tenant' => $tenantCount, 'owner' => $ownerCount],
            'channel_estimates' => ['in_app' => $eligible],
            'requires_approval' => $audience === 'all',
            'calculated_at' => now()->toIso8601String(),
        ];
    }

    public function snapshot(NotificationCampaign $campaign): int
    {
        if ($campaign->deliveries()->exists()) {
            return $campaign->deliveries()->count();
        }

        $count = 0;
        $this->query($campaign->audience)
            ->select('users.id as id')
            ->orderBy('users.id')
            ->chunkById(500, function ($users) use ($campaign, &$count) {
                $rows = [];
                foreach ($users as $user) {
                    $rows[] = [
                        'campaign_id' => $campaign->id,
                        'user_id' => $user->id,
                        'status' => 'pending',
                        'attempts' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                if ($rows !== []) {
                    DB::table('notification_campaign_deliveries')->insertOrIgnore($rows);
                    $count += count($rows);
                }
            }, 'users.id', 'id');

        $actual = $campaign->deliveries()->count();
        $campaign->forceFill([
            'total_recipients' => $actual,
            'audience_snapshot_at' => now(),
        ])->save();

        return $actual;
    }
}
