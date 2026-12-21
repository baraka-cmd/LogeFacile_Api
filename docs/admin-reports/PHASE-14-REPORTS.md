# Phase 14 — Rapports immobiliers

## Inventaire et architecture

Le point d’entrée métier est `GET /api/v1/admin/reports/properties` avec `report=overview|users|listings|visits|reviews|support`. Le contrôleur valide les filtres et délègue les calculs à `AdminPropertyReportService`. Les données restent calculées depuis les tables métier existantes. Les anciens endpoints SHOPPRO `reports/sellers`, `reports/products`, `reports/customers` et `reports/operations` restent derrière `legacy.commerce_enabled`; ils ne sont pas la source des rapports LogeFacile.

Flutter consomme ce point d’entrée dans `AdminRealEstateReportApi` et affiche les cinq domaines, les filtres de période, la granularité, les graphiques, les définitions, les limites et la pagination renvoyées par Laravel. L’export disponible est un CSV authentifié à `GET /api/v1/admin/reports/properties/export?report=...&format=csv`, protégé par `admin.reports.export` et marqué privé/non-cacheable.

## Définitions et sources

| Rapport | Mesure | Source / date de référence | Limite connue |
| --- | --- | --- | --- |
| Utilisateurs | Inscriptions totales, par rôles locataire/propriétaire; comptes autorisés; événements de suspension/réactivation | `users.created_at`, relation `roles`, `admin_logs.created_at` | Les populations de rôle peuvent se chevaucher. L’activité réelle utilisateur n’est pas journalisée de façon complète. Les transitions antérieures aux journaux admin ne sont pas reconstituables. |
| Annonces | Créations, état publié actuel, disponibilité actuelle, logements loués, retraits administratifs, répartition par quartier/type | `annonces.created_at`, état courant, `listing_moderation_events.created_at` | Les republications et dépublications volontaires historiques ne sont pas toutes journalisées; elles sont signalées indisponibles et ne sont pas déduites de l’état courant. |
| Visites | Demandes créées; transitions confirmées/terminées/annulées/expirées/refusées/non-présentation; contestations et états courants | `visits.created_at`, `visit_status_histories.created_at`, `visit_disputes` | Une non-présentation déclarée reste distincte d’une contestation confirmée; aucune sanction n’est déduite. |
| Avis | Avis créés/publiés/masqués, moyenne et distribution des notes publiées, signalements, réponses des propriétaires | `listing_reviews`, `listing_review_reports`, `listing_review_responses` | Les calculs excluent les avis non publiés de la réputation. |
| Assistance | Tickets créés/résolus pendant période, état/priorité/catégorie, délais de première réponse et résolution | `support_tickets`, premiers `ticket_messages` admin | Tickets sans première réponse ou date de résolution sont exclus des moyennes de délai. |

Les séries comptent les créations dans la période sélectionnée et sont regroupées par jour, semaine ou mois. Les comparaisons utilisent une fenêtre précédente de durée identique; lorsqu’il n’y a pas de valeur antérieure, `change_percent` est `null`, jamais arbitrairement 100 %.

## Filtres, sécurité et contrat

Filtres communs validés : `period`, `from`, `to`, `timezone`, `group_by`, `page`, `per_page`. Les filtres de domaine acceptés couvrent rôle/statut, type/quartier/disponibilité/modération, statut/annonce de visite, note/statut d’avis et priorité/catégorie/statut de ticket. `per_page` est plafonné à 100. Aucun nom de colonne de tri n’est contrôlé par le client.

La lecture exige `admin.reports.view` ou la permission de lecture du domaine concerné (`admin.users.view`, `admin.listings.view`, `admin.visits.view`, `admin.listing_reviews.view`, `admin.support.view`). L’export requiert distinctement `admin.reports.export`. Les tableaux n’incluent ni e-mail, téléphone, contenu de ticket, message, ni texte d’avis. Les valeurs CSV commençant par un préfixe de formule sont neutralisées.

Chaque réponse inclut les agrégats serveur, une série, des répartitions, une pagination pour les lignes, les définitions, les limites et les métadonnées de période/fuseau/génération. L’API ne propose actuellement que CSV; Flutter ne présente donc plus d’options Excel/PDF non implémentées. Aucun cache ou job d’agrégation n’est ajouté sans mesure de charge justifiant leur coût.

## Validation

Les tests `AdminPropertyReportsTest` vérifient le contrat des cinq domaines, les validations de période/granularité, les permissions lecture/export et le format CSV. Les contrôles de calcul sur jeux de données métier dédiés et les mesures de performance sur une base représentative restent à étendre avant une mise en production à grande échelle.
