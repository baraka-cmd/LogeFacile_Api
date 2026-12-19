<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminLog;
use App\Models\Admin\Setting;
use App\Models\Admin\SettingHistory;
use App\Support\PlatformSettingRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettingManagementService
{
    public function update(
        Request $request,
        Setting $setting,
        mixed $value,
        ?string $effectiveAt = null,
        ?string $reason = null,
        ?string $expectedUpdatedAt = null,
        ?int $expectedVersion = null,
    ): Setting {
        $setting = Setting::query()->whereKey($setting->getKey())->lockForUpdate()->firstOrFail();
        if ($expectedVersion !== null && (int) $setting->version !== $expectedVersion) {
            abort(409, 'Ce paramètre a été modifié par un autre administrateur. Rechargez sa valeur avant de réessayer.');
        }
        if ($expectedVersion === null && $expectedUpdatedAt !== null && $setting->updated_at !== null
            && ! Carbon::parse($expectedUpdatedAt)->equalTo($setting->updated_at)) {
            abort(409, 'Ce paramètre a été modifié par un autre administrateur. Rechargez sa valeur avant de réessayer.');
        }

        try {
            PlatformSettingRegistry::validate($setting, $value);
        } catch (ValidationException $exception) {
            AdminLog::log(
                $request->user(),
                'reject_setting_update',
                'settings',
                'Modification refusée par la validation du paramètre '.$setting->key,
                null,
                ['key' => $setting->key, 'error_fields' => array_keys($exception->errors())],
            );
            throw $exception;
        }

        $serializedValue = is_array($value) || is_object($value)
            ? json_encode($value, JSON_THROW_ON_ERROR)
            : (string) $value;
        $oldValue = $setting->value;
        if ($effectiveAt !== null) {
            throw ValidationException::withMessages([
                'effective_at' => 'La programmation des paramètres n’est pas activée dans LogeFacile.',
            ]);
        }
        $scheduledAt = null;
        $isScheduled = false;

        if ($setting->key === 'default_currency' && ! $isScheduled) {
            SettingHistory::query()
                ->where('setting_key', $setting->key)
                ->where('status', 'scheduled')
                ->where('effective_at', '>', now())
                ->update(['status' => 'cancelled']);
        }

        SettingHistory::create([
            'setting_key' => $setting->key,
            'old_value' => $oldValue,
            'new_value' => $serializedValue,
            'effective_at' => $scheduledAt ?? now(),
            'status' => $isScheduled ? 'scheduled' : 'applied',
            'changed_by' => $request->user()->id,
            'reason' => $reason,
            'change_type' => 'value',
            'created_at' => now(),
        ]);

        if (! $isScheduled) {
            $setting->update([
                'value' => $serializedValue,
                'version' => (int) $setting->version + 1,
            ]);
        }

        AdminLog::log(
            $request->user(),
            $isScheduled ? 'schedule_setting_update' : 'update_setting',
            'settings',
            $isScheduled
                ? 'Modification planifiée du paramètre '.$setting->key
                : 'Modification du paramètre '.$setting->key,
            ['value' => $oldValue],
            [
                'value' => $serializedValue,
                'effective_at' => $scheduledAt?->toIso8601String(),
                'reason' => $reason,
            ],
        );

        Cache::forget('settings_all');
        Cache::forget('setting_'.$setting->key);

        return $setting->fresh();
    }

    public function setActive(Request $request, Setting $setting, bool $active): Setting
    {
        $updated = DB::transaction(function () use ($request, $setting, $active): Setting {
            $setting = Setting::query()->whereKey($setting->getKey())->lockForUpdate()->firstOrFail();
            $oldValue = (bool) $setting->is_active;
            if ($oldValue === $active) {
                return $setting;
            }

            $setting->is_active = $active;
            $setting->version = (int) $setting->version + 1;
            $setting->save();

            SettingHistory::create([
                'setting_key' => $setting->key,
                'old_value' => $oldValue ? 'true' : 'false',
                'new_value' => $active ? 'true' : 'false',
                'effective_at' => now(),
                'status' => 'applied',
                'changed_by' => $request->user()->id,
                'reason' => null,
                'change_type' => 'activation',
                'created_at' => now(),
            ]);

            AdminLog::log(
                $request->user(),
                $active ? 'activate_setting' : 'deactivate_setting',
                'settings',
                'Modification du statut du paramètre '.$setting->key,
                ['is_active' => $oldValue],
                ['is_active' => $active],
            );

            return $setting->fresh();
        });

        Cache::forget('settings_all');
        Cache::forget('setting_'.$setting->key);

        return $updated;
    }
}
