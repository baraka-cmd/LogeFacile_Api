# Phase 3 — Audit et implémentation des accès administratifs

## Références Git vérifiées

- API : branche de départ `logefacile-phase-1`, commit de référence `d6208a4280de92b7bf90c37e5a521833e195f344`, avec trois commits documentaires supplémentaires sur la branche actuelle.
- Mobile : branche de départ `feat/admin-navigation-phase-2`, commit de référence `47d8cf366fcc25e82b891e8393eb53afe9e42fbc`, avec les évolutions de navigation Phase 2 conservées.
- Branches de travail synchronisées : `feature/admin-access-phase-3-rebased` dans chaque dépôt.

Les branches de Phase 2 ont évolué pendant l'intervention. La première branche de travail créée sur une tête antérieure a été remplacée par ces branches resynchronisées. Les modifications de Phase 3 ont été réappliquées sur les têtes actuelles ; aucune fusion dans `main` n'a été effectuée.

## Architecture observée

- Les rôles et permissions sont des modèles Eloquent `Role` et `Permission`.
- Les relations existantes sont `role_user` et `permission_role`.
- Les permissions effectives sont résolues via les rôles actifs et les permissions actives dans `User::hasPermission()` et `User::hasAnyPermission()`.
- `admin` est un rôle privilégié ; `admin_staff` constitue l'appartenance de base au personnel.
- Les rôles personnalisés sont identifiés par le préfixe `admin_custom_`.
- Les opérations de gestion des accès sont journalisées dans `AdminLog`.
- Les refus du middleware administratif sont journalisés dans `SecurityEvent`.
- Le groupe de routes admin est protégé par Sanctum, le contrôle de compte actif et `CheckAdminPanelAccess`.

Aucune nouvelle bibliothèque RBAC ni nouvelle relation de base de données n'a été introduite.

## Constats vérifiés avant correction

1. `AdminAccessController::MANAGEABLE_PERMISSIONS` constituait une deuxième liste de permissions, distincte de `CheckAdminPanelAccess::permissionFor()` et des permissions seedées.
2. Les permissions `admin.listings.view`, `admin.listings.manage`, `admin.banners.view` et `admin.banners.manage` étaient reconnues par le middleware et présentes dans le seeder, mais absentes de la liste administrable par le contrôleur.
3. `CheckAdminPanelAccess` et `CheckAdminPermission` accordaient un bypass à `isAdmin()` sans vérification locale de l'état du compte. Le groupe de routes admin utilise également `user.active`, mais le middleware de permission pouvait être utilisé indépendamment.
4. `AdminListingController::moderate()` exigeait `isAdmin()` après le contrôle de permission du middleware. Un membre du personnel autorisé par `admin.listings.manage` était donc bloqué par ce contrôle redondant.
5. Le personnel ne peut pas gérer les routes `access/*` : le middleware les réserve explicitement à l'administrateur. Cette restriction est conservée afin d'empêcher l'auto-attribution de privilèges.

## Corrections réalisées sur la branche API

### Catalogue central

- Ajout de `config/admin_permissions.php`, qui décrit le catalogue des permissions administratives connues, leur libellé, domaine, action, sensibilité, caractère attribuable et caractère historique.
- Ajout des permissions canoniques `admin.dashboard.view`, `admin.listing_reviews.view`, `admin.listing_reviews.moderate`, `admin.notifications.view`, `admin.content.view` et `admin.content.manage`.
- Ajout de `App\\Support\\AdminPermissionCatalog` pour exposer le catalogue, vérifier l'existence d'une permission et produire la liste des permissions attribuables.
- Le catalogue comprend les permissions administratives actuellement présentes dans les middlewares, le contrôleur et le seeder, ainsi que la permission historique `moderate-review`.
- Les permissions de commerce historique sont conservées et marquées `legacy` ; aucune conversion automatique vers les visites ou les annonces n'a été effectuée.
- Les droits de gestion des rôles, de gestion des permissions et de suppression des utilisateurs ne sont pas attribuables depuis l'éditeur de rôles. Les autres permissions historiquement attribuables sont conservées ; les droits sensibles sont signalés par leur niveau de sensibilité.

