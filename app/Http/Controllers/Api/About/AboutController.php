<?php

namespace App\Http\Controllers\Api\About;

use App\Http\Controllers\Controller;
use App\Models\Admin\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AboutController extends Controller
{
    /**
     * Retourne uniquement les informations publiques actives de LogeFacile.
     * Les clés internes et paramètres non publics ne sont jamais exposés.
     */
    public function show(): JsonResponse
    {
        $allowedKeys = [
            'site_name',
            'site_description',
            'site_logo',
            'about_mission',
            'about_features',
            'website_url',
            'contact_email',
            'contact_phone',
            'contact_address',
            'facebook_url',
            'instagram_url',
            'whatsapp_number',
            'maintenance_message',
        ];

        $settings = Setting::query()
            ->whereIn('key', $allowedKeys)
            ->where('is_public', true)
            ->where('is_active', true)
            ->get()
            ->keyBy('key');

        $value = static fn (string $key): mixed => $settings->get($key)?->typed_value;

        $httpsUrl = static function (mixed $candidate): ?string {
            if (! is_string($candidate) || trim($candidate) === '') {
                return null;
            }

            $candidate = trim($candidate);
            $scheme = parse_url($candidate, PHP_URL_SCHEME);

            return $scheme === 'https' && filter_var($candidate, FILTER_VALIDATE_URL)
                ? $candidate
                : null;
        };

        $logo = $value('site_logo');
        if (is_string($logo) && trim($logo) !== '') {
            $logo = $httpsUrl($logo) ?? Storage::disk('public')->url($logo);
        } else {
            $logo = null;
        }

        $whatsapp = $value('whatsapp_number');
        if (is_string($whatsapp) && trim($whatsapp) !== '') {
            $whatsapp = $httpsUrl($whatsapp);
            if ($whatsapp === null) {
                $digits = preg_replace('/\D+/', '', (string) $value('whatsapp_number'));
                $whatsapp = $digits !== '' ? 'https://wa.me/'.$digits : null;
            }
        } else {
            $whatsapp = null;
        }

        $socialLinks = array_filter([
            'facebook' => $httpsUrl($value('facebook_url')),
            'instagram' => $httpsUrl($value('instagram_url')),
            'whatsapp' => $whatsapp,
        ]);

        $features = $value('about_features');
        if (! is_array($features)) {
            $features = [];
        }

        $email = $value('contact_email');
        $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
            ? $email
            : null;

        $phone = $value('contact_phone');
        $phone = is_string($phone) && trim($phone) !== '' ? trim($phone) : null;

        $allowedCurrencies = Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']);
        if (! is_array($allowedCurrencies) || $allowedCurrencies === []) {
            $allowedCurrencies = ['USD', 'CDF'];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'name' => $value('site_name') ?: 'LogeFacile',
                'description' => $value('site_description'),
                'mission' => $value('about_mission'),
                'logo_url' => $logo,
                'website' => $httpsUrl($value('website_url')),
                'contact_email' => $email,
                'contact_phone' => $phone,
                'contact_address' => $value('contact_address'),
                'maintenance_message' => $value('maintenance_message'),
                'social_links' => $socialLinks,
                'features' => array_values($features),
                'real_estate' => [
                    'allowed_currencies' => array_values($allowedCurrencies),
                    'default_currency' => Setting::get('default_currency', 'USD'),
                    'max_listing_images' => (int) Setting::get('real_estate.max_listing_images', 8),
                    'max_image_size_kb' => (int) Setting::get('real_estate.max_image_size_kb', 5120),
                    'minimum_title_length' => (int) Setting::get('real_estate.minimum_title_length', 5),
                    'minimum_description_length' => (int) Setting::get('real_estate.minimum_description_length', 10),
                    'require_photo_for_publication' => (bool) Setting::get('real_estate.require_photo_for_publication', true),
                ],
            ],
        ])->header('Cache-Control', 'public, max-age=0, must-revalidate');
    }
}
