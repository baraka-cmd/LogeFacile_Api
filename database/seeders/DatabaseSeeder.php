<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException(
                'Le jeu de données LogeFacile est réservé à l’environnement local.',
            );
        }

        $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            CurrenciesSeeder::class,
            LanguagesSeeder::class,
            CountriesSeeder::class,
            CitiesSeeder::class,
            FaqCategoriesSeeder::class,
            FaqsSeeder::class,
            LegalDocumentsSeeder::class,
            LogeFacileDemoSeeder::class,
        ]);
    }
}
