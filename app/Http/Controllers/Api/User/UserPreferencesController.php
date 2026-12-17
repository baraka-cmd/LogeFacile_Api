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
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $preferences = UserPreference::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['theme_mode' => 'system', 'locale' => 'fr'],
        );
        $allowedKeys = $this->allowedNotificationKeys($user);
        $notifications = UserNotificationPreference::query()
            ->where('user_id', $user->id)
            ->whereIn('event_key', $allowedKeys)
            ->pluck('in_app_enabled', 'event_key');

        return response()->json([
            'success' => true,
            'data' => [
                'theme_mode' => $preferences->theme_mode,
                'locale' => $preferences->locale,
                'notifications' => collect($allowedKeys)
                    ->mapWithKeys(fn (string $key) => [$key => (bool) ($notifications[$key] ?? true)]),
            ],
        ]);
    }

    public function update(UpdateUserPreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $userId = $user->id;
        $data = $request->validated();
        $allowedKeys = $this->allowedNotificationKeys($user);

        DB::transaction(function () use ($data, $userId, $allowedKeys): void {
            $preferences = UserPreference::query()->firstOrCreate(
                ['user_id' => $userId],
                ['theme_mode' => 'system', 'locale' => 'fr'],
            );
            $updates = array_intersect_key($data, array_flip(['theme_mode', 'locale']));
            if ($updates !== []) {
                $preferences->update($updates);
            }

            foreach ($data['notifications'] ?? [] as $eventKey => $enabled) {
                if (! in_array($eventKey, $allowedKeys, true)) {
                    continue;
                }

                UserNotificationPreference::query()->updateOrCreate(
                    ['user_id' => $userId, 'event_key' => $eventKey],
                    ['in_app_enabled' => $enabled],
                );
            }
        });

        return $this->show($request);
    }

    /**
     * Les préférences métier sont limitées aux événements du rôle effectif.
     * Les alertes de sécurité et messages essentiels ne sont pas configurables ici.
     *
     * @return list<string>
     */
    private function allowedNotificationKeys($user): array
    {
        $keys = ['support_replies', 'platform_announcements'];

        if ($user->isTenant()) {
            $keys = [...$keys, 'visit_updates', 'favorite_availability'];
        }

        if ($user->isOwner() || $user->isSeller()) {
            $keys = [...$keys, 'visit_requests', 'visit_updates', 'listing_updates', 'review_received'];
        }

        return array_values(array_unique($keys));
    }
}
