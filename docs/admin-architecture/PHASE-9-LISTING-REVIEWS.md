# Phase 9 — Supervision et modération des avis immobiliers

## Périmètre

Le module administratif repose exclusivement sur `ListingReview` et `ListingReviewReport`. Le contrôleur `AdminListingReviewController` et les services dédiés n'utilisent pas le moteur commercial `Review` / `AdminReviewController`.

## Modèle métier

- Un avis appartient à un locataire (`tenant_id`) et à une annonce (`listing_id`).
- `owner_id` conserve le propriétaire associé au moment où l'avis est créé. Un transfert ultérieur de l'annonce ne transfère pas la réputation historique.
- Les réponses du propriétaire restent liées à l'avis concerné et leurs révisions sont conservées.
- Les photos restent liées à l'avis. Les réponses API administratives fournissent les URLs gérées par le stockage existant ; les chemins de stockage ne sont pas exposés.
- Un avis peut recevoir plusieurs signalements. Le nombre d'avis et le nombre de signalements sont agrégés séparément.

## Cycle de vie

### Publication de l'avis

Les états utilisés par le workflow de modération sont `published` et `hidden`. Masquer un avis ne supprime ni le commentaire ni ses médias ni son historique. Un avis négatif n'est pas masqué automatiquement.

### Signalement

Les états du signalement sont `open`, `under_review`, `resolved`, `dismissed` et `escalated`. Ils sont indépendants du statut de publication de l'avis.

### Décisions

- `hide` : masque l'avis et clôt les signalements actifs associés.
- `keep_published` : conserve l'avis publié et clôt les signalements actifs.
- `restore` : rétablit un avis précédemment masqué.
- Le traitement d'un signalement peut également commencer un examen, être rejeté ou être escaladé.

Chaque décision exige un code de motif et une note administrative. Les transitions invalides ou répétées sont rejetées explicitement. Les opérations sensibles verrouillent les enregistrements dans une transaction.

## Historique

La table `listing_review_moderation_events` conserve les événements avec l'avis, le signalement éventuel, l'agent, l'action, les anciens et nouveaux statuts, le motif, la note et la date. Les événements précédents ne sont pas écrasés lors d'un rétablissement.

## API administrative

Préfixe : `/api/v1/admin`

| Méthode | Route | Usage |
|---|---|---|
| GET | `/listing-reviews` | Liste générale, recherche, filtres, pagination et statistiques |
| GET | `/listing-reviews/{review}` | Détail d'un avis |
| GET | `/listing-reviews/{review}/history` | Historique de modération |
| GET | `/listing-reviews/{review}/reports` | Signalements associés |
| PATCH | `/listing-reviews/{review}/moderation` | Masquer, maintenir ou rétablir |
| GET | `/listing-review-reports` | File des signalements |
| GET | `/listing-review-reports/{report}` | Détail d'un signalement |
| POST/PATCH | `/listing-review-reports/{report}/resolve` | Traiter un signalement |

Les filtres sont validés côté Laravel et exécutés en SQL. Les statistiques ne joignent pas les lignes d'avis aux lignes de signalements d'une manière qui multiplierait artificiellement les avis.

## Autorisations

Les permissions sont ajoutées au catalogue administratif existant : `admin.listing_reviews.view`, `view_details`, `view_reports`, `view_history`, `moderate`, `hide` et `restore` sous le préfixe `admin.listing_reviews`. Les Policies vérifient l'accès à chaque avis et signalement.

Les coordonnées personnelles ne sont pas incluses dans les ressources de modération courantes.

## Flutter

Le module existant `features/admin/reviews` est réutilisé. Il fournit :
- la liste générale et la file des signalements ;
- les filtres, la recherche et la pagination ;
- le détail avec locataire, annonce, propriétaire historique, médias, réponse, signalements et historique ;
- les dialogues de décision avec motif et justification ;
- l'accès à la fiche administrative de l'annonce.

Les écrans commerciaux historiques ne sont pas réutilisés comme interfaces immobilières.

## Validation

Les scénarios de tests couvrent la consultation, les filtres, les permissions, le masquage, le rétablissement, les transitions répétées, l'historique, les signalements multiples, l'isolation des avis par annonce et la conservation de la réputation lors d'un transfert de propriétaire.
