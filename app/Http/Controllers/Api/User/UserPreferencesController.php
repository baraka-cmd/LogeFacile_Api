<?php

namespace App\\Http\\Controllers\\Api\\User;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\Api\\User\\UpdateUserPreferencesRequest;
use App\\Models\\User\\UserNotificationPreference;
use App\\Models\\User\\UserPreference;
use App\\Support\\NotificationPreferenceRegistry;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class UserPreferencesController extends Controller
{
    /**
     * Lecture sans effet de bord : les valeurs par défaut ne créent aucune ligne.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $preferences = UserPreference::query()
            ->where('user_id', $user->id)
            ->first();

        $allowedKeys = NotificationPreferenceRegistry::keysFor($user);
        $notifications = UserNotificationPreference::query()
            ->where('user_id', $user->id)
            ->whereIn('event_key', $allowedKeys)
            ->pluck('in_app_enabled', 'event_key');

        return response()->json([
            'success' => true,
            'data' => [
                'theme_mode' => $preferences?->theme_mode ?? 'system',
                'locale' => $preferences?->locale ?? 'fr',
                'notifications' => (object) collect($allowedKeys)
                    ->mapWithKeys(
                        fn (string $key) => [$key => (bool) ($notifications[$key] ?? true)],
                    )
                    ->all(),
            ],
        ]);
    }

    public function update(UpdateUserPreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $userId = $user->id;
        $data = $request->validated();
        $allowedKeys = NotificationPreferenceRegistry::keysFor($user);

        DB::transaction(function () use ($data, $userId, $allowedKeys): void {
            $updates = array_intersect_key(
                $data,
                array_flip(['theme_mode', 'locale']),
            );

            if ($updates !== []) {
                $preferences = UserPreference::query()->firstOrCreate(
                    ['user_id' => $userId],
                    ['theme_mode' => 'system', 'locale' => 'fr'],
                );
                $preferences->fill($updates)->save();
            }

            foreach ($data['notifications'] ?? [] as $eventKey => $enabled) {
                // La FormRequest valide déjà ce périmètre. Ce contrôle protège
                // également la couche métier contre une évolution future.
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
}
