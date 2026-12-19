<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Setting;
use App\Models\Admin\SettingHistory;
use App\Services\Admin\AdminAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminSettingController extends Controller
{
    private const EDITABLE_KEYS = [
        'site_name',
        'site_description',
        'site_logo',
        'about_mission',
        'about_features',
        'website_url',
        'contact_email',
        'contact_phone',
        'default_currency',
        'meta_title',
        'meta_description',
        'facebook_url',
        'instagram_url',
        'whatsapp_number',
    ];

    /**
     * Récupérer tous les paramètres.
     *
     * Endpoint : GET /api/v1/admin/settings
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $request->validate([
                'group' => ['nullable', 'string', 'max:100'],
                'is_public' => ['nullable', 'boolean'],
                'is_active' => ['nullable', 'boolean'],
            ]);
            $query = Setting::query();

            // Filtres
            if ($request->has('group') && !empty($request->query('group'))) {
                $query->where('group', $request->query('group'));
            }

            if ($request->has('is_public')) {
                $query->where('is_public', $request->boolean('is_public'));
            }

            if ($request->has('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            $settings = $query
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key));

            return response()->json([
                'success' => true,
                'message' => 'Paramètres récupérés avec succès',
                'data' => $settings->map(function ($setting) {
                    return $this->formatSetting($setting);
                }),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des paramètres',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer tous les paramètres groupés.
     *
     * Endpoint : GET /api/v1/admin/settings/grouped
     */
    public function grouped()
    {
        try {
            $settings = Setting::query()
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key));

            $grouped = [];
            foreach ($settings as $setting) {
                $grouped[$setting->group][] = $this->formatSetting($setting);
            }

            return response()->json([
                'success' => true,
                'message' => 'Paramètres groupés récupérés',
                'data' => $grouped,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des paramètres groupés',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer un paramètre par sa clé.
     *
     * Endpoint : GET /api/v1/admin/settings/{key}
     */
    public function show($key)
    {
        try {
            $setting = Setting::where('key', $key)->first();

            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }
            if ($this->isSecretKey($setting->key)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Paramètre récupéré avec succès',
                'data' => $this->formatSetting($setting),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du paramètre',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les paramètres d'un groupe.
     *
     * Endpoint : GET /api/v1/admin/settings/group/{group}
     */
    public function byGroup($group)
    {
        try {
            $settings = Setting::where('group', $group)
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key));

            return response()->json([
                'success' => true,
                'message' => 'Paramètres du groupe récupérés',
                'data' => $settings->map(function ($setting) {
                    return $this->formatSetting($setting);
                }),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des paramètres du groupe',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les paramètres publics.
     *
     * Endpoint : GET /api/v1/admin/settings/public
     */
    public function publicSettings()
    {
        try {
            $settings = Setting::where('is_public', true)
                ->where('is_active', true)
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key));

            return response()->json([
                'success' => true,
                'message' => 'Paramètres publics récupérés',
                'data' => $settings->map(function ($setting) {
                    return $this->formatSetting($setting);
                }),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des paramètres publics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Créer un nouveau paramètre.
     *
     * Endpoint : POST /api/v1/admin/settings
     */
    public function store(Request $request)
    {
        return response()->json([
            'success' => false,
            'message' => 'Les paramètres sont définis par le système; créez une migration pour en ajouter.',
            'code' => 'SETTING_SCHEMA_MANAGED',
        ], 405);
    }

    /**
     * Mettre à jour un paramètre.
     *
     * Endpoint : PUT /api/v1/admin/settings/{key}
     */
    public function update(Request $request, $key)
    {
        try {
            $setting = Setting::where('key', $key)->first();

            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }

            $this->assertEditable($setting);
            $validated = $request->validate([
                'value' => ['present', 'nullable'],
                'effective_at' => ['nullable', 'date', 'after:now'],
            ]);

            $this->validateTypedValue($setting, $validated['value']);
            if (!empty($validated['effective_at']) && !$this->isFinancialSetting($setting)) {
                throw ValidationException::withMessages([
                    'effective_at' => 'Une date d’effet est réservée aux paramètres financiers.',
                ]);
            }

            $updated = DB::transaction(fn () => $this->applySettingUpdate(
                $request,
                $setting,
                $validated['value'],
                $validated['effective_at'] ?? null
            ));

            return response()->json([
                'success' => true,
                'message' => 'Paramètre mis à jour avec succès',
                'data' => [
                    'setting' => $this->formatSetting($updated),
                    'scheduled' => !empty($validated['effective_at']),
                    'effective_at' => $validated['effective_at'] ?? now()->toIso8601String(),
                ],
            ], 200);

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du paramètre',
            ], 500);
        }
    }

    /**
     * Mettre à jour plusieurs paramètres en masse.
     *
     * Endpoint : PUT /api/v1/admin/settings/bulk-update
     */
    public function bulkUpdate(Request $request)
    {
        try {
            $data = $request->validate([
                'settings' => ['required', 'array', 'min:1', 'max:100'],
                'settings.*.key' => ['required', 'string', 'distinct', 'max:100'],
                'settings.*.value' => ['present', 'nullable'],
                'settings.*.effective_at' => ['nullable', 'date', 'after:now'],
            ]);

            $count = DB::transaction(function () use ($data, $request) {
                foreach ($data['settings'] as $item) {
                    $setting = Setting::query()->where('key', $item['key'])->firstOrFail();
                    $this->assertEditable($setting);
                    $this->validateTypedValue($setting, $item['value']);
                    $effectiveAt = $item['effective_at'] ?? null;
                    if ($effectiveAt && !$this->isFinancialSetting($setting)) {
                        throw ValidationException::withMessages([
                            "settings.{$setting->key}.effective_at" =>
                                'Une date d’effet est réservée aux paramètres financiers.',
                        ]);
                    }
                    $this->applySettingUpdate($request, $setting, $item['value'], $effectiveAt);
                }

                return count($data['settings']);
            });

            return response()->json([
                'success' => true,
                'message' => "$count paramètres mis à jour",
                'data' => ['count' => $count],
            ], 200);

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour en masse',
            ], 500);
        }
    }

    /**
     * Mettre à jour tous les paramètres d'un groupe.
     *
     * Endpoint : PUT /api/v1/admin/settings/group/{group}
     */
    public function updateGroup(Request $request, $group)
    {
        try {
            $data = $request->validate([
                'settings' => ['required', 'array', 'min:1', 'max:100'],
                'settings.*.key' => ['required', 'string', 'distinct', 'max:100'],
                'settings.*.value' => ['present', 'nullable'],
                'settings.*.effective_at' => ['nullable', 'date', 'after:now'],
            ]);

            $count = DB::transaction(function () use ($data, $request, $group) {
                foreach ($data['settings'] as $item) {
                    $setting = Setting::query()
                        ->where('key', $item['key'])
                        ->where('group', $group)
                        ->firstOrFail();
                    $this->assertEditable($setting);
                    $this->validateTypedValue($setting, $item['value']);
                    $effectiveAt = $item['effective_at'] ?? null;
                    if ($effectiveAt && !$this->isFinancialSetting($setting)) {
                        throw ValidationException::withMessages([
                            'settings' => 'Une date d’effet est réservée aux paramètres financiers.',
                        ]);
                    }
                    $this->applySettingUpdate($request, $setting, $item['value'], $effectiveAt);
                }

                return count($data['settings']);
            });

            return response()->json([
                'success' => true,
                'message' => "$count paramètres du groupe mis à jour",
                'data' => ['count' => $count],
            ], 200);

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du groupe',
            ], 500);
        }
    }

    public function history(string $key)
    {
        $setting = Setting::query()->where('key', $key)->firstOrFail();
        $this->assertEditable($setting);

        return response()->json([
            'success' => true,
            'data' => SettingHistory::query()
                ->with('changedBy:id,name,email')
                ->where('setting_key', $key)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(fn (SettingHistory $history) => [
                    'old_value' => $this->auditValue($setting, $history->old_value),
                    'new_value' => $this->auditValue($setting, $history->new_value),
                    'effective_at' => $history->effective_at?->toIso8601String(),
                    'status' => $history->status,
                    'changed_by' => $history->changedBy?->only(['id', 'name']),
                    'created_at' => $history->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Supprimer un paramètre.
     *
     * Endpoint : DELETE /api/v1/admin/settings/{key}
     */
    public function destroy($key)
    {
        return response()->json([
            'success' => false,
            'message' => 'Les paramètres utilisés par l’application ne peuvent pas être supprimés.',
            'code' => 'SETTING_DELETE_FORBIDDEN',
        ], 409);
    }

    /**
     * Activer un paramètre.
     *
     * Endpoint : POST /api/v1/admin/settings/{key}/activate
     */
    public function activate(Request $request, $key)
    {
        try {
            $setting = Setting::where('key', $key)->first();

            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }

            $this->assertEditable($setting);
            $setting = DB::transaction(function () use ($setting, $request): Setting {
                $locked = Setting::query()->lockForUpdate()->findOrFail($setting->id);
                $oldValue = (bool) $locked->is_active;
                $locked->is_active = true;
                $locked->save();
                $this->logActivation($request, $locked, $oldValue);

                return $locked;
            });

            return response()->json([
                'success' => true,
                'message' => 'Paramètre activé',
                'data' => $this->formatSetting($setting),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'activation',
            ], 500);
        }
    }

    /**
     * Désactiver un paramètre.
     *
     * Endpoint : POST /api/v1/admin/settings/{key}/deactivate
     */
    public function deactivate(Request $request, $key)
    {
        try {
            $setting = Setting::where('key', $key)->first();

            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }

            $this->assertEditable($setting);
            $setting = DB::transaction(function () use ($setting, $request): Setting {
                $locked = Setting::query()->lockForUpdate()->findOrFail($setting->id);
                $oldValue = (bool) $locked->is_active;
                $locked->is_active = false;
                $locked->save();
                $this->logActivation($request, $locked, $oldValue);

                return $locked;
            });

            return response()->json([
                'success' => true,
                'message' => 'Paramètre désactivé',
                'data' => $this->formatSetting($setting),
            ], 200);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la désactivation',
            ], 500);
        }
    }

    /**
     * Vérifier si une clé existe.
     *
     * Endpoint : GET /api/v1/admin/settings/check-key/{key}
     */
    public function checkKey($key)
    {
        try {
            $exists = Setting::where('key', $key)->exists();

            return response()->json([
                'success' => true,
                'message' => 'Vérification de la clé',
                'data' => ['exists' => $exists, 'available' => !$exists],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la vérification de la clé',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer les statistiques des paramètres.
     *
     * Endpoint : GET /api/v1/admin/settings/stats/count
     */
    public function statsCount()
    {
        try {
            $total = Setting::count();
            $public = Setting::where('is_public', true)->count();
            $private = Setting::where('is_public', false)->count();
            $active = Setting::where('is_active', true)->count();

            return response()->json([
                'success' => true,
                'message' => 'Statistiques récupérées',
                'data' => [
                    'total' => (int) $total,
                    'public' => (int) $public,
                    'private' => (int) $private,
                    'active' => (int) $active,
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupérer le nombre de paramètres par groupe.
     *
     * Endpoint : GET /api/v1/admin/settings/stats/by-group
     */
    public function statsByGroup()
    {
        try {
            $groups = Setting::select('group', DB::raw('COUNT(*) as count'))
                ->groupBy('group')
                ->pluck('count', 'group')
                ->toArray();

            return response()->json([
                'success' => true,
                'message' => 'Paramètres par groupe récupérés',
                'data' => $groups,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des paramètres par groupe',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Rafraîchir le cache des paramètres.
     *
     * Endpoint : POST /api/v1/admin/settings/cache/refresh
     */
    public function refreshCache()
    {
        try {
            Cache::forget('settings_all');

            $settings = Setting::where('is_active', true)->get();
            Cache::put('settings_all', $settings, now()->addHours(1));

            return response()->json([
                'success' => true,
                'message' => 'Cache rafraîchi avec succès',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du rafraîchissement du cache',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Effacer le cache des paramètres.
     *
     * Endpoint : POST /api/v1/admin/settings/cache/clear
     */
    public function clearCache()
    {
        try {
            Cache::forget('settings_all');

            return response()->json([
                'success' => true,
                'message' => 'Cache effacé avec succès',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'effacement du cache',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function assertEditable(Setting $setting): void
    {
        abort_unless(
            in_array($setting->key, self::EDITABLE_KEYS, true) && !$this->isSecretKey($setting->key),
            403,
            'Ce paramètre est géré par le système et ne peut pas être modifié ici.'
        );
    }

    private function isSecretKey(string $key): bool
    {
        return preg_match('/password|secret|token|credential|private[_-]?key|api[_-]?key|access[_-]?key|encryption[_-]?key|signing[_-]?key/i', $key) === 1;
    }

    private function isValidJson(string $value): bool
    {
        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    private function isFinancialSetting(Setting $setting): bool
    {
        return preg_match('/commission|tax|fee|threshold/i', $setting->key) === 1;
    }

    private function validateTypedValue(Setting $setting, mixed $value): void
    {
        if ($value === null) {
            if (in_array($setting->type, ['string', 'file'], true)) {
                return;
            }
            throw ValidationException::withMessages([
                'value' => 'Cette valeur ne peut pas être vide.',
            ]);
        }

        $valid = match ($setting->type) {
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'float' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
            'json', 'array' => is_array($value) || is_object($value)
                || (is_string($value) && $this->isValidJson($value)),
            'string', 'file' => is_string($value) && mb_strlen($value) <= 10000,
            default => false,
        };
        if (!$valid) {
            throw ValidationException::withMessages([
                'value' => "La valeur ne correspond pas au type {$setting->type}.",
            ]);
        }

        if (is_numeric($value)) {
            $number = (float) $value;
            if ($number < 0 || (str_contains($setting->key, 'rate') && $number > 100)) {
                throw ValidationException::withMessages([
                    'value' => 'La valeur numérique est hors limites.',
                ]);
            }
        }
    }

    private function applySettingUpdate(
        Request $request,
        Setting $setting,
        mixed $value,
        ?string $effectiveAt
    ): Setting {
        $setting = Setting::query()
            ->whereKey($setting->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $serializedValue = is_array($value) || is_object($value)
            ? json_encode($value, JSON_THROW_ON_ERROR)
            : (string) $value;
        $oldValue = $setting->value;
        $scheduledAt = $effectiveAt ? \Illuminate\Support\Carbon::parse($effectiveAt) : null;
        $isScheduled = $scheduledAt?->isFuture() ?? false;

        if ($this->isFinancialSetting($setting) && !$isScheduled) {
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
            'created_at' => now(),
        ]);

        if (!$isScheduled) {
            $setting->update(['value' => $serializedValue]);
        }

        $this->recordSettingAudit(
            $request,
            $setting,
            $isScheduled ? 'schedule_setting_update' : 'update_setting',
            ['value' => $this->auditValue($setting, $oldValue)],
            [
                'value' => $this->auditValue($setting, $serializedValue),
                'effective_at' => $scheduledAt?->toIso8601String(),
            ],
            $isScheduled
                ? 'Modification planifiée du paramètre ' . $setting->key
                : 'Modification du paramètre ' . $setting->key,
        );

        Cache::forget('settings_all');
        Cache::forget('setting_' . $setting->key);

        return $setting->fresh();
    }

    private function logActivation(Request $request, Setting $setting, bool $oldValue): void
    {
        $this->recordSettingAudit(
            $request,
            $setting,
            $setting->is_active ? 'activate_setting' : 'deactivate_setting',
            ['is_active' => $oldValue],
            ['is_active' => (bool) $setting->is_active],
            'Modification du statut du paramètre ' . $setting->key,
        );
        Cache::forget('settings_all');
        Cache::forget('setting_' . $setting->key);
    }

    private function recordSettingAudit(
        Request $request,
        Setting $setting,
        string $action,
        array $before,
        array $after,
        string $description
    ): void {
        app(AdminAuditService::class)->record(
            request: $request,
            actor: $request->user(),
            action: $action,
            module: 'settings',
            target: $setting,
            before: $before,
            after: $after,
            description: $description,
        );
    }

    private function auditValue(Setting $setting, mixed $value): mixed
    {
        return $this->isSecretKey($setting->key) ? '[masqué]' : $value;
    }

    /**
     * Formater un paramètre pour la réponse API.
     */
    private function formatSetting(Setting $setting): array
    {
        return [
            'id' => $setting->id,
            'key' => $setting->key,
            'value' => $this->auditValue($setting, $setting->value),
            'group' => $setting->group,
            'type' => $setting->type,
            'description' => $setting->description,
            'is_public' => (bool) $setting->is_public,
            'is_active' => (bool) $setting->is_active,
            'created_at' => $setting->created_at ? $setting->created_at->toIso8601String() : null,
            'updated_at' => $setting->updated_at ? $setting->updated_at->toIso8601String() : null,
        ];
    }
}