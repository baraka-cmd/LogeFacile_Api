<?php

namespace Database\Seeders;

use App\Models\Marketing\Banner;
use Illuminate\Database\Seeder;

class BannersSeeder extends Seeder
{
    /**
     * Désactive uniquement les anciennes bannières de démonstration commerciales
     * connues. Les communications LogeFacile sont créées et publiées depuis le
     * backoffice afin d'éviter de diffuser des campagnes SHOPPRO ou des médias
     * qui ne correspondent plus au produit.
     */
    public function run(): void
    {
        Banner::query()
            ->whereIn('title', [
                "Soldes d'été",
                'Nouveaux Smartphones',
                'Mode Tendance',
                'Livraison Gratuite',
            ])
            ->update(['is_active' => false]);
    }
}
