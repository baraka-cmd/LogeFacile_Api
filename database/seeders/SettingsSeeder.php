<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Admin\Setting;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'site_name', 'value' => 'LogeFacile', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'site_description', 'value' => 'Plateforme de mise en relation immobilière entre propriétaires et locataires', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'site_logo', 'value' => null, 'group' => 'general', 'type' => 'file', 'is_public' => true],
            ['key' => 'about_mission', 'value' => 'Faciliter la recherche de logements et la mise en relation entre locataires et propriétaires grâce à une plateforme numérique simple et organisée.', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'about_features', 'value' => json_encode([
                ['key' => 'search', 'title' => 'Recherche de logements', 'description' => 'Trouver des annonces selon vos critères.', 'icon' => 'search'],
                ['key' => 'listings', 'title' => 'Annonces immobilières', 'description' => 'Publier et consulter des logements.', 'icon' => 'home'],
                ['key' => 'favorites', 'title' => 'Favoris', 'description' => 'Enregistrer les logements qui vous intéressent.', 'icon' => 'favorite'],
                ['key' => 'visits', 'title' => 'Visites', 'description' => 'Organiser et suivre les demandes de visite.', 'icon' => 'calendar'],
                ['key' => 'reviews', 'title' => 'Avis', 'description' => 'Consulter les retours liés aux logements.', 'icon' => 'star'],
                ['key' => 'safety', 'title' => 'Sécurité', 'description' => 'Signaler une annonce ou un comportement suspect.', 'icon' => 'shield'],
            ], JSON_UNESCAPED_UNICODE), 'group' => 'general', 'type' => 'json', 'is_public' => true],
            ['key' => 'contact_email', 'value' => null, 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'contact_phone', 'value' => null, 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'website_url', 'value' => null, 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'default_currency', 'value' => 'USD', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'default_country', 'value' => 'CD', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'default_city', 'value' => 'Goma', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'meta_title', 'value' => 'LogeFacile - Trouvez votre logement', 'group' => 'seo', 'type' => 'string', 'is_public' => true],
            ['key' => 'meta_description', 'value' => 'Découvrez des logements à louer et contactez directement leurs propriétaires.', 'group' => 'seo', 'type' => 'string', 'is_public' => true],
            ['key' => 'facebook_url', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => true],
            ['key' => 'instagram_url', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => true],
            ['key' => 'whatsapp_number', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => true],
        ];

        Setting::whereIn('key', [
            'free_shipping_threshold',
            'default_shipping_fee',
            'delivery_days',
            'tax_rate',
            'cash_on_delivery',
        ])->update(['is_public' => false, 'is_active' => false]);

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }
    }
}
