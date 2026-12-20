<?php

namespace Database\Seeders;

use App\Models\Legal\LegalDocument;
use App\Models\Legal\LegalDocumentVersion;
use Illuminate\Database\Seeder;

class LegalDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        LegalDocument::query()
            ->whereIn('type', ['refund_policy', 'shipping_policy', 'about'])
            ->update(['is_active' => false]);

        $documents = [
            [
                'title' => 'Conditions d\'utilisation',
                'slug' => 'conditions-utilisation',
                'type' => 'terms_conditions',
                'content' => <<<'MARKDOWN'
# Conditions d'utilisation de LogeFacile

**Version : 2.0.0 — Mise à jour : 17 décembre 2026**

## Sommaire
1. Présentation et acceptation
2. Description du service
3. Compte utilisateur
4. Engagements du locataire
5. Engagements du propriétaire
6. Annonces immobilières
7. Contacts et visites
8. Avis et évaluations
9. Sécurité et comportements interdits
10. Signalements et modération
11. Disponibilité du service
12. Propriété intellectuelle
13. Suspension et résiliation
14. Responsabilité de la plateforme
15. Modifications
16. Droit applicable et différends
17. Contact

## 1. Présentation et acceptation
LogeFacile est une plateforme numérique de mise en relation entre des personnes qui recherchent un logement (locataires) et des personnes qui proposent un logement (propriétaires ou personnes dûment autorisées). L'utilisation des fonctionnalités implique la prise de connaissance des présentes conditions. Lorsqu'une acceptation formelle est demandée lors de l'inscription ou à la suite d'une nouvelle version, elle est enregistrée pour la version concernée.

## 2. Description du service
Selon les fonctionnalités effectivement activées, LogeFacile permet de rechercher et consulter des annonces, publier et gérer des logements, enregistrer des favoris, contacter un propriétaire, organiser et suivre des visites, consulter ou déposer des avis éligibles, et contacter l'assistance. La disponibilité d'une fonctionnalité dépend de la version de l'application et de son activation par la plateforme.

## 3. Compte utilisateur
L'utilisateur fournit des informations exactes, les maintient à jour et protège ses identifiants. Il est responsable des actions effectuées depuis son compte, sous réserve des règles légales applicables. Il ne doit pas usurper l'identité d'un tiers, partager ses codes de vérification ni accéder au compte d'une autre personne.

## 4. Engagements du locataire
Le locataire s'engage à communiquer honnêtement, respecter les personnes et les rendez-vous convenus, utiliser les coordonnées uniquement pour la mise en relation concernée, ne pas harceler un propriétaire et ne pas publier de faux avis ou de signalements abusifs.

## 5. Engagements du propriétaire
Le propriétaire déclare disposer du droit ou de l'autorisation nécessaire pour proposer le logement. Il publie des informations exactes, un loyer fidèle à ses conditions réelles, des photos représentatives et maintient la disponibilité à jour. Il ne publie pas de logement fictif, ne trompe pas les candidats et traite les demandes avec respect.

## 6. Annonces immobilières
Une annonce doit décrire le logement de manière loyale. Sa visibilité dépend notamment de son statut de publication, de sa validation et de sa disponibilité. Une annonce louée, retirée, suspendue ou non publiée ne doit pas être présentée comme disponible dans le catalogue public. Le propriétaire doit signaler rapidement tout changement.

## 7. Contacts et visites
Les échanges et rendez-vous sont organisés entre le locataire et le propriétaire. Une visite sert à découvrir le logement et à échanger sur une éventuelle location. **Une demande ou une confirmation de visite ne constitue ni une réservation, ni une attribution du logement, ni un contrat de bail, ni une garantie de conclusion d'une location.** Les parties doivent vérifier le logement, l'identité de leur interlocuteur et les conditions proposées avant tout engagement ou paiement.

## 8. Avis et évaluations
Les avis doivent être sincères, pertinents, respectueux et liés à une expérience réelle. Le dépôt est soumis aux critères d'éligibilité appliqués par la plateforme, notamment l'existence d'une visite terminée lorsque cette règle est activée. Sont interdits les insultes, menaces, contenus discriminatoires, fausses accusations, avis rémunérés non déclarés et données personnelles de tiers.

## 9. Sécurité et comportements interdits
Sont notamment interdits les fausses annonces, fausses identités, tentatives d'escroquerie, informations trompeuses, harcèlement, menaces, collecte abusive de coordonnées, détournement des comptes et toute utilisation contraire à la loi.

## 10. Signalements et modération
Un utilisateur peut signaler une annonce ou un comportement suspect par les moyens disponibles dans l'application ou auprès de l'assistance. LogeFacile peut examiner les éléments reçus et prendre des mesures proportionnées, telles qu'une demande de correction, une restriction de visibilité, une suspension d'annonce ou une mesure sur le compte, dans le respect des règles applicables.

## 11. Disponibilité du service
LogeFacile met en œuvre des efforts raisonnables pour assurer le fonctionnement du service. Des interruptions, retards ou indisponibilités peuvent survenir notamment pour maintenance, sécurité, connectivité ou incident technique.

## 12. Propriété intellectuelle
Les éléments propres à LogeFacile (marque, identité visuelle, textes et logiciels) sont protégés par les règles applicables. L'utilisateur conserve les droits qu'il détient sur ses contenus et accorde uniquement les autorisations nécessaires à leur hébergement, affichage et traitement pour fournir le service.

## 13. Suspension et résiliation
En cas de violation des présentes conditions ou de risque pour les utilisateurs, LogeFacile peut appliquer des mesures proportionnées, après examen des circonstances et sous réserve des obligations légales. L'utilisateur peut demander la fermeture de son compte par les moyens proposés dans l'application ou par l'assistance.

## 14. Responsabilité de la plateforme
LogeFacile fournit un service de mise en relation et n'est pas, du seul fait de la publication d'une annonce, propriétaire, mandataire immobilier, garant de l'identité déclarée, partie au bail ou dépositaire d'un paiement entre utilisateurs. Les informations publiées sont fournies par les utilisateurs. La plateforme met en place des mécanismes de signalement et de modération sans garantir l'exactitude de chaque déclaration ni l'issue d'une relation entre utilisateurs. Cette clause ne limite pas les responsabilités qui ne peuvent légalement être exclues.

## 15. Modifications
Les présentes conditions peuvent évoluer. La version applicable, sa date de publication et, lorsqu'elle est requise, son acceptation sont gérées par le système de documents légaux de LogeFacile.

## 16. Droit applicable et différends
Les présentes conditions sont interprétées conformément au droit applicable en République démocratique du Congo, sous réserve des règles impératives. Les utilisateurs sont invités à contacter l'assistance afin de rechercher une solution amiable, sans préjudice de leur droit de saisir les autorités ou juridictions compétentes.

## 17. Contact
Pour toute question relative à l'utilisation du service, utilisez la rubrique **Aide & Support** de l'application. Les coordonnées officielles de l'exploitant ne sont affichées que lorsqu'elles ont été vérifiées et publiées dans la configuration officielle de LogeFacile.
MARKDOWN,
                'version' => '2.0.0',
                'published_at' => '2026-12-17 00:00:00',
                'effective_at' => '2026-12-17 00:00:00',
                'audience' => 'all',
                'requires_acceptance' => true,
                'status' => 'published',
                'is_active' => true,
            ],
            [
                'title' => 'Politique de confidentialité',
                'slug' => 'politique-confidentialite',
                'type' => 'privacy_policy',
                'content' => <<<'MARKDOWN'
# Politique de confidentialité de LogeFacile

**Version : 2.0.0 — Mise à jour : 17 décembre 2026**

## Sommaire
1. Objet de la politique
2. Responsable du traitement
3. Données traitées
4. Finalités et bases de traitement
5. Visibilité des informations
6. Destinataires et partage
7. Hébergement et transferts
8. Conservation
9. Sécurité
10. Droits des personnes
11. Demande de suppression du compte
12. Cookies et technologies similaires
13. Prestataires techniques
14. Modifications et contact

## 1. Objet de la politique
Cette politique explique les catégories de données personnelles susceptibles d'être traitées lorsque vous utilisez LogeFacile, les finalités de ces traitements et les moyens de contacter l'équipe au sujet de vos données. Elle doit être lue avec les informations affichées au moment où chaque donnée est demandée.

## 2. Responsable du traitement
Le responsable du traitement est l'exploitant de LogeFacile. Sa dénomination légale, son adresse et son contact dédié à la confidentialité doivent être renseignés et vérifiés par l'exploitant avant publication définitive. Aucune identité juridique ou coordonnée non vérifiée n'est attribuée dans ce document. En attendant, les demandes peuvent être adressées depuis la rubrique Aide & Support de l'application.

## 3. Données traitées
Selon les fonctionnalités utilisées, LogeFacile peut traiter : les informations de compte et d'identification (nom, prénom, identifiant, photo si fournie), les coordonnées (téléphone et adresse électronique lorsqu'elles sont renseignées), les informations des annonces et leurs photos, les favoris, les demandes et statuts de visites, les avis, les demandes d'assistance et leurs pièces jointes, les préférences de thème et de langue, les préférences de notifications et certaines données techniques nécessaires au fonctionnement, au diagnostic et à la sécurité. Les champs facultatifs sont identifiés dans l'application lorsqu'ils sont demandés. Cette liste ne signifie pas que toutes ces données sont obligatoirement collectées auprès de chaque utilisateur.

## 4. Finalités et bases de traitement
Les données sont utilisées, selon le cas, pour créer et gérer le compte, publier et consulter les annonces, permettre la mise en relation, gérer les favoris et les visites, afficher les avis, envoyer les notifications demandées, répondre aux tickets, prévenir les abus, sécuriser le service et respecter les obligations légales. Le fondement applicable dépend du traitement : exécution du service demandé, obligation légale, consentement lorsqu'il est requis ou intérêt légitime après mise en balance des droits concernés.

## 5. Visibilité des informations
Les informations affichées publiquement sont limitées aux champs qu'un utilisateur choisit de rendre visibles ou que le fonctionnement du service nécessite d'afficher. Les coordonnées privées ne doivent pas être rendues publiques par défaut. Un numéro de téléphone n'est visible sur une annonce que si le réglage de visibilité correspondant est activé et que la fonctionnalité est disponible. Les informations nécessaires à une visite sont communiquées aux participants concernés dans le cadre de cette visite. Les données d'authentification, les préférences privées et les tickets d'assistance ne sont pas publics.

## 6. Destinataires et partage
Les données peuvent être accessibles aux utilisateurs directement concernés par une annonce ou une visite, au personnel habilité de l'exploitant pour les besoins du support et de la modération, et aux prestataires techniques strictement nécessaires au fonctionnement du service. Elles peuvent également être communiquées aux autorités compétentes lorsque la loi l'exige. LogeFacile ne doit pas vendre les données personnelles des utilisateurs.

## 7. Hébergement et transferts
Les données sont hébergées par les infrastructures et prestataires effectivement configurés par l'exploitant. Certains prestataires peuvent traiter des données depuis un pays autre que celui de l'utilisateur. Les lieux d'hébergement, transferts éventuels et garanties applicables doivent être documentés par l'exploitant dans sa configuration et ses informations complémentaires ; aucune localisation exclusive en République démocratique du Congo n'est promise par la présente politique.

## 8. Conservation
Les données sont conservées pendant la durée nécessaire à la finalité pour laquelle elles ont été collectées, puis supprimées ou anonymisées lorsqu'elles ne sont plus nécessaires, sous réserve des obligations légales, de la gestion des contestations et de la conservation de preuves. L'exploitant doit définir et appliquer des durées documentées par catégorie de données.

## 9. Sécurité
LogeFacile met en œuvre des mesures techniques et organisationnelles adaptées, notamment l'authentification, la limitation des accès selon les autorisations, la validation des opérations côté serveur et la protection des échanges lorsque le service est déployé en HTTPS. Aucune mesure ne permet de garantir une sécurité absolue ; l'exploitant doit maintenir, contrôler et améliorer ces protections.

## 10. Droits des personnes
Sous réserve des conditions et exceptions prévues par la réglementation applicable, vous pouvez demander des informations sur le traitement de vos données, y accéder, demander leur rectification ou leur effacement, vous opposer à certains traitements, demander une limitation lorsque ce droit s'applique et retirer un consentement lorsque le traitement repose sur celui-ci. Vous pouvez également introduire une réclamation auprès de l'autorité compétente. Les modalités et délais de réponse doivent être organisés par le responsable du traitement.

## 11. Demande de suppression du compte
Vous pouvez adresser une demande de suppression depuis les moyens de contact de l'application. La suppression doit être traitée selon une procédure qui distingue les données pouvant être effacées, celles pouvant être anonymisées et celles qui doivent être conservées pour une obligation légale ou un motif légitime documenté. La désactivation du compte ne signifie pas, à elle seule, que toutes les données ont été supprimées.

## 12. Cookies et technologies similaires
L'application mobile peut utiliser le stockage local nécessaire à ses fonctions, notamment pour conserver des préférences et des documents publics en cache. Les technologies de suivi ou cookies non essentiels ne doivent être utilisés que s'ils sont effectivement déployés et après information et consentement lorsque cela est requis.

## 13. Prestataires techniques
Les prestataires et services tiers utilisés sont ceux réellement configurés par l'exploitant (hébergement, stockage de médias, notifications ou outils de diagnostic, le cas échéant). Leur liste, leur rôle et les éventuels transferts doivent être tenus à jour. Aucun prestataire de paiement ou de livraison n'est annoncé ici, car ces services ne constituent pas le cœur du service de mise en relation décrit par LogeFacile.

## 14. Modifications et contact
Cette politique peut être mise à jour. La version et la date applicables sont indiquées en tête du document. Pour exercer vos droits ou poser une question, utilisez la rubrique Aide & Support de l'application jusqu'à ce que le contact dédié à la confidentialité de l'exploitant soit officiellement publié.
MARKDOWN,
                'version' => '2.0.0',
                'published_at' => '2026-12-17 00:00:00',
                'effective_at' => '2026-12-17 00:00:00',
                'audience' => 'all',
                'requires_acceptance' => false,
                'status' => 'published',
                'is_active' => true,
            ],
            [
                'title' => 'Politique de remboursement',
                'slug' => 'politique-remboursement',
                'type' => 'refund_policy',
                'content' => 'Cette politique commerciale héritée de l’application d’origine ne s’applique pas à LogeFacile. LogeFacile est une plateforme de mise en relation immobilière et ne traite pas les commandes de produits ni les remboursements de livraison.',
                'version' => '2.0.0',
                'published_at' => '2026-12-17 00:00:00',
                'effective_at' => '2026-12-17 00:00:00',
                'audience' => 'all',
                'requires_acceptance' => false,
                'status' => 'archived',
                'is_active' => false,
            ],
        ];

        foreach ($documents as $attributes) {
            $document = LegalDocument::firstOrCreate(
                ['slug' => $attributes['slug']],
                $attributes,
            );

            if ($document->status === 'published' && $document->is_active) {
                LegalDocumentVersion::firstOrCreate(
                    [
                        'legal_document_id' => $document->id,
                        'version' => $document->version,
                    ],
                    [
                        'title' => $document->title,
                        'slug' => $document->slug,
                        'type' => $document->type,
                        'content' => $document->content,
                        'published_at' => $document->published_at,
                        'effective_at' => $document->effective_at ?? $document->published_at,
                        'is_active' => true,
                        'status' => 'published',
                    ],
                );
            }
        }
    }
}
