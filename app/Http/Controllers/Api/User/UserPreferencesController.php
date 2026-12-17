<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\User\UpdateUserPreferencesRequest;
use App\Models\User\UserNotificationPreference;
use App\Models\User\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserPreferencesController extends Controller
{
    private const NOTIFICATION_KEYS = [
        'all_notifications',
        'visit_updates',
        'listing_updates',
        'review_updates',
        'favorite_availability',
        'platform_announcements',
    ];

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $preferences = UserPreference::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['theme_mode' => 'system', 'locale' => 'fr'],
        );
        $notifications = UserNotificationPreference::query()
            ->where('user_id', $user->id)
            ->whereIn('event_key', self::NOTIFICATION_KEYS)
            ->pluck('in_app_enabled', 'event_key');

        return response()->json([
            'success' => true,
            'data' => [
                'theme_mode' => $preferences->theme_mode,
                'locale' => $preferences->locale,
                'notifications' => collect(self::NOTIFICATION_KEYS)
                    ->mapWithKeys(fn (string $key) => [$key => (bool) ($notifications[$key] ?? true)]),
            ],
        ]);
    }

    public function update(UpdateUserPreferencesRequest $request): JsonResponse
    {
        $userId = $request->user()->id;
        $data = $request->validated();

        DB::transaction(function () use ($data, $userId): void {
            $preferences = UserPreference::query()->firstOrCreate(
                ['user_id' => $userId],
                ['theme_mode' => 'system', 'locale' => 'fr'],
            );
            $updates = array_intersect_key($data, array_flip(['theme_mode', 'locale']));
            if ($updates !== []) {
                $preferences->update($updates);
            }

            foreach ($data['notifications'] ?? [] as $eventKey => $enabled) {
                UserNotificationPreference::query()->updateOrCreate(
                    ['user_id' => $userId, 'event_key' => $eventKey],
                    ['in_app_enabled' => $enabled],
                );
            }
        });

        return $this->show($request);
    }
}
