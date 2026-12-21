<?php

namespace App\Support;

use App\Models\Admin\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Registre déclaratif des paramètres administrables de LogeFacile.
 *
 * Les paramètres techniques, secrets et protections fondamentales ne sont
 * volontairement pas enregistrés ici : ils restent gérés côté serveur.
 */
final class PlatformSettingRegistry
{
    private const DOMAINS = [
        'general' => [
            'label' => 'Général',
            'description' => 'Identité et présentation officielle de LogeFacile.',
            'permission' => 'admin.settings.general.update',
            'view_permission' => 'admin.settings.general.view',
        ],
        'real_estate' => [
            'label' => 'Immobilier',
            'description' => 'Règles métier des annonces, médias et demandes de visite.',
            'permission' => 'admin.settings.real_estate.update',
            'view_permission' => 'admin.settings.real_estate.view',
        ],
        'communication' => [
            'label' => 'Communication',
            'description' => 'Coordonnées publiques et liens officiels de contact.',
            'permission' => 'admin.settings.communication.update',
            'view_permission' => 'admin.settings.communication.view',
        ],
        'security' => [
            'label' => 'Sécurité',
            'description' => 'Les protections techniques et secrets restent gérés côté serveur.',
            'permission' => 'admin.settings.security.update',
            'view_permission' => 'admin.settings.security.view',
        ],
    ];

    private const DEFINITIONS = [
        'site_name' => ['domain' => 'general', 'label' => 'Nom de la plateforme', 'type' => 'string', 'default' => 'LogeFacile', 'public' => true, 'min' => 2, 'max' => 120, 'impact' => 'immediate'],
        'site_description' => ['domain' => 'general', 'label' => 'Description de la plateforme', 'type' => 'string', 'default' => 'Plateforme de mise en relation immobilière entre propriétaires et locataires', 'public' => true, 'min' => 10, 'max' => 500, 'impact' => 'immediate'],
        'site_logo' => ['domain' => 'general', 'label' => 'Logo', 'type' => 'file', 'default' => null, 'public' => true, 'max' => 2048, 'upload_only' => true, 'impact' => 'immediate'],
        'about_mission' => ['domain' => 'general', 'label' => 'Mission', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 3000, 'impact' => 'immediate'],
        'about_features' => ['domain' => 'general', 'label' => 'Fonctionnalités présentées', 'type' => 'json', 'default' => [], 'public' => true, 'impact' => 'immediate'],
        'website_url' => ['domain' => 'general', 'label' => 'Site web', 'type' => 'string', 'default' => null, 'public' => true, 'format' => 'https_url', 'max' => 2048, 'impact' => 'immediate'],
        'meta_title' => ['domain' => 'general', 'label' => 'Titre SEO', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 160, 'impact' => 'immediate'],
        'meta_description' => ['domain' => 'general', 'label' => 'Description SEO', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 320, 'impact' => 'immediate'],

        'default_currency' => ['domain' => 'real_estate', 'label' => 'Devise par défaut', 'type' => 'string', 'default' => 'USD', 'public' => true, 'allowed' => ['USD', 'CDF'], 'impact' => 'new_operations'],
        'real_estate.allowed_currencies' => ['domain' => 'real_estate', 'label' => 'Devises autorisées', 'type' => 'json', 'default' => ['USD', 'CDF'], 'public' => true, 'options' => ['USD', 'CDF'], 'impact' => 'new_operations'],
        'real_estate.max_listing_images' => ['domain' => 'real_estate', 'label' => 'Nombre maximal de photos par logement', 'type' => 'integer', 'default' => 8, 'public' => true, 'min' => 1, 'max' => 20, 'impact' => 'new_operations'],
        'real_estate.max_image_size_kb' => ['domain' => 'real_estate', 'label' => 'Taille maximale d’une photo (Ko)', 'type' => 'integer', 'default' => 5120, 'public' => true, 'min' => 256, 'max' => 10240, 'impact' => 'new_operations'],
        'real_estate.minimum_title_length' => ['domain' => 'real_estate', 'label' => 'Longueur minimale du titre', 'type' => 'integer', 'default' => 5, 'public' => true, 'min' => 5, 'max' => 100, 'impact' => 'new_publications'],
        'real_estate.minimum_description_length' => ['domain' => 'real_estate', 'label' => 'Longueur minimale de la description', 'type' => 'integer', 'default' => 10, 'public' => true, 'min' => 10, 'max' => 10000, 'impact' => 'new_publications'],
        'real_estate.require_photo_for_publication' => ['domain' => 'real_estate', 'label' => 'Exiger une photo pour publier', 'type' => 'boolean', 'default' => true, 'public' => true, 'impact' => 'new_publications'],
        'real_estate.visit_request_validity_hours' => ['domain' => 'real_estate', 'label' => 'Validité initiale d’une demande de visite (heures)', 'type' => 'integer', 'default' => 48, 'public' => false, 'min' => 1, 'max' => 168, 'impact' => 'new_visits'],
        'real_estate.visit_response_target_hours' => ['domain' => 'real_estate', 'label' => 'Délai indicatif de réponse (heures)', 'type' => 'integer', 'default' => 24, 'public' => false, 'min' => 1, 'max' => 168, 'impact' => 'metrics_only'],

        'contact_email' => ['domain' => 'communication', 'label' => 'Adresse e-mail officielle', 'type' => 'string', 'default' => null, 'public' => true, 'format' => 'email', 'max' => 254, 'impact' => 'immediate'],
        'contact_phone' => ['domain' => 'communication', 'label' => 'Téléphone officiel', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 40, 'format' => 'phone', 'impact' => 'immediate'],
        'contact_address' => ['domain' => 'communication', 'label' => 'Adresse officielle', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 500, 'impact' => 'immediate'],
        'whatsapp_number' => ['domain' => 'communication', 'label' => 'WhatsApp officiel', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 40, 'format' => 'phone', 'impact' => 'immediate'],
        'maintenance_message' => ['domain' => 'communication', 'label' => 'Message d’information de maintenance', 'type' => 'string', 'default' => null, 'public' => true, 'max' => 1000, 'impact' => 'immediate'],
        'facebook_url' => ['domain' => 'communication', 'label' => 'Page Facebook', 'type' => 'string', 'default' => null, 'public' => true, 'format' => 'https_url', 'max' => 2048, 'impact' => 'immediate'],
        'instagram_url' => ['domain' => 'communication', 'label' => 'Page Instagram', 'type' => 'string', 'default' => null, 'public' => true, 'format' => 'https_url', 'max' => 2048, 'impact' => 'immediate'],
    ];

