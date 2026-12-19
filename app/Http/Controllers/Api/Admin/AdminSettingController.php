<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Setting;
use App\Models\Admin\SettingHistory;
use App\Models\Admin\AdminLog;
use App\Services\Admin\SettingManagementService;
use App\Support\PlatformSettingRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminSettingController extends Controller
{
    private const MAX_HISTORY_ITEMS = 100;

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
            $query = Setting::query()->whereIn('key', array_keys(PlatformSettingRegistry::definitions()));

            // Filtres
            if ($request->has('group') && !empty($request->query('group'))) {
                $groupKeys = array_keys(array_filter(
                    PlatformSettingRegistry::definitions(),
                    fn (array $definition) => ($definition['domain'] ?? null) === $request->query('group'),
                ));
                $query->whereIn('key', $groupKeys);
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
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key) || ! $this->canViewSetting($setting));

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
                'code' => 'SETTINGS_OPERATION_FAILED',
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
                ->whereIn('key', array_keys(PlatformSettingRegistry::definitions()))
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key) || ! $this->canViewSetting($setting));

            $grouped = [];
            foreach ($settings as $setting) {
                $formatted = $this->formatSetting($setting);
                $grouped[$formatted['group']][] = $formatted;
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
            if ($this->isSecretKey($setting->key) || ! PlatformSettingRegistry::isEditable($setting->key)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paramètre introuvable',
                ], 404);
            }
            if (! $this->canViewSetting($setting)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous ne disposez pas de la permission nécessaire.',
                    'code' => 'FORBIDDEN',
                ], 403);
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
            $groupKeys = array_keys(array_filter(
                PlatformSettingRegistry::definitions(),
                fn (array $definition) => ($definition['domain'] ?? null) === $group,
            ));
            $settings = Setting::whereIn('key', $groupKeys)
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key) || ! $this->canViewSetting($setting));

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
     * Téléverser le logo officiel avec un nom généré côté serveur.
     */
    public function uploadLogo(Request $request)
    {
        $validated = $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=128,min_height=128'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_updated_at' => ['nullable', 'date'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ]);

        $setting = Setting::query()->where('key', 'site_logo')->firstOrFail();
        $this->assertEditable($setting, true);

        $file = $request->file('logo');
        $extension = strtolower($file->guessExtension() ?: 'jpg');
        $path = $file->storeAs(
            'platform/branding',
            'logo-'.Str::uuid()->toString().'.'.$extension,
            'public',
        );

        if (! $path) {
            throw new \RuntimeException('Impossible d’enregistrer le logo.');
        }

        $oldPath = $setting->value;
        try {
            $updated = DB::transaction(fn () => $this->applySettingUpdate(
                $request,
                $setting,
                $path,
                null,
                $validated['reason'] ?? 'Remplacement du logo officiel',
                $validated['expected_updated_at'] ?? null,
                $validated['expected_version'] ?? null,
            ));
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        if (is_string($oldPath) && $oldPath !== '' && ! filter_var($oldPath, FILTER_VALIDATE_URL)) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Logo officiel mis à jour.',
            'data' => ['setting' => $this->formatSetting($updated)],
        ]);
    }

    /**
     * Récupérer les paramètres publics.
     *
     * Endpoint : GET /api/v1/admin/settings/public
     */
    public function publicSettings()
    {
        try {
            $publicKeys = array_keys(array_filter(
                PlatformSettingRegistry::definitions(),
                fn (array $definition) => ($definition['public'] ?? false) === true,
            ));
            $settings = Setting::whereIn('key', $publicKeys)
                ->where('is_public', true)
                ->where('is_active', true)
                ->orderBy('group')
                ->orderBy('key')
                ->get()
                ->reject(fn (Setting $setting) => $this->isSecretKey($setting->key) || ! $this->canViewSetting($setting));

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
                'reason' => ['nullable', 'string', 'max:500'],
                'expected_updated_at' => ['nullable', 'date'],
                'expected_version' => ['nullable', 'integer', 'min:1'],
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
                $validated['effective_at'] ?? null,
                $validated['reason'] ?? null,
                $validated['expected_updated_at'] ?? null,
                $validated['expected_version'] ?? null,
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
                'settings.*.reason' => ['nullable', 'string', 'max:500'],
                'settings.*.expected_updated_at' => ['nullable', 'date'],
                'settings.*.expected_version' => ['nullable', 'integer', 'min:1'],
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
                    $this->applySettingUpdate($request, $setting, $item['value'], $effectiveAt, $item['reason'] ?? null, $item['expected_updated_at'] ?? null, $item['expected_version'] ?? null);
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
                'settings.*.reason' => ['nullable', 'string', 'max:500'],
                'settings.*.expected_updated_at' => ['nullable', 'date'],
                'settings.*.expected_version' => ['nullable', 'integer', 'min:1'],
            ]);

            $count = DB::transaction(function () use ($data, $request, $group) {
                foreach ($data['settings'] as $item) {
                    $setting = Setting::query()
                        ->where('key', $item['key'])
                        ->whereIn('key', array_keys(array_filter(
                            PlatformSettingRegistry::definitions(),
                            fn (array $definition) => ($definition['domain'] ?? null) === $group,
                        )))
                        ->firstOrFail();
                    $this->assertEditable($setting);
                    $this->validateTypedValue($setting, $item['value']);
                    $effectiveAt = $item['effective_at'] ?? null;
                    if ($effectiveAt && !$this->isFinancialSetting($setting)) {
                        throw ValidationException::withMessages([
                            'settings' => 'Une date d’effet est réservée aux paramètres financiers.',
                        ]);
                    }
                    $this->applySettingUpdate($request, $setting, $item['value'], $effectiveAt, $item['reason'] ?? null, $item['expected_updated_at'] ?? null, $item['expected_version'] ?? null);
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
        $user = request()->user();
        abort_unless($user && ($user->isAdmin() || $user->hasAnyPermission(['admin.settings.history.view', 'admin.settings.view'])), 403);
        abort_unless($this->canViewSetting($setting), 403);
        abort_unless(PlatformSettingRegistry::isEditable($setting->key), 404);

        return response()->json([
            'success' => true,
            'data' => SettingHistory::query()
                ->with('changedBy:id,name,email')
                ->where('setting_key', $key)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(fn (SettingHistory $history) => [
                    'old_value' => $history->old_value,
                    'new_value' => $history->new_value,
                    'effective_at' => $history->effective_at?->toIso8601String(),
                    'status' => $history->status,
                    'changed_by' => $history->changedBy?->only(['id', 'name']),
                    'created_at' => $history->created_at?->toIso8601String(),
                    'reason' => $history->reason,
                    'change_type' => $history->change_type,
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
            $setting = app(SettingManagementService::class)->setActive($request, $setting, true);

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
            $setting = app(SettingManagementService::class)->setActive($request, $setting, false);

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
            $visible = Setting::query()
                ->whereIn('key', array_keys(PlatformSettingRegistry::definitions()))
                ->get()
                ->filter(fn (Setting $setting) => $this->canViewSetting($setting));
            $total = $visible->count();
            $public = $visible->where('is_public', true)->count();
            $private = $visible->where('is_public', false)->count();
            $active = $visible->where('is_active', true)->count();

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
            $groups = Setting::query()
                ->whereIn('key', array_keys(PlatformSettingRegistry::definitions()))
                ->get()
                ->filter(fn (Setting $setting) => $this->canViewSetting($setting))
                ->groupBy(fn (Setting $setting) => PlatformSettingRegistry::definition($setting->key)['domain'])
                ->map(fn ($items) => $items->count())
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

    private function canViewSetting(Setting $setting): bool
    {
        $definition = PlatformSettingRegistry::definition($setting->key);
        if ($definition === null) {
            return false;
        }

        $user = request()->user();
        $permission = $definition['view_permission'] ?? 'admin.settings.view';

        return $user !== null && (
            $user->isAdmin()
            || $user->hasAnyPermission([$permission, 'admin.settings.view'])
        );
    }

    private function assertEditable(Setting $setting, bool $allowUpload = false): void
    {
        $definition = PlatformSettingRegistry::definition($setting->key);
        abort_unless($definition !== null, 403, 'Ce paramètre n’est pas administrable.');
        abort_unless(! ($definition['upload_only'] ?? false) || $allowUpload, 403, 'Ce paramètre doit être modifié par son mécanisme de téléversement sécurisé.');

        $user = request()->user();
        $permission = $definition['permission'] ?? 'admin.settings.update';
        $authorized = $user && (
            $user->isAdmin()
            || $user->hasAnyPermission([$permission, 'admin.settings.update'])
        );
        if (! $authorized) {
            if ($user) {
                AdminLog::log(
                    $user,
                    'denied_setting_update',
                    'settings',
                    'Tentative de modification non autorisée du paramètre '.$setting->key,
                    null,
                    ['key' => $setting->key, 'required_permission' => $permission],
                );
            }
            abort(403, 'Vous ne disposez pas de la permission nécessaire pour ce domaine.');
        }
    }

    private function isSecretKey(string $key): bool
    {
        return PlatformSettingRegistry::isSecret($key);
    }

    private function isValidJson(string $value): bool
    {
        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    private function isFinancialSetting(Setting $setting): bool
    {
        return false;
    }

    private function validateTypedValue(Setting $setting, mixed $value): void
    {
        PlatformSettingRegistry::validate($setting, $value);
    }

    private function applySettingUpdate(
        Request $request,
        Setting $setting,
        mixed $value,
        ?string $effectiveAt,
        ?string $reason = null,
        ?string $expectedUpdatedAt = null,
        ?int $expectedVersion = null,
    ): Setting {
        return app(SettingManagementService::class)->update(
            $request,
            $setting,
            $value,
            $effectiveAt,
            $reason,
            $expectedUpdatedAt,
            $expectedVersion,
        );
    }

    /**
     * Formater un paramètre pour la réponse API.
     */
    private function formatSetting(Setting $setting): array
    {
        return [
            'id' => $setting->id,
            'key' => $setting->key,
            'label' => PlatformSettingRegistry::definition($setting->key)['label'] ?? $setting->key,
            'value' => $setting->value,
            'group' => PlatformSettingRegistry::definition($setting->key)['domain'] ?? $setting->group,
            'domain' => PlatformSettingRegistry::definition($setting->key)['domain'] ?? null,
            'permission' => PlatformSettingRegistry::definition($setting->key)['permission'] ?? 'admin.settings.update',
            'view_permission' => PlatformSettingRegistry::definition($setting->key)['view_permission'] ?? 'admin.settings.view',
            'editable' => PlatformSettingRegistry::isEditable($setting->key),
            'update_mode' => (PlatformSettingRegistry::definition($setting->key)['upload_only'] ?? false) ? 'upload' : 'value',
            'is_sensitive' => false,
            'impact' => PlatformSettingRegistry::definition($setting->key)['impact'] ?? 'controlled',
            'validation' => array_intersect_key(PlatformSettingRegistry::definition($setting->key) ?? [], array_flip(['min', 'max', 'allowed', 'options', 'format'])),
            'type' => $setting->type,
            'description' => $setting->description,
            'is_public' => (bool) $setting->is_public,
            'is_active' => (bool) $setting->is_active,
            'created_at' => $setting->created_at ? $setting->created_at->toIso8601String() : null,
            'updated_at' => $setting->updated_at ? $setting->updated_at->toIso8601String() : null,
            'version' => (int) $setting->version,
        ];
    }
}