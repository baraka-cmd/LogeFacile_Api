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
            ['key' => 'contact_address', 'value' => null, 'group' => 'communication', 'type' => 'string', 'description' => 'Adresse officielle de contact de LogeFacile.', 'is_public' => true],
            ['key' => 'maintenance_message', 'value' => null, 'group' => 'communication', 'type' => 'string', 'description' => 'Message informatif public lié à une maintenance. Ne met pas la plateforme en mode maintenance.', 'is_public' => true],
            ['key' => 'whatsapp_number', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => true],
            ['key' => 'real_estate.allowed_currencies', 'value' => json_encode(['USD', 'CDF']), 'group' => 'real_estate', 'type' => 'json', 'description' => 'Devises acceptées pour les nouvelles annonces.', 'is_public' => true],
            ['key' => 'real_estate.max_listing_images', 'value' => '8', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Nombre maximal de photos par logement.', 'is_public' => true],
            ['key' => 'real_estate.max_image_size_kb', 'value' => '5120', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Taille maximale autorisée par photo en kilo-octets.', 'is_public' => true],
            ['key' => 'real_estate.minimum_title_length', 'value' => '5', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Longueur minimale du titre pour publier une annonce.', 'is_public' => true],
            ['key' => 'real_estate.minimum_description_length', 'value' => '10', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Longueur minimale de la description pour publier une annonce.', 'is_public' => true],
            ['key' => 'real_estate.require_photo_for_publication', 'value' => '1', 'group' => 'real_estate', 'type' => 'boolean', 'description' => 'Exiger au moins une photo pour publier un logement.', 'is_public' => true],
            ['key' => 'real_estate.visit_request_validity_hours', 'value' => '48', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Validité initiale des nouvelles demandes de visite, en heures.', 'is_public' => false],
            ['key' => 'real_estate.visit_response_target_hours', 'value' => '24', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Délai indicatif de réponse aux demandes de visite, en heures.', 'is_public' => false],
        ];

        Setting::whereIn('key', [
            'free_shipping_threshold',
            'default_shipping_fee',
            'delivery_days',
            'tax_rate',
            'cash_on_delivery',
        ])->update(['is_public' => false, 'is_active' => false]);

        foreach ($settings as $setting) {
            Setting::firstOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }
    }
}
