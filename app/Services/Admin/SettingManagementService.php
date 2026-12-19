<?php

namespace App\Services\Admin;

use App\Models\Admin\AdminLog;
use App\Models\Admin\Setting;
use App\Models\Admin\SettingHistory;
use App\Models\User;
use App\Support\PlatformSettingRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettingManagementService
{
    /**
     * Retourne uniquement les paramètres connus et lisibles par l'utilisateur.
     */
    public function visibleSettings(User $user, ?string $domain = null, array $filters = []): Collection
    {
        $definitions = PlatformSettingRegistry::definitions();
        $keys = array_keys($definitions);
        if ($domain !== null && $domain !== '') {
            $keys = array_keys(array_filter(
                $definitions,
                fn (array $definition) => ($definition['domain'] ?? null) === $domain,
            ));
        }

        $query = Setting::query()->whereIn('key', $keys);
        if (array_key_exists('is_public', $filters) && $filters['is_public'] !== null) {
            $query->where('is_public', (bool) $filters['is_public']);
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        return $query->orderBy('group')->orderBy('key')->get()
            ->filter(fn (Setting $setting) => ! PlatformSettingRegistry::isSecret($setting->key)
                && PlatformSettingRegistry::canView($user, $setting->key))
            ->values();
    }

    public function publicSettings(User $user): Collection
    {
        $publicKeys = array_keys(array_filter(
            PlatformSettingRegistry::definitions(),
            fn (array $definition) => ($definition['public'] ?? false) === true,
        ));

        return Setting::query()
            ->whereIn('key', $publicKeys)
            ->where('is_public', true)
            ->where('is_active', true)
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->filter(fn (Setting $setting) => ! PlatformSettingRegistry::isSecret($setting->key)
                && PlatformSettingRegistry::canView($user, $setting->key))
            ->values();
    }

    public function findVisibleSetting(User $user, string $key): ?Setting
    {
        $setting = Setting::query()->where('key', $key)->first();
        if ($setting === null || ! PlatformSettingRegistry::isEditable($key)
            || PlatformSettingRegistry::isSecret($key)) {
            return null;
        }

        abort_unless(PlatformSettingRegistry::canView($user, $key), 403);

        return $setting;
    }

    public function history(Setting $setting, int $limit = 100): Collection
    {
        return SettingHistory::query()
            ->with('changedBy:id,name,email')
            ->where('setting_key', $setting->key)
            ->orderByDesc('effective_at')
            ->limit(max(1, min($limit, 100)))
            ->get();
    }

    public function statistics(User $user): array
    {
        $visible = $this->visibleSettings($user);

        return [
            'total' => $visible->count(),
            'public' => $visible->where('is_public', true)->count(),
            'private' => $visible->where('is_public', false)->count(),
            'active' => $visible->where('is_active', true)->count(),
            'groups' => $visible
                ->groupBy(fn (Setting $setting) => PlatformSettingRegistry::definition($setting->key)['domain'])
                ->map(fn (Collection $items) => $items->count())
                ->toArray(),
        ];
    }

    public function update(
        Request $request,
        Setting $setting,
        mixed $value,
        ?string $effectiveAt = null,
        ?string $reason = null,
        ?string $expectedUpdatedAt = null,
        ?int $expectedVersion = null,
    ): Setting {
        if ($expectedVersion === null && ($expectedUpdatedAt === null || trim($expectedUpdatedAt) === '')) {
            throw ValidationException::withMessages([
                'expected_version' => 'Rechargez le paramètre et transmettez sa version ou sa date de dernière modification.',
            ]);
        }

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

        if (in_array($setting->key, ['contact_phone', 'whatsapp_number'], true)) {
            $rawPhone = trim((string) $value);
            $digits = preg_replace('/\\D+/', '', $rawPhone) ?? '';
            $value = str_starts_with($rawPhone, '+') ? '+'.$digits : $digits;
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

    public function setActive(
        Request $request,
        Setting $setting,
        bool $active,
        ?string $reason = null,
        ?string $expectedUpdatedAt = null,
        ?int $expectedVersion = null,
    ): Setting {
        if ($expectedVersion === null && ($expectedUpdatedAt === null || trim($expectedUpdatedAt) === '')) {
            throw ValidationException::withMessages([
                'expected_version' => 'Rechargez le paramètre et transmettez sa version ou sa date de dernière modification.',
            ]);
        }

        $updated = DB::transaction(function () use (
            $request,
            $setting,
            $active,
            $reason,
            $expectedUpdatedAt,
            $expectedVersion,
        ): Setting {
            $setting = Setting::query()->whereKey($setting->getKey())->lockForUpdate()->firstOrFail();
            if ($expectedVersion !== null && (int) $setting->version !== $expectedVersion) {
                abort(409, 'Ce paramètre a été modifié par un autre administrateur. Rechargez sa valeur avant de réessayer.');
            }
            if ($expectedVersion === null && $expectedUpdatedAt !== null && $setting->updated_at !== null
                && ! Carbon::parse($expectedUpdatedAt)->equalTo($setting->updated_at)) {
                abort(409, 'Ce paramètre a été modifié par un autre administrateur. Rechargez sa valeur avant de réessayer.');
            }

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
                'reason' => $reason,
                'change_type' => 'activation',
                'created_at' => now(),
            ]);

            AdminLog::log(
                $request->user(),
                $active ? 'activate_setting' : 'deactivate_setting',
                'settings',
                'Modification du statut du paramètre '.$setting->key,
                ['is_active' => $oldValue],
                ['is_active' => $active, 'reason' => $reason],
            );

            return $setting->fresh();
        });

        Cache::forget('settings_all');
        Cache::forget('setting_'.$setting->key);

        return $updated;
    }
}
