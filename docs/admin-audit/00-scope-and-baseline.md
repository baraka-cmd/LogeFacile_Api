# Phase 0 — Baseline et périmètre de l'audit administratif API

**État :** audit documentaire approfondi en cours — non accepté.  
**Règle :** aucune modification du code applicatif, aucune migration exécutée, aucun merge dans main pendant la Phase 0.

## Références Git courantes

- Dépôt : https://github.com/baraka-cmd/LogeFacile_Api
- Branche par défaut `logefacile-phase-1` : `63a1d1ff82defceffa1d3a571362df520b73b031`.
- `main` : `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.
- Release historique : `release/logefacile-api-complete-2026-12-18` — `17fd311f41f44a1c790db515a5d834dbf5336149`.
- Branche d'audit : `audit/admin-phase-0`.

## Comparaisons Git courantes

| Branche comparée | Base | Avance | Retard | Diff / statut |
|---|---|---:|---:|---|
| `logefacile-phase-1` | main | 4 | 1 | diverge ; documentation fonctionnelle ajoutée, commit spécifique de chaque côté |
| `release/logefacile-api-complete-2026-12-18` | main | 1 | 18 | diverge ; ne pas fusionner aveuglément |
| `feat/admin-navigation-phase-2` | phase-1 | 5 | 3 | PR #27 vers phase-1, 4 fichiers (+90/-2), CI verte |
| `feature/admin-access-phase-3` | phase-1 | 12 | 3 | PR #29 vers main, 11 fichiers (+467/-90), PHPUnit rouge |
| `docs/admin-functional-organization-2026-12-19` | main | 2 | 1 | PR #25 documentaire |

La branche par défaut `logefacile-phase-1` a avancé depuis l'audit initial, jusqu'au SHA `63a1d1...`. Le SHA initial `d6208a...` ne doit plus être utilisé comme base courante.

## Comparaison des étapes administratives

### Phase 2 API

La branche `feat/admin-navigation-phase-2` ajoute les permissions annonces/bannières et `admin.legal.approve`. Sa CI sur le SHA `d61eb7b...` est verte (Laravel, intégration, profil, recherche, catalogue et annonces propriétaire). Elle ne corrige toutefois pas le contrôle `isAdmin()` restant dans `AdminListingController::moderate()`. Détails : `13-admin-navigation-phase-2-review.md`.

### Phase 3 API

La branche `feature/admin-access-phase-3` centralise les permissions dans `AdminPermissionCatalog`, adapte middleware, seeder et contrôleurs. Sa CI sur `f161b56...` a échoué : ParseError dans `app/Support/AdminPermissionCatalog.php:3`, 8 tests échoués et 163 réussis ; migrations MariaDB 10.4 réussies. Détails : `12-admin-access-phase-3-review.md`.

### Branches de navigation

La Phase 2 est 5 commits en avance et 3 en retard par rapport à la branche par défaut actuelle. La Phase 3 est 12 commits en avance et 3 en retard par rapport à cette même base. Elles doivent être réconciliées explicitement ; ne pas fusionner leurs historiques indépendamment.

## Protection Git

Les objets branches consultés indiquent `protected:false` pour main et les branches visibles. La lecture détaillée de l'endpoint de protection a retourné 403 ; les règles fines ne sont pas accessibles. Il faut activer des protections de branche avant la livraison finale.

## Cartographie initiale

- Routes admin sous `v1/admin`, middlewares `auth:sanctum`, `user.active`, `admin.panel`.
- Dashboard : `AdminDashboardController` → `AdminDashboardService` → `AdminDashboardResource`.
- Annonces : `AdminListingController` et `AdminListingService`.
- Gouvernance : `AdminAccessController`, `CheckAdminPanelAccess`, `CheckAdminPermission`.
- Visites : `VisitController`, `VisitService`, `Visit`, `VisitStatusHistory`.
- Support : `SupportTicket`, `TicketMessage`, routes utilisateur sans inbox admin identifiée.
- KYC : contrôleur et services vendeur historiques.

## Limites de la baseline

Main et la branche par défaut sont divergentes. La référence main sert à documenter le code observé, mais la branche par défaut contient des commits non présents sur main. Il faut choisir explicitement la base cible avant toute intégration.

Aucun merge, aucune migration et aucun changement applicatif n'ont été effectués dans cette branche d'audit.
