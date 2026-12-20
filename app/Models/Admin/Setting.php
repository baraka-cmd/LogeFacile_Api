<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    /**
     * Table associée au modèle
     * 
     * @var string
     */
    protected $table = 'settings';

    /**
     * Attributs assignables en masse
     * 
     * @var array<int, string>
     */
    protected $fillable = [
        'key',
        'value',
        'group',
        'type',
        'description',
        'is_public',
        'is_active',
        'version',
    ];

    /**
     * Attributs à caster
     * 
     * @var array<string, string>
     */
    protected $casts = [
        'is_public' => 'boolean',
        'is_active' => 'boolean',
        'version' => 'integer',
    ];

    /**
     * Accesseur : Valeur typée selon le type
     * 
     * @return mixed
     */
    public function getTypedValueAttribute(): mixed
    {
        return match($this->type) {
            'integer' => (int) $this->value,
            'float' => (float) $this->value,
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($this->value, true),
            'array' => explode(',', $this->value),
            default => $this->value,
        };
    }

    /**
     * Accesseur : Groupe en français
     * 
     * @return string
     */
    public function getGroupLabelAttribute(): string
    {
        return match($this->group) {
            'general' => 'Général',
            'shipping' => 'Livraison',
            'payment' => 'Paiement',
            'notification' => 'Notifications',
            'seo' => 'SEO',
            'social' => 'Réseaux sociaux',
            default => $this->group ?? 'Autre',
        };
    }

    /**
     * Méthode : Récupérer une valeur par clé
     * 
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $hasUpcomingChange = SettingHistory::query()
            ->where('setting_key', $key)
            ->where('status', 'scheduled')
            ->where('change_type', 'value')
            ->where('effective_at', '>', now())
            ->exists();

        if ($hasUpcomingChange) {
            return self::resolveEffectiveValue($key, $default);
        }

        return Cache::remember(
            'setting_' . $key,
            3600,
            fn () => self::resolveEffectiveValue($key, $default)
        );
    }

    private static function resolveEffectiveValue(string $key, mixed $default): mixed
    {
        $setting = self::query()->where('key', $key)->where('is_active', true)->first();
        if (!$setting) {
            return $default;
        }

        $effectiveValue = SettingHistory::query()
            ->where('setting_key', $key)
            ->where('change_type', 'value')
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) {
                $query->whereNull('effective_at')
                    ->orWhere('effective_at', '<=', now());
            })
            ->orderByDesc('effective_at')
            ->orderByDesc('id')
            ->value('new_value');

        if ($effectiveValue === null) {
            return $setting->typed_value;
        }

        return (new self([
            'value' => $effectiveValue,
            'type' => $setting->type,
        ]))->typed_value;
    }

    /**
     * Méthode : Définir une valeur
     * 
     * @param string $key
     * @param mixed $value
     * @param string $type
     * @param string|null $group
     * @return Setting
     */
    public static function set(string $key, mixed $value, string $type = 'string', ?string $group = null): Setting
    {
        $setting = self::query()->firstOrNew(['key' => $key]);
        $setting->value = is_array($value) ? json_encode($value) : (string) $value;
        $setting->type = $type;
        if ($group !== null) {
            $setting->group = $group;
        }
        $setting->version = $setting->exists ? ((int) $setting->version + 1) : 1;
        $setting->save();

        Cache::forget('setting_'.$key);
        Cache::forget('settings_all');

        return $setting;
    }

    /**
     * Méthode : Récupérer tous les paramètres groupés
     * 
     * @return array
     */
    public static function getAllGrouped(): array
    {
        return self::where('is_active', true)
                   ->get()
                   ->groupBy('group')
                   ->map(function ($group) {
                       return $group->mapWithKeys(function ($setting) {
                           return [$setting->key => $setting->typed_value];
                       });
                   })
                   ->toArray();
    }

    /**
     * Scope : Paramètres actifs
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope : Paramètres publics
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope : Paramètres par groupe
     * 
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $group
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeByGroup($query, string $group)
    {
        return $query->where('group', $group);
    }
}