    public static function domains(): array
    {
        return self::DOMAINS;
    }

    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public static function definition(string $key): ?array
    {
        $definition = self::DEFINITIONS[$key] ?? null;
        if ($definition === null) {
            return null;
        }

        $definition['permission'] = self::DOMAINS[$definition['domain']]['permission'] ?? 'admin.settings.update';
        $definition['view_permission'] = self::DOMAINS[$definition['domain']]['view_permission'] ?? 'admin.settings.view';
        return $definition;
    }

    public static function canView(User $user, string $key): bool
    {
        $definition = self::definition($key);
        if ($definition === null) {
            return false;
        }

        $permission = $definition['view_permission'] ?? 'admin.settings.view';

        return $user->isAdmin()
            || $user->hasAnyPermission([$permission, 'admin.settings.view']);
    }

    public static function canUpdate(User $user, string $key): bool
    {
        $definition = self::definition($key);
        if ($definition === null) {
            return false;
        }

        $permission = $definition['permission'] ?? 'admin.settings.update';

        return $user->isAdmin()
            || $user->hasPermission($permission);
    }

    public static function isEditable(string $key): bool
    {
        return isset(self::DEFINITIONS[$key]);
    }

    public static function isPublic(string $key): bool
    {
        return (bool) (self::DEFINITIONS[$key]['public'] ?? false);
    }

    public static function isSecret(string $key): bool
    {
        return preg_match('/password|secret|token|private|api[_-]?key|app[_-]?key|credential/i', $key) === 1;
    }

