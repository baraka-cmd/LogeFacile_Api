<?php

namespace Database\Seeders;

use App\Models\Support\Faq;
use App\Models\Support\FaqCategory;
use Illuminate\Database\Seeder;

class FaqCategoriesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Recherche de logements',
                'slug' => 'recherche-logements',
                'icon' => 'search',
                'description' => 'Recherche, filtres et consultation des annonces',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Contact et visites',
                'slug' => 'contact-visites',
                'icon' => 'phone',
                'description' => 'Contacter un propriétaire et organiser une visite',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Espace propriétaire',
                'slug' => 'espace-proprietaire',
                'icon' => 'home',
                'description' => 'Créer, modifier et gérer une annonce immobilière',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Favoris et disponibilité',
                'slug' => 'favoris-disponibilite',
                'icon' => 'favorite',
                'description' => 'Enregistrer un logement et suivre sa disponibilité',
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'name' => 'Compte & Sécurité',
                'slug' => 'compte-securite',
                'icon' => 'user',
                'description' => 'Compte, confidentialité et signalement d’annonces',
                'sort_order' => 5,
                'is_active' => true,
            ],
        ];

        $legacyCategories = FaqCategory::query()
            ->whereIn('slug', [
                'commandes',
                'paiements',
                'livraison',
                'retours-remboursements',
            ])
            ->get();
        Faq::query()
            ->whereIn('faq_category_id', $legacyCategories->modelKeys())
            ->update(['is_active' => false]);
        FaqCategory::query()
            ->whereIn('id', $legacyCategories->modelKeys())
            ->update(['is_active' => false]);

        foreach ($categories as $category) {
            FaqCategory::updateOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}
