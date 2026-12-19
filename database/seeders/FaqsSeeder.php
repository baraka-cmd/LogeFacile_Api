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
                'avis-signalements',
                'aide-assistance',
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
                'answer' => "Ouvrez l'annonce et utilisez les coordonnées ou l'action de contact proposées sur sa fiche. Pour demander un rendez-vous, privilégiez l'action Demander une visite lorsqu'elle est disponible. Ne partagez jamais votre mot de passe ni un code de vérification.",
                'slug' => 'contacter-proprietaire-logement',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'contact-visites',
                'audience' => 'tenant',
                'question' => 'Comment organiser une visite ?',
                'answer' => "Ouvrez l'annonce, utilisez l'action Demander une visite et transmettez votre demande. Suivez ensuite son statut dans la rubrique Mes visites et attendez la réponse du propriétaire avant de vous déplacer. Vérifiez les informations du rendez-vous et ne versez pas d'argent avant les vérifications nécessaires.",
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
                'category' => 'espace-proprietaire',
                'audience' => 'owner',
                'question' => 'Comment faire vérifier mon identité de propriétaire ?',
                'answer' => 'Ouvrez la rubrique de vérification de votre compte propriétaire, consultez les pièces demandées et transmettez uniquement les documents requis par l’application. Suivez ensuite le statut de votre vérification et répondez aux demandes de complément éventuelles.',
                'slug' => 'verification-identite-proprietaire',
                'is_popular' => true,
                'sort_order' => 3,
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
            [
                'category' => 'contact-visites',
                'audience' => 'tenant',
                'question' => 'Une visite confirmée signifie-t-elle que le logement est réservé ?',
                'answer' => 'Non. Une visite sert à découvrir le logement et à échanger avec le propriétaire. Elle ne constitue ni une réservation, ni une attribution du logement, ni un contrat de location. Les conditions doivent être convenues séparément entre les parties.',
                'slug' => 'visite-confirmee-reservation-logement',
                'is_popular' => true,
                'sort_order' => 3,
            ],
            [
                'category' => 'contact-visites',
                'audience' => 'tenant',
                'question' => 'Que faire si le propriétaire ne répond pas à ma demande de visite ?',
                'answer' => 'Vérifiez le statut de votre demande et patientez le temps nécessaire. Vous pouvez utiliser les coordonnées de contact rendues visibles par le propriétaire ou consulter d’autres annonces. En cas de comportement suspect, transmettez un signalement à l’assistance.',
                'slug' => 'proprietaire-ne-repond-pas-demande-visite',
                'is_popular' => false,
                'sort_order' => 4,
            ],
            [
                'category' => 'espace-proprietaire',
                'audience' => 'owner',
                'question' => 'Comment mettre à jour la disponibilité de mon logement ?',
                'answer' => 'Ouvrez Mes annonces, choisissez le logement concerné et utilisez l’action de disponibilité proposée. Si le logement est loué ou n’est plus proposé, mettez son statut à jour rapidement afin qu’il ne soit plus présenté comme disponible.',
                'slug' => 'mettre-a-jour-disponibilite-logement',
                'is_popular' => true,
                'sort_order' => 3,
            ],
            [
                'category' => 'espace-proprietaire',
                'audience' => 'owner',
                'question' => 'Comment répondre à une demande de visite ?',
                'answer' => 'Ouvrez la rubrique Mes visites, sélectionnez la demande concernée et utilisez l’action disponible pour la confirmer ou la refuser selon son état. Vérifiez la date et l’heure avant de confirmer le rendez-vous.',
                'slug' => 'repondre-demande-visite-proprietaire',
                'is_popular' => true,
                'sort_order' => 4,
            ],
            [
                'category' => 'compte-securite',
                'audience' => 'all',
                'question' => 'Comment éviter les arnaques lors d’une recherche de logement ?',
                'answer' => 'Visitez le logement ou faites les vérifications nécessaires, vérifiez l’identité et l’autorisation de votre interlocuteur, et assurez-vous de comprendre les conditions de location. Ne transmettez jamais vos codes de vérification et ne versez pas d’argent avant des vérifications suffisantes.',
                'slug' => 'eviter-arnaques-location-logement',
                'is_popular' => true,
                'sort_order' => 3,
            ],
            [
                'category' => 'avis-signalements',
                'audience' => 'tenant',
                'question' => 'Comment publier un avis sur un logement ?',
                'answer' => 'Ouvrez la fiche du logement concerné et utilisez l’action de dépôt d’avis lorsqu’elle est disponible pour votre compte. Décrivez votre expérience de manière honnête, précise et respectueuse. Les conditions d’éligibilité affichées par la plateforme s’appliquent.',
                'slug' => 'publier-avis-logement',
                'is_popular' => true,
                'sort_order' => 1,
            ],
            [
                'category' => 'avis-signalements',
                'audience' => 'all',
                'question' => 'Comment consulter les avis d’un logement ?',
                'answer' => 'Ouvrez l’annonce du logement et consultez la section des avis lorsqu’elle est disponible. Les avis affichés concernent le logement sélectionné ; ils ne doivent pas être confondus avec les avis d’autres annonces du même propriétaire.',
                'slug' => 'consulter-avis-logement',
                'is_popular' => true,
                'sort_order' => 2,
            ],
            [
                'category' => 'avis-signalements',
                'audience' => 'all',
                'question' => 'Comment signaler un avis ou une annonce inappropriée ?',
                'answer' => 'Utilisez l’action de signalement disponible sur le contenu concerné ou contactez l’assistance. Indiquez les faits observés sans publier de données personnelles inutiles. L’équipe examinera le signalement selon les règles de modération.',
                'slug' => 'signaler-avis-annonce-inappropriee',
                'is_popular' => true,
                'sort_order' => 3,
            ],
            [
                'category' => 'aide-assistance',
                'audience' => 'all',
                'question' => 'Comment contacter l’assistance LogeFacile ?',
                'answer' => 'Ouvrez la rubrique Aide & Support de votre application et créez une demande en décrivant clairement votre difficulté. Ajoutez uniquement les informations nécessaires au traitement de votre demande et ne communiquez jamais votre mot de passe ni vos codes de vérification.',
                'slug' => 'contacter-assistance-logefacile',
                'is_popular' => true,
                'sort_order' => 1,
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