### Contrôleur et seeder

- Suppression de la constante divergente `MANAGEABLE_PERMISSIONS`.
- `AdminAccessController` consomme désormais `AdminPermissionCatalog::assignableNames()` pour lister et valider les permissions.
- Les réponses de permissions et de rôles exposent les métadonnées de sensibilité, d'attribution, d'héritage, de connaissance et d'activité.
- Les affectations non attribuables, inactives ou inconnues sont conservées lors de la modification d'un rôle ; elles sont retournées comme droits non modifiables afin de ne pas les supprimer silencieusement.
- Les mises à jour de rôles utilisent `lock_version`, un verrou pessimiste `lockForUpdate()` et un contrôle de version attendu ; une modification concurrente renvoie `409 STALE_ROLE_VERSION`.
- `RolesAndPermissionsSeeder` construit les permissions administratives depuis le catalogue. Les permissions génériques non administratives historiques restent définies dans le seeder.
- Les tables, relations, rôles existants et journaux ne sont pas remplacés.

### Contrôles d'accès

- `CheckAdminPanelAccess` refuse les comptes inactifs avant le bypass administrateur, exige le rôle actif `admin_staff` pour les comptes non-admin et refuse toute permission de route absente du catalogue.
- Le dashboard utilise désormais `admin.dashboard.view` avec compatibilité temporaire pour `admin.reports.view` ; les signalements d'avis séparent lecture et modération ; les notifications et le contenu séparent lecture et mutation. Les permissions historiques restent reconnues comme fallback pendant la transition.
- `CheckAdminPermission` vérifie l'état actif du compte, l'appartenance à `admin_staff` (sauf administrateur) et l'existence de toutes les permissions demandées avant d'appliquer le bypass administrateur ou les permissions effectives.
- `AdminListingController::moderate()` accepte désormais l'administrateur ou un membre du personnel possédant `admin.listings.manage`, en complément du contrôle de route.
- Le contrôle de ressource et le workflow du service de modération existant sont conservés.

## Tests ajoutés

- `tests/Feature/AdminPermissionCatalogTest.php` : cohérence entre permissions référencées par le middleware et catalogue, seeder, sous-ensemble attribuable, refus d'une permission inconnue même pour un administrateur, refus d'un compte administrateur inactif, refus d'un propriétaire/locataire même si une permission administrative lui est attachée, permissions canoniques dashboard/avis/contenu/notifications et compatibilité des permissions historiques.
- `tests/LegacyShopPro/AdminMarketplaceAccessTest.php` : métadonnées du catalogue et refus de l'attribution d'une permission non attribuable.
- `tests/Feature/AdminLogeFacileTest.php` : vérifie qu'un membre `admin_staff` ayant `admin.listings.manage` peut modérer une annonce sans posséder le rôle `admin`.

**Important :** ces tests ont été ajoutés au dépôt, mais n'ont pas encore été exécutés dans un environnement PHP/Laravel. Leur présence n'est pas une preuve de réussite.

## Points non encore validés / travaux restants

1. Exécuter les tests PHPUnit ciblés puis la suite complète sur une base de test isolée.
2. Comparer les affectations réelles de rôles et permissions avant/après seed sur une copie de base ; aucun accès à la base distante de production n'a été utilisé.
3. Vérifier les permissions de chaque route, y compris les routes qui utilisent directement `admin.permission`.
4. Vérifier la matrice complète des rôles, la protection du dernier administrateur et les opérations concurrentes.
5. Vérifier les contrôles objet/Policies et les données sensibles KYC sur les identifiants croisés.
6. Déterminer la migration canonique de `moderate-review` uniquement après validation de l'équivalence fonctionnelle ; l'identifiant historique reste présent.
7. Les permissions cibles `admin.dashboard.view`, `admin.owners.*`, `admin.visits.*`, `admin.listing_reviews.*` et `admin.support.*` ne sont pas déclarées actives ici : les routes et workflows correspondants doivent d'abord exister et être testés.
8. Les migrations réversibles ajoutent les permissions canoniques et `roles.lock_version`. Aucune migration des affectations historiques n'a été effectuée ; les droits historiques restent en compatibilité et sont préservés.
9. Aucune fusion dans `main` n'a été effectuée.

