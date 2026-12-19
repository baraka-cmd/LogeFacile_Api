# Phase 0 — Baseline et périmètre de l'audit administratif API

**État :** audit documentaire approfondi en cours — non accepté.  
**Règle :** aucune modification du code applicatif, aucune migration exécutée, aucun merge dans main pendant la Phase 0.

## Références vérifiées

- Dépôt : https://github.com/baraka-cmd/LogeFacile_Api
- Branche par défaut : `logefacile-phase-1` — `d6208a4280de92b7bf90c37e5a521833e195f344`.
- `main` : `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.
- Release historique : `release/logefacile-api-complete-2026-12-18` — `17fd311f41f44a1c790db515a5d834dbf5336149`.
- Branche d'audit : `audit/admin-phase-0`, créée depuis le SHA main ci-dessus.

## Comparaisons Git complémentaires

| Branche comparée à main | Avance | Retard | Diff observé / décision |
|---|---:|---:|---|
| `logefacile-phase-1` | 1 | 1 | Divergence d'un commit de chaque côté ; réconciliation nécessaire |
| `release/logefacile-api-complete-2026-12-18` | 1 | 18 | Divergente ; contient un document de cadrage non présent sur main |
| `integration/api-owner-listings-reconcile-2026-12-18` | 0 | 2 | En retard ; ne pas utiliser sans mise à jour |
| `integration/logefacile-api-final-2026-12-17` | 0 | 58 | En retard |
| `feat/admin-navigation-phase-2` | 3 | 1 | Modifie `AdminAccessController` et les tests de gouvernance ; PR non ouverte lors de l'audit |
| `feature/admin-access-phase-3` | 1 | 1 selon comparaison main | PR #29 : 11 fichiers modifiés (+467/-90), catalogue central et refonte des middlewares ; CI PHPUnit en échec |
| `docs/admin-functional-organization-2026-12-19` | 2 | 1 | Documentation seulement ; PR #25 ouverte |

Le commit spécifique à `logefacile-phase-1` comprend la réconciliation des filtres et du résumé des annonces propriétaire ; le commit propre à `main` comprend notamment les flux de conversations et ajustements du cycle des visites. Aucun merge automatique n'est justifié.

La branche `feat/admin-navigation-phase-2` ajoute dans `MANAGEABLE_PERMISSIONS` les permissions `admin.listings.view/manage` et `admin.banners.view/manage` et un test ciblé. Ces corrections ne sont pas présentes dans le SHA main audité ici.

La branche `feature/admin-access-phase-3` ajoute un catalogue central `AdminPermissionCatalog`, adapte les middlewares, le seeder et les contrôleurs. Sa CI sur le SHA `f161b56...` a échoué : ParseError dans `app/Support/AdminPermissionCatalog.php:3`, 8 tests échoués, 163 réussis ; le job migrations MariaDB 10.4 est réussi. Elle ne peut pas être intégrée en l'état.

## Protection Git

Les objets branches API consultés indiquent `protected:false` pour les branches visibles, y compris main. La lecture détaillée de l'endpoint de protection a retourné 403 (permissions de l'intégration insuffisantes) ; les règles fines ne peuvent donc pas être vérifiées. L'état local, working tree, commits non poussés et bases locales ne sont pas accessibles depuis cette lecture GitHub distante.

## Cartographie initiale

- Routes admin sous `v1/admin`, middlewares `auth:sanctum`, `user.active`, `admin.panel`.
- Dashboard : `AdminDashboardController` → `AdminDashboardService` → `AdminDashboardResource`.
- Annonces : `AdminListingController` et `AdminListingService`.
- Gouvernance : `AdminAccessController`, `CheckAdminPanelAccess`, `CheckAdminPermission`.
- Visites : `VisitController`, `VisitService`, `Visit`, `VisitStatusHistory`.
- Support : `SupportTicket`, `TicketMessage`, routes utilisateur sans inbox admin identifiée.
- KYC : contrôleur et services vendeur historiques.

## Limites de la baseline

La référence main sert à documenter ce qui est observé ; elle n'est pas déclarée baseline consolidée définitive. Les différences entre main, phase-1, release et branches de navigation/admin doivent être arbitrées avant l'implémentation.

Aucun merge, aucune migration et aucun changement applicatif n'ont été effectués dans cette branche d'audit.
