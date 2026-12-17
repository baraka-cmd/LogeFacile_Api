<?php

namespace App\Http\Controllers\Api\About;

use App\Http\Controllers\Controller;
use App\Models\Admin\Setting;
use Illuminate\Http\JsonResponse;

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
            'facebook_url',
            'instagram_url',
            'whatsapp_number',
        ];

        $settings = Setting::query()
            ->whereIn('key', $allowedKeys)
            ->where('is_public', true)
            ->where('is_active', true)
            ->get()
            ->keyBy('key');

        $value = static fn (string $key): mixed => $settings->get($key)?->typed_value;

        $socialLinks = array_filter([
            'facebook' => $value('facebook_url'),
            'instagram' => $value('instagram_url'),
            'whatsapp' => $value('whatsapp_number'),
        ], static fn ($item) => is_string($item) && trim($item) !== '');

        $features = $value('about_features');
        if (! is_array($features)) {
            $features = [];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'name' => $value('site_name') ?: 'LogeFacile',
                'description' => $value('site_description'),
                'mission' => $value('about_mission'),
                'logo_url' => $value('site_logo'),
                'website' => $value('website_url'),
                'contact_email' => $value('contact_email'),
                'contact_phone' => $value('contact_phone'),
                'social_links' => $socialLinks,
                'features' => array_values($features),
            ],
        ])->header('Cache-Control', 'public, max-age=300');
    }
}
