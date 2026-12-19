# Rapport d'acceptation — Phase 0 API

**Verdict : NON ACCEPTÉE / BLOQUÉE.** Les tests CI API de la référence main sont verts, mais la branche de refonte Phase 3 échoue aux tests PHPUnit.

## 1. Références

- Dépôt : `baraka-cmd/LogeFacile_Api`
- Référence de lecture : `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`
- Branche de documentation : `audit/admin-phase-0`
- PR documentaire : #26 (brouillon).
- Branche Phase 3 candidate : `feature/admin-access-phase-3`, SHA `f161b56dc38a881eaa086b2c6bc59c3ea6923026`, PR #29.

## 2. Validation CI de la référence main

Sur le SHA d'audit `56ac2a41a14c4314d51a3eeb77123a4940d2d1a3` :
- Laravel quality checks, run 50478585104 : tests PHPUnit réussis et migrations + seeders MariaDB 10.4 réussis.
- Owner listings API quality, run 50478585218 : tests de régression annonces propriétaire réussis.

## 3. Validation de la branche Phase 3

Sur le SHA `f161b56dc38a881eaa086b2c6bc59c3ea6923026` :
- Run 50478618122 : migrations + seeders MariaDB 10.4 réussis.
- Job PHPUnit échoué : 8 tests échoués, 163 réussis, 1073 assertions.
- Cause principale : ParseError dans `app/Support/AdminPermissionCatalog.php:3`, namespace PHP invalide.
- Échec additionnel : contrainte unique `roles.name` lors de la création de `admin_staff` dans `AdminLogeFacileTest`.
- Owner listings API quality, run 50478618132 : réussi.

## 4. Résultats

| Critère | État | Réserve |
|---|---|---|
| Références Git | Partiel | état local/working tree non accessible |
| Divergence main / phase-1 / release | Confirmée | baseline consolidée non choisie |
| Routes admin | Inventaire statique détaillé | 277 déclarations source ; comparer à route:list runtime |
| Contrôleurs et services | Cartographie détaillée | revue des réponses/contrats et autorisations à compléter |
| Modèles et migrations | Inventaire de 112 migrations | CI MariaDB main et Phase 3 migrations réussies ; schéma déployé inconnu |
| Permissions main | Écarts documentés | tests de matrice par rôle requis |
| Permissions Phase 3 | Catalogue central candidat | tests PHPUnit échoués |
| Tests Laravel main | CI réussie | scénarios BOLA/IDOR spécifiques à compléter |
| Visites admin | Absentes des routes observées | API de supervision non implémentée |
| Support admin | Inbox absente des routes observées | endpoints admin non implémentés |
| KYC propriétaire | Héritage Seller confirmé | décision modèle à approuver |
| Sécurité dynamique | Non acceptée | scénarios ciblés non exécutés |

## 5. Risques prioritaires

- Sur main, `AdminListingController::moderate()` exige `isAdmin()` malgré la permission middleware `admin.listings.manage`.
- Sur main, `MANAGEABLE_PERMISSIONS` omet `admin.listings.view/manage` et `admin.banners.view/manage`. La Phase 2 corrige ces omissions ; Phase 3 centralise davantage le catalogue mais son CI échoue.
- Phase 3 contient un ParseError PHP bloquant et un test qui échoue sur doublon de rôle.
- Phase 3 rend assignables plusieurs permissions marquées `critical`, notamment `admin.kyc.view_sensitive`, `admin.reports.financial` et `admin.audit.export`. Décision explicite nécessaire.
- Les domaines visites et support n'ont pas de routes administratives dédiées.

## 6. Conditions de levée

1. Choisir la baseline API après revue des commits propres à main, phase-1, Phase 2 et Phase 3.
2. Réconcilier Phase 3 sur cette baseline sans écraser les changements de visites/conversations.
3. Corriger le ParseError et l'isolation du test de rôle.
4. Obtenir une CI PHPUnit et MariaDB entièrement verte sur le SHA réconcilié.
5. Ajouter/exécuter les tests d'autorisation, BOLA/IDOR et permissions critiques.
6. Vérifier la matrice API–Flutter et les décisions KYC, visites, support et legacy.
7. Produire un rapport commun API + Flutter avec les blocages levés.

## 7. Décision Git

Aucun merge dans main pendant la Phase 0. La PR documentaire reste en brouillon ; la PR Phase 3 ne doit pas être fusionnée tant que la CI PHPUnit échoue.