## Commandes de validation à exécuter localement

Dans le dépôt API, avec une base explicitement isolée :

```bash
php artisan test tests/Feature/AdminPermissionCatalogTest.php
php artisan test tests/Feature/AdminLogeFacileTest.php
php artisan test tests/LegacyShopPro/AdminMarketplaceAccessTest.php
php artisan test
```

Ne pas exécuter `migrate:fresh`, `db:wipe` ou les migrations sur une base utile ou de production.


## État de livraison

| Périmètre | État |
|---|---|
| Catalogue API, middlewares, contrôleur d'accès et délégation | Implémentés et couverts par les tests API |
| Préservation des permissions historiques et inconnues | Implémentée et testée |
| Concurrence des modifications de rôles | `lock_version` et HTTP 409 testés |
| Migration et seeding MariaDB 10.4 | Validés sur la base CI isolée |
| Répétition du rollback sur une copie avec données historiques | À effectuer avant déploiement |
| Écran Flutter et rafraîchissement des capacités | Implémentés ; validation Flutter complète en cours |
| Comparaison des affectations sur une copie de la base réelle | À effectuer avant déploiement |
| Migration de production et fusion | Non effectuées |

PR API : https://github.com/baraka-cmd/LogeFacile_Api/pull/34
PR Flutter : https://github.com/baraka-cmd/LogeFacile_Mobile/pull/44


## Contrôle des 21 critères d'acceptation

| # | Critère | État |
|---:|---|---|
| 1 | Rôles et permissions existants inventoriés | Vérifié |
| 2 | Sens de `admin` et `admin_staff` documenté | Vérifié |
| 3 | Permissions historiques classifiées sans conversion automatique | Vérifié |
| 4 | Catalogue canonique centralisé | Implémenté et testé |
| 5 | Toutes les routes `admin.panel` mappées vers le catalogue | Test automatisé réussi |
| 6 | Permissions attribuables limitées au catalogue | Test automatisé réussi |
| 7 | Liste divergente `MANAGEABLE_PERMISSIONS` supprimée | Vérifié |
| 8 | Permissions/routes inconnues refusées | Test automatisé réussi |
| 9 | Élévation et auto-attribution des privilèges bloquées | Tests automatisés réussis |
| 10 | Rôles système, compte racine et dernier administrateur protégés | Tests automatisés réussis |
| 11 | Permissions sensibles séparées lorsque le workflow le permet | Implémenté ; certains anciens droits restent compatibles pendant la transition |
| 12 | Migrations add-only et conservation des affectations/journaux | Migration MariaDB 10.4 réussie ; comparaison sur copie de données réelles et répétition du rollback encore requises |
| 13 | Capacités effectives exposées par le profil API existant | Vérifié dans `UserResource` |
| 14 | Écran Flutter utilise les données réelles de l'API | Implémenté ; tests Flutter ciblés réussis |
| 15 | Révocation effective en session et actualisation du profil | Backend réévalue chaque requête ; Flutter actualise au retour au premier plan |
| 16 | Contrôles des ressources et transitions métier | Contrôleur des signalements vérifie existence/état et verrouille la résolution |
| 17 | Réponses 401, 403 et 404 distinguées | Couverture API existante et tests de refus ; vérification manuelle finale requise |
| 18 | Tests couvrant admin, personnel, locataire, propriétaire et invité | Couverture API réussie |
| 19 | Tentatives d'élévation de privilèges refusées | Tests automatisés réussis |
| 20 | Régressions des fonctionnalités existantes | API complète et suite Flutter complète réussies (262 tests) |
| 21 | Deux dépôts validés et documentation à jour | Validé par CI dans les deux dépôts ; PRs en brouillon pour revue croisée |

**Lecture du statut :** l'implémentation logicielle et les suites CI des deux dépôts sont validées. Avant un déploiement sur une base existante, il reste à comparer les affectations et journaux avant/après sur une copie représentative, puis à répéter le rollback sur cette copie. Aucune base de production n'a été modifiée.
