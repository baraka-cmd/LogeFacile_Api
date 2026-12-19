# Phase 14 — Reporting immobilier LogeFacile

## Architecture retenue

Le reporting immobilier réutilise le point d'entrée administratif `AdminReportController`, le catalogue central `config/admin_permissions.php`, le middleware `admin.panel` et les modèles métier existants. Les routes commerciales historiques restent conditionnées par `legacy.commerce_enabled`; elles ne sont pas utilisées par les nouveaux rapports.

Le service `App\\Services\\Admin\\AdminReportService` est une couche d'agrégation, pas un nouveau sous-système métier. Il ne modifie aucun statut et ne déclenche aucune opération métier.

## Endpoints

Tous les endpoints sont protégés par `auth:sanctum`, `user.active` et `admin.panel`.

| Endpoint | Permission |
|---|---|
| `GET /api/v1/admin/reports/overview` | `admin.dashboard.view` |
| `GET /api/v1/admin/reports/users` | `admin.users.view` |
| `GET /api/v1/admin/reports/listings` | `admin.listings.view` |
| `GET /api/v1/admin/reports/visits` | `admin.visits.view` |
| `GET /api/v1/admin/reports/reviews` | `admin.listing_reviews.view` |
| `GET /api/v1/admin/reports/support` | `admin.support.view` |
| `GET /api/v1/admin/reports/{domain}/export` | `admin.reports.export` **et** permission de lecture du domaine |

Un droit d'export ne remplace pas le droit de lire le domaine concerné. Le contrôleur vérifie les deux. Les exports disponibles sont CSV, XLSX et PDF.

## Filtres communs

- `period`: `7d`, `30d`, `90d`, `12m` ou `custom`.
- `from` et `to`: dates ISO `Y-m-d`, requises pour `custom`.
- `timezone`: identifiant IANA validé.
- `group_by`: `day`, `week` ou `month`.

La date de début est incluse et la date de fin est exclusive. Les bornes locales sont converties en UTC avant les requêtes. Les périodes personnalisées sont limitées à 366 jours et ne peuvent pas se terminer dans le futur.

Filtres de domaine acceptés : rôle utilisateur, quartier/type/disponibilité/modération d'annonce, statut et identifiant d'annonce pour les visites, note/statut/annonce pour les avis, priorité/catégorie/statut pour l'assistance. Les valeurs sont validées côté serveur.

## Sources et définitions

| Domaine | Sources | Définitions |
|---|---|---|
| Utilisateurs | `users`, `roles` | Inscriptions selon `created_at`; populations propriétaires/locataires selon les rôles canoniques `owner` et `tenant`. Les deux populations peuvent se chevaucher. |
| Annonces | `annonces` | Créations selon `created_at`; publications selon `published_at`; disponibilité et modération courantes présentées comme instantanés. |
| Visites | `visits`, `visit_status_histories` | Demandes selon `visits.created_at`; confirmations, fins, annulations, refus, expirations et déclarations de non-présentation selon les transitions historiques. La première action du propriétaire et son délai sont calculés sur les transitions attribuées au propriétaire, postérieures à la demande et antérieures à la fin exclusive de la période. |
| Avis | `listing_reviews`, `listing_review_reports`, `listing_review_responses` | Moyenne publique sur les avis actuellement publiés; signalements comptés séparément des avis; délai basé sur la réponse propriétaire enregistrée. |
| Support | `support_tickets`, `ticket_messages` | Première réponse humaine à partir du premier message `sender_type=admin`, non supprimé et postérieur à la création du ticket; les messages système et les messages supprimés sont exclus. Délais en minutes calendaires. |

## Limites de données explicites

Les rapports n'inventent pas les événements historiques qui ne sont pas conservés. Le champ `published_at` est présenté comme un horodatage de publication disponible, pas comme un journal exhaustif des republications. Les résolutions support sont présentées à partir du `resolved_at` encore conservé, pas comme un décompte exhaustif des transitions.

- Les suspensions et réactivations historiques de comptes ne sont pas calculables avec fiabilité à partir du seul statut courant.
- Les transitions historiques de retrait volontaire, d'archivage et de modération d'annonces ne sont pas toutes disponibles.
- L'historique complet de disponibilité des logements n'est pas disponible.
- Le modèle de visite n'a pas de workflow de contestation distinct; `no_show` est une déclaration, pas une confirmation contradictoire.
- La date de publication historique des avis n'est pas conservée séparément de leur création.
- Les tickets ne conservent pas l'historique complet des résolutions et réouvertures. `resolved_at` ne suffit pas à reconstruire tous les délais finaux.
- Aucun calendrier d'heures ouvrables n'est défini; les délais du support sont calendaires.

Ces limites sont retournées dans `unavailable_metrics`, au lieu de produire des zéros qui prétendraient décrire des événements inconnus.

## Format de réponse

Les rapports renvoient `domain`, `period`, `generated_at`, `summary`, `comparison`, `rows`, `series`, `breakdown`, `definitions` et `unavailable_metrics`. `rows` est une pagination serveur (`data`, `current_page`, `last_page`, `per_page`, `total`) et ne contient que les champs nécessaires à la lecture du rapport. La comparaison reprend une durée identique immédiatement précédente et ne compare que les métriques d’événements ; si la période précédente vaut zéro, `change_percent` est `null` plutôt qu’un pourcentage artificiel. Les séries contiennent des périodes sans événement avec la valeur zéro. Les indicateurs d'état courants sont distincts des événements produits pendant la période.

## Indexation ciblée

Après inventaire des index existants, une migration ajoute des index ciblés sur les dates de création/publication, les transitions de visite, les signalements, les dates de résolution et les messages humains de support. Les index existants sur les avis, le catalogue public, les visites actives et les tickets sont conservés ; aucun doublon d’index avis n’est ajouté. Les plans `EXPLAIN` et temps de réponse doivent encore être mesurés sur une copie représentative de la base de production avant de décider d’un cache ou d’agrégats matérialisés.

## Exports

Les exports contiennent les agrégats, comparaisons de périodes, séries, répartitions, définitions et limites du rapport. Ils n'exportent pas les contenus de tickets, coordonnées personnelles ou identifiants de comptes. Les valeurs textuelles susceptibles d'être interprétées comme des formules de tableur sont neutralisées avant CSV/XLSX. Les routes d'export exigent la permission d'export et la permission de lecture du domaine.

## Flutter

L'écran `AdminRealEstateReportsScreen` remplace le parcours principal des rapports marketplace. Il utilise le client HTTP `AdminRealEstateReportApi`, affiche les six vues, les périodes prédéfinies/personnalisées, la granularité, les filtres de domaine, les graphiques et les limites explicites. Les fichiers CSV/XLSX/PDF sont récupérés par l'API authentifiée et ouverts depuis le stockage temporaire de l'appareil.

## Validation

Les tests `AdminRealEstateReportsTest` couvrent les agrégations utilisateurs/annonces, la séparation demandes/transitions de visite, les avis immobiliers et réponses propriétaires, les premières réponses humaines de support, les permissions de domaine et les exports CSV. Les contrôles CI doivent être exécutés sur la Pull Request avant toute fusion.