    public static function validate(Setting $setting, mixed $value): void
    {
        $definition = self::definition($setting->key);
        if ($definition === null) {
            throw ValidationException::withMessages([
                'key' => 'Ce paramètre n’est pas administrable.',
            ]);
        }

        if ($value === null) {
            if (($definition['default'] ?? null) === null) {
                return;
            }

            throw ValidationException::withMessages([
                'value' => 'Cette valeur ne peut pas être vide.',
            ]);
        }

        $valid = match ($definition['type']) {
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
            'json' => is_array($value) || is_object($value)
                || (is_string($value) && self::isValidJson($value)),
            'string', 'file' => is_string($value),
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages([
                'value' => 'La valeur ne correspond pas au type attendu.',
            ]);
        }

        if (is_string($value)) {
            if (preg_match('/<[^>]*>|javascript:/i', $value)) {
                throw ValidationException::withMessages(['value' => 'Le HTML et les scripts ne sont pas autorisés.']);
            }

            $length = mb_strlen(trim($value));
            if (isset($definition['min']) && $length < $definition['min']) {
                throw ValidationException::withMessages(['value' => 'La valeur est trop courte.']);
            }
            if (isset($definition['max']) && $length > $definition['max']) {
                throw ValidationException::withMessages(['value' => 'La valeur dépasse la longueur autorisée.']);
            }
            if (($definition['format'] ?? null) === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['value' => 'L’adresse e-mail est invalide.']);
            }
            if (($definition['format'] ?? null) === 'https_url') {
                $scheme = parse_url($value, PHP_URL_SCHEME);
                if ($scheme !== 'https' || ! filter_var($value, FILTER_VALIDATE_URL)) {
                    throw ValidationException::withMessages(['value' => 'Seules les URL HTTPS valides sont autorisées.']);
                }
            }
            if (($definition['format'] ?? null) === 'phone') {
                $digits = preg_replace('/\\D+/', '', $value);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    throw ValidationException::withMessages(['value' => 'Le numéro doit contenir entre 7 et 15 chiffres.']);
                }
            }
            if (isset($definition['allowed']) && ! in_array($value, $definition['allowed'], true)) {
                throw ValidationException::withMessages(['value' => 'Cette valeur ne fait pas partie des choix autorisés.']);
            }
        }

        if ($definition['type'] === 'integer') {
            $number = (int) $value;
            if ($number < ($definition['min'] ?? PHP_INT_MIN) || $number > ($definition['max'] ?? PHP_INT_MAX)) {
                throw ValidationException::withMessages(['value' => 'La valeur numérique est hors limites.']);
            }
        }

        if ($setting->key === 'about_features') {
            $features = is_string($value)
                ? json_decode($value, true)
                : (is_object($value) ? json_decode(json_encode($value), true) : $value);

            if (! is_array($features) || ! array_is_list($features)) {
                throw ValidationException::withMessages(['value' => 'Les fonctionnalités doivent être une liste JSON.']);
            }

            $allowedFields = ['key', 'title', 'description', 'icon'];
            foreach ($features as $feature) {
                if (! is_array($feature)
                    || array_diff(array_keys($feature), $allowedFields) !== []
                    || array_diff($allowedFields, array_keys($feature)) !== []) {
                    throw ValidationException::withMessages([
                        'value' => 'Chaque fonctionnalité doit respecter la structure key, title, description et icon.',
                    ]);
                }

                $limits = ['key' => 64, 'title' => 120, 'description' => 300, 'icon' => 50];
                foreach ($limits as $field => $maxLength) {
                    $text = $feature[$field];
                    if (! is_string($text)
                        || trim($text) === ''
                        || mb_strlen($text) > $maxLength
                        || preg_match('/<[^>]*>|javascript:/i', $text)) {
                        throw ValidationException::withMessages([
                            'value' => "Le champ {$field} d’une fonctionnalité est invalide.",
                        ]);
                    }
                }

                if (! preg_match('/^[a-z0-9_-]+$/i', $feature['key'])) {
                    throw ValidationException::withMessages([
                        'value' => 'La clé d’une fonctionnalité doit être un identifiant simple.',
                    ]);
                }
            }
        }

        if ($setting->key === 'real_estate.allowed_currencies') {
            $currencies = is_string($value) ? json_decode($value, true) : $value;
            if (! is_array($currencies) || $currencies === [] || count($currencies) !== count(array_unique($currencies))) {
                throw ValidationException::withMessages(['value' => 'Sélectionnez au moins une devise sans doublon.']);
            }
            foreach ($currencies as $currency) {
                if (! in_array($currency, ['USD', 'CDF'], true)) {
                    throw ValidationException::withMessages(['value' => 'Une devise sélectionnée n’est pas prise en charge.']);
                }
            }
            if (! in_array(Setting::get('default_currency', 'USD'), $currencies, true)) {
                throw ValidationException::withMessages(['value' => 'La devise par défaut doit rester autorisée.']);
            }
        }

        if ($setting->key === 'site_logo'
            && (! is_string($value) || ! str_starts_with($value, 'platform/branding/logo-') || str_contains($value, '..'))) {
            throw ValidationException::withMessages(['value' => 'Le logo doit être téléversé depuis le mécanisme sécurisé prévu.']);
        }

        if ($setting->key === 'default_currency') {
            $currencies = Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']);
            if (! is_array($currencies) || ! in_array($value, $currencies, true)) {
                throw ValidationException::withMessages(['value' => 'La devise par défaut doit appartenir aux devises autorisées.']);
            }
        }
    }

    private static function isValidJson(string $value): bool
    {
        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
