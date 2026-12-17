<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Admin\Setting;

class SettingsSeeder extends Seeder
{
    /**
     * Seed des paramètres généraux
     */
    public function run(): void
    {
        $settings = [
            ['key' => 'site_name', 'value' => 'LogeFacile', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'site_description', 'value' => 'Plateforme de recherche et de location de logements', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'site_logo', 'value' => null, 'group' => 'general', 'type' => 'file', 'is_public' => true],
            ['key' => 'contact_email', 'value' => null, 'group' => 'general', 'type' => 'string', 'is_public' => false],
            ['key' => 'contact_phone', 'value' => null, 'group' => 'general', 'type' => 'string', 'is_public' => false],
            ['key' => 'default_currency', 'value' => 'USD', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'default_country', 'value' => 'CD', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'default_city', 'value' => 'Goma', 'group' => 'general', 'type' => 'string', 'is_public' => true],
            ['key' => 'meta_title', 'value' => 'LogeFacile - Trouvez votre logement', 'group' => 'seo', 'type' => 'string', 'is_public' => true],
            ['key' => 'meta_description', 'value' => 'Découvrez des logements à louer et contactez directement leurs propriétaires.', 'group' => 'seo', 'type' => 'string', 'is_public' => true],
            ['key' => 'facebook_url', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => false],
            ['key' => 'instagram_url', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => false],
            ['key' => 'whatsapp_number', 'value' => null, 'group' => 'social', 'type' => 'string', 'is_public' => false],
        ];

        Setting::whereIn('key', [
            'free_shipping_threshold',
            'default_shipping_fee',
            'delivery_days',
            'tax_rate',
            'cash_on_delivery',
        ])->update(['is_public' => false]);

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}