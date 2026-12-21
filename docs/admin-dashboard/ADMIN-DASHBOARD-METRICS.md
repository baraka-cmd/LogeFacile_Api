# Tableau de bord administrateur LogeFacile

## Contrat

`GET /api/v1/admin/dashboard` retourne le contrat consommé par `LogeFacileAdminDashboardScreen`. Les filtres acceptés sont `period=today|7d|30d|90d|12m|custom`, `from`, `to`, `activity_page` et `activity_per_page`. Une période personnalisée est limitée à 366 jours, ordonnée et ne peut pas finir dans le futur. Le fuseau est `config('app.timezone')` (actuellement `UTC`) ; le client ne peut pas le remplacer.

Les bornes sont début inclusif et fin exclusive. Pour `custom`, `to` est interprété comme la journée civile complète dans le fuseau configuré. Les totaux de parc et d'état sont des instantanés actuels ; les séries représentent les événements créés ou publiés dans la période.

## Indicateurs

| Clé | Source et règle |
| --- | --- |
| `total_utilisateurs` | Tous les utilisateurs enregistrés (inclut comptes inactifs). |
| `total_proprietaires` | Utilisateurs ayant un rôle `owner` ou `seller`. |
| `total_locataires` | Utilisateurs ayant un rôle `tenant` ou `client`. |
| `total_annonces` | Annonces non supprimées logiquement, tous statuts. |
| `annonces_publiees` | `status=published` et modération `normal`, `compliant` ou `reinstated`, conformément au scope métier `published`. |
| `logements_disponibles` | Annonces publiées avec `availability_status=available`. |
| `logements_loues` | Annonces avec `availability_status=rented`, quel que soit leur statut de publication. |
| `annonces_retirees` | `moderation_status=removed`, distinct de l'archivage logique. |
| `annonces_brouillons` | `status=draft`. |
| `annonces_en_attente_moderation` | `moderation_status=pending` ou `under_review`. |
| `annonces_signalees` | Nombre distinct d'annonces liées à au moins un signalement `open` ou `in_review`. |
| `owners_pending_verification` | Comptes propriétaires dont le dossier le plus récent est `submitted`, `under_review`, `correction_required` ou `resubmitted`. |
| `owners_verified` | Comptes propriétaires dont le dossier le plus récent est `approved` avec identité et autorité `verified`, comme l’exige la visibilité publique des annonces. |
| `visits.*` | Comptes directs par chacun des statuts `Visit::STATUSES`. `disputed` compte les visites distinctes dont un litige est encore actif. `created` est limité à la période. |
| `reviews.publies` | Avis immobilier au statut `published`. |
| `reviews.signalements_ouverts` | Signalements d’avis `open`, `under_review` ou `escalated`. |
| `support.ouverts` | Tickets `open`, `pending` ou `reopened`. |
| `support.urgents` | Tickets ouverts ci-dessus dont `priority=urgent`. |

Les indicateurs historiques de disponibilité, la date de publication des avis, l’historique des changements de priorité des tickets et la boîte de traitement des notifications administratives sont absents du schéma. Ils sont renvoyés dans `unavailable_metrics` au lieu d’être affichés comme zéro.

## Graphiques et activité

Les séries sont agrégées par date de l’événement : inscriptions, annonces publiées, visites créées, avis créés, signalements d’avis et tickets créés. Les répartitions de logements utilisent les annonces actuellement publiées et disponibles, par quartier et type. Les statuts de visite sont regroupés sans supprimer les états secondaires.

L’activité récente est composée des inscriptions, publications, signalements d’annonce, litiges de visite, signalements d’avis et décisions de vérification. Chaque événement ne contient qu’un identifiant, un libellé générique, une date et une cible typée. L’historique de priorité des tickets n’est pas conservé : le dashboard n’invente donc pas un événement « ticket urgent créé » depuis la priorité actuelle. Le Mobile ouvre chaque cible via son écran protégé ; Laravel doit encore autoriser la lecture de la ressource. Les résultats sont triés par date décroissante et paginés (maximum 50 par page).

## Autorisations et performance

Le middleware `admin.panel` protège la route et exige `admin.dashboard.view` ou `admin.reports.view` (ou le rôle administrateur). Le service calcule les sections permises depuis les permissions réelles : `admin.users.view`, `admin.listings.view`, `admin.visits.view`, `admin.listing_reviews.view`, `admin.support.view` et `admin.owners.verification.view`. Une section non autorisée est omise et n’est pas incluse dans l’activité.

La route est limitée à 30 appels par minute. Les graphiques sont agrégés en SQL. Aucun cache dashboard n’est ajouté, afin d’éviter de servir des chiffres administratifs périmés pendant cette première intégration.
