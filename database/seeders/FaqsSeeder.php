<?php

namespace Database\Seeders;

use App\Models\Support\Faq;
use App\Models\Support\FaqCategory;
use Illuminate\Database\Seeder;
use RuntimeException;

class FaqsSeeder extends Seeder
{
    public function run(): void
    {
        $categories = FaqCategory::query()
            ->whereIn('slug', [
                'recherche-logements',
                'contact-visites',
                'espace-proprietaire',
                'favoris-disponibilite',
                'compte-securite',
            ])
            ->pluck('id', 'slug');

        $faqs = [
            [
                'category' => 'recherche-logements',
                'audience' => 'all',
                'question' => 'Comment trouver un logement qui correspond à mes critères ?',
                'answer' => 'Ouvrez la recherche de logements, saisissez une ville ou un quartier, puis utilisez les filtres disponibles (type de logement, budget et nombre de chambres). Vérifiez les détails et les photos de chaque annonce avant de contacter le propriétaire.',
                'slug' => 'trouver-un-logement-selon-mes-criteres',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'recherche-logements',
                'audience' => 'all',
                'question' => 'Les annonces affichées sont-elles toutes disponibles ?',
                'answer' => "La disponibilité peut changer après la publication d'une annonce. Consultez son statut et contactez le propriétaire pour le confirmer avant de vous déplacer. Une annonce qui n'est plus disponible doit être signalée afin que l'équipe puisse la vérifier.",
                'slug' => 'verifier-disponibilite-annonce',
                'is_popular' => true,
                'sort_order' => 2,
            ],
            [
                'category' => 'contact-visites',
                'audience' => 'tenant',
                'question' => 'Comment contacter le propriétaire d’un logement ?',
                'answer' => "Ouvrez l'annonce et utilisez les coordonnées ou l'action de contact proposées sur sa fiche. Présentez votre demande clairement et confirmez les modalités avec le propriétaire. Ne partagez jamais votre mot de passe ni un code de vérification.",
                'slug' => 'contacter-proprietaire-logement',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'contact-visites',
                'audience' => 'tenant',
                'question' => 'Comment organiser une visite ?',
                'answer' => "Contactez le propriétaire depuis l'annonce pour convenir directement d'un jour, d'une heure et du lieu de rendez-vous. Confirmez les informations avant de partir et ne versez pas d'argent avant d'avoir vérifié le logement, l'identité de votre interlocuteur et les conditions convenues.",
                'slug' => 'organiser-visite-logement',
                'is_popular' => true,
                'sort_order' => 2,
            ],
            [
                'category' => 'espace-proprietaire',
                'audience' => 'owner',
                'question' => 'Comment publier une annonce de logement ?',
                'answer' => "Connectez-vous avec votre compte propriétaire, ouvrez la gestion des annonces et choisissez d'en créer une. Complétez les informations demandées, ajoutez des photos représentatives et soumettez l'annonce. Son affichage dépend de sa validation et de son statut.",
                'slug' => 'publier-annonce-logement',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'espace-proprietaire',
                'audience' => 'owner',
                'question' => 'Comment modifier ou retirer une annonce ?',
                'answer' => "Depuis la gestion de vos annonces, sélectionnez le logement concerné pour accéder aux actions disponibles. Mettez à jour les informations inexactes et retirez ou désactivez rapidement une annonce qui n'est plus disponible.",
                'slug' => 'modifier-retirer-annonce',
                'is_popular' => false,
                'sort_order' => 2,
            ],
            [
                'category' => 'favoris-disponibilite',
                'audience' => 'tenant',
                'question' => 'Comment enregistrer un logement dans mes favoris ?',
                'answer' => "Connectez-vous, puis utilisez le bouton de favori sur la fiche du logement. Vous retrouverez les annonces enregistrées dans la rubrique des favoris de votre compte. Si vous êtes déconnecté, connectez-vous avant d'enregistrer un favori.",
                'slug' => 'enregistrer-logement-favoris',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'favoris-disponibilite',
                'audience' => 'tenant',
                'question' => 'Que faire si un logement en favori n’est plus disponible ?',
                'answer' => "La disponibilité d'un logement peut évoluer. Vérifiez le statut de l'annonce et contactez le propriétaire pour obtenir une confirmation récente. Vous pouvez retirer le logement de vos favoris s'il ne vous intéresse plus.",
                'slug' => 'favori-logement-indisponible',
                'is_popular' => false,
                'sort_order' => 2,
            ],
            [
                'category' => 'compte-securite',
                'audience' => 'all',
                'question' => 'Comment protéger mon compte LogeFacile ?',
                'answer' => "Utilisez un mot de passe unique et gardez-le confidentiel. Ne communiquez jamais vos codes de vérification. Vérifiez les informations d'une annonce et l'identité de votre interlocuteur avant tout rendez-vous ou paiement.",
                'slug' => 'proteger-compte-logefacile',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'compte-securite',
                'audience' => 'all',
                'question' => 'Comment signaler une annonce ou un comportement suspect ?',
                'answer' => "Utilisez le moyen de signalement disponible sur l'annonce ou contactez l'assistance en indiquant le lien de l'annonce et les faits observés. N'envoyez pas de mot de passe ni de code de vérification. L'équipe pourra examiner le signalement.",
                'slug' => 'signaler-annonce-suspecte',
                'is_popular' => true,
                'sort_order' => 2,
            ],
        ];

        foreach ($faqs as $faq) {
            $categoryId = $categories->get($faq['category']);
            if ($categoryId === null) {
                throw new RuntimeException(
                    'La categorie FAQ est absente : '.$faq['category'],
                );
            }

            unset($faq['category']);
            Faq::query()->updateOrCreate(
                ['slug' => $faq['slug']],
                [
                    ...$faq,
                    'faq_category_id' => $categoryId,
                    'is_active' => true,
                ],
            );
        }
    }
}
