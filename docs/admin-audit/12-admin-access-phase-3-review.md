# Revue de la branche API — feature/admin-access-phase-3

**Branche examinée :** `feature/admin-access-phase-3`, SHA `f161b56dc38a881eaa086b2c6bc59c3ea6923026`.  
**PR de revue :** #29, brouillon vers main.  
**Verdict : BLOQUÉE — CI PHPUnit en échec.**

## 1. Changements identifiés

- Ajout de `config/admin_permissions.php`, catalogue central des permissions, libellés, groupes, actions, sensibilité, caractère assignable et indicateur legacy.
- Ajout de `App\Support\AdminPermissionCatalog`, API de lecture du catalogue, vérification des noms connus et liste des permissions assignables.
- `CheckAdminPanelAccess` vérifie que la permission calculée existe dans le catalogue et conserve les restrictions super-admin pour `access/*` et `users/{id}/role`.
- `CheckAdminPermission` refuse les permissions inconnues, y compris pour un administrateur, et vérifie l'état actif du compte.
- `AdminAccessController` utilise le catalogue pour afficher et attribuer les permissions, gérer le rôle staff, créer/modifier/supprimer des rôles personnalisés et attribuer ces rôles au personnel.
- `RolesAndPermissionsSeeder` construit les permissions administratives depuis le catalogue.
- `AdminListingController::moderate()` autorise explicitement un admin ou un utilisateur possédant `admin.listings.manage`.
- Tests ajoutés dans `AdminPermissionCatalogTest` et `AdminLogeFacileTest`.

## 2. Résultat CI réel

Run Laravel quality checks **50478618122**, sur le SHA `f161b56dc38a881eaa086b2c6bc59c3ea6923026` :
- Job `mariadb-migrations` : réussi (migrations + seeders MariaDB 10.4).
- Job `test` : échec — **8 tests échoués, 163 réussis, 1073 assertions**.
- Cause principale : `ParseError` dans `app/Support/AdminPermissionCatalog.php:3`, namespace invalide (séparateur de namespace échappé en double).
- Un échec distinct dans `AdminLogeFacileTest` signale une violation d'unicité `roles.name` lors de la création de `admin_staff`.
- Run Owner listings API quality **50478618132** : réussi.

Liens :
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478618122
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478618132

## 3. Améliorations démontrées par lecture

- Les permissions `admin.listings.view/manage` et `admin.banners.view/manage` sont présentes et assignables.
- Les permissions `admin.users.manage_roles`, `admin.users.manage_permissions` et `admin.users.delete` sont explicitement non assignables.
- Les permissions inconnues sont refusées par le middleware `admin.permission`.
- Un test couvre le cas d'un membre du personnel ayant `admin.listings.manage` et modérant une annonce sans rôle admin.
- Les permissions des rôles personnalisés sont limitées au catalogue assignable.

## 4. Points de sécurité à valider avant merge

### Sensibilités critiques encore assignables

Dans `config/admin_permissions.php`, les permissions suivantes sont déclarées `sensitivity=critical` et `assignable=true` :
- `admin.kyc.view_sensitive` ;
- `admin.reports.financial` ;
- `admin.audit.export` ;
- `admin.sellers.finance` (legacy).

Le champ `sensitivity` est présenté dans l'interface, mais `AdminPermissionCatalog::assignable()` filtre uniquement `assignable === true`. Il n'existe donc pas de blocage automatique des droits critiques. Décision métier requise : ces droits peuvent-ils être attribués au personnel ordinaire par un super-admin, ou doivent-ils être réservés à une procédure d'approbation renforcée ?

### Permissions legacy

`moderate-review` est `assignable=false` et `legacy=true`, alors que le middleware l'utilise pour `listing-review-reports`. Les agents staff ne peuvent donc pas recevoir ce droit par l'interface ; les rapports d'avis restent vraisemblablement réservés au super-admin. Confirmer que c'est intentionnel.

### Synchronisation des permissions staff

`updateStaffRolePermissions()` synchronise les IDs de permissions sélectionnées avec `sync()`. Les permissions non assignables éventuellement déjà attachées au rôle staff seront détachées lors de l'enregistrement. Vérifier l'état historique des affectations et tester le comportement de réconciliation.

### Restrictions super-admin

Les chemins `access/*` et `users/{id}/role` sont refusés explicitement aux non-admins avant le calcul de permission. C'est cohérent avec les permissions `manage_roles/manage_permissions` non assignables, mais il faut le couvrir par des tests de non-régression.

## 5. Couverture de tests : limites

Les tests ajoutés vérifient :
- chaque permission référencée par `CheckAdminPanelAccess` existe dans le catalogue ;
- les permissions assignables sont dans le catalogue et certaines permissions de gouvernance ne sont pas assignables ;
- une permission inconnue est refusée par `CheckAdminPermission` ;
- un administrateur inactif est refusé par ce middleware ;
- un staff doté de `admin.listings.manage` peut modérer.

Ils ne démontrent pas encore :
- que toutes les routes runtime ont exactement la permission attendue ;
- que les droits KYC sensibles et exports critiques sont correctement réservés ;
- que les changements de rôle/permissions ne permettent aucune escalade ;
- que les événements d'audit ne peuvent pas être falsifiés ;
- que toutes les routes admin staff sont accessibles selon le mapping attendu.

## 6. Historique Git et intégration

La branche API Phase 3 est divergente de `feat/admin-navigation-phase-2` (12 commits en avance, 4 en retard selon la comparaison GitHub). La PR #29 est mergeable au sens GitHub, mais la CI PHPUnit échoue et la revue sécurité n'est pas terminée.

**Ne pas merger cette branche.** Corriger la syntaxe PHP, résoudre le test de doublon de rôle, puis relancer toute la CI et les tests d'autorisation.
