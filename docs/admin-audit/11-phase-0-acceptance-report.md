# Rapport d'acceptation — Phase 0 API

**Verdict : NON ACCEPTÉE / BLOQUÉE.** Les tests CI API sont verts sur la branche d'audit, mais la baseline et les scénarios de sécurité spécifiques ne sont pas encore acceptés.

## 1. Références

- Dépôt : `baraka-cmd/LogeFacile_Api`
- Référence de lecture : `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`
- Branche de documentation : `audit/admin-phase-0`
- PR documentaire : #26 (brouillon).
- Branche Phase 3 candidate : `feature/admin-access-phase-3`, SHA `f161b56dc38a881eaa086b2c6bc59c3ea6923026`.

## 2. Validation CI API

Sur le SHA de branche d'audit `276e0c0147b31e3a3eecb794d27ed4b536da86e3` :
- Laravel quality checks, run 50478269992 : job PHPUnit `php artisan test` réussi et job migrations/seeders MariaDB 10.4 réussi.
- Owner listings API quality, run 50478269942 : tests de régression annonces propriétaire réussis.

Ces jobs utilisent des bases CI isolées. Aucun accès à une base locale ou de production n'a été effectué.

## 3. Résultats

| Critère | État | Réserve |
|---|---|---|
| Références Git | Partiel | état local/working tree non accessible |
| Divergence main / phase-1 / release | Confirmée | baseline consolidée non choisie |
| Routes admin | Inventaire statique détaillé | 277 déclarations source ; comparer à route:list runtime |
| Contrôleurs et services | Cartographie détaillée | revue de chaque réponse/contrat et autorisation à compléter |
| Modèles et migrations | Inventaire de 112 migrations | CI migrations + seeders MariaDB 10.4 réussi ; schéma déployé inconnu |
| Permissions | Écarts et correctifs candidats documentés | tests de matrice par rôle encore requis |
| Tests Laravel | CI réussie | scénarios BOLA/IDOR et matrice permissions à compléter |
| Visites admin | Absentes des routes observées | API de supervision non implémentée |
| Support admin | Inbox absente des routes observées | endpoints admin non implémentés |
| KYC propriétaire | Héritage Seller confirmé | décision modèle à approuver |
| Phase 3 accès | catalogue central candidat identifié | aucun CI sur la branche Phase 3 |
| Sécurité dynamique | Non acceptée | scénarios ciblés non exécutés |

## 4. Risques prioritaires

- Sur main, `AdminListingController::moderate()` exige `isAdmin()` malgré la permission middleware `admin.listings.manage`.
- Sur main, `MANAGEABLE_PERMISSIONS` omet `admin.listings.view/manage` et `admin.banners.view/manage`. La Phase 2 corrige ces omissions ; Phase 3 centralise davantage le catalogue.
- Phase 3 rend assignables plusieurs permissions marquées `critical`, notamment `admin.kyc.view_sensitive`, `admin.reports.financial` et `admin.audit.export`. Une décision explicite est nécessaire.
- Les domaines visites et support n'ont pas de routes administratives dédiées.

## 5. Conditions de levée

1. Choisir la baseline API après revue des commits propres à `main`, `logefacile-phase-1`, Phase 2 et Phase 3.
2. Réconcilier la branche Phase 3 sur cette baseline sans écraser les changements de visites/conversations.
3. Exécuter les tests PHPUnit, migrations MariaDB et seeders sur le SHA réconcilié.
4. Ajouter/exécuter les tests d'autorisation, BOLA/IDOR et permissions critiques.
5. Vérifier la matrice API–Flutter et les décisions KYC, visites, support et legacy.
6. Produire un rapport commun API + Flutter avec les blocages levés.

## 6. Décision Git

La Phase 0 interdit tout merge dans `main` pendant cette phase. Cette PR documentaire reste en brouillon ; aucune fusion n'est autorisée à ce stade.
