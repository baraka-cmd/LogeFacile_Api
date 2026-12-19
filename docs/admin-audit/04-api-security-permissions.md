# Première analyse de sécurité administrative API

**Référence :** branche `main`, SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**État :** lecture statique et tests CI généraux ; scénarios d'autorisation spécifiques non encore exécutés.

## Chaîne d'accès observée

Le groupe `v1/admin` utilise `auth:sanctum`, `user.active`, `admin.panel`. `CheckAdminPanelAccess` laisse passer immédiatement un utilisateur `isAdmin()`; pour les autres profils, il déduit une permission depuis le chemin et la méthode. `CheckAdminPermission` laisse aussi passer `isAdmin()`.

## Écarts à traiter

### Modération d'annonce et personnel administratif

Le middleware associe les routes annonces à `admin.listings.view` ou `admin.listings.manage`. Cependant, `AdminListingController::moderate()` exécute ensuite `abort_unless($request->user()->isAdmin(), 403, ...)`.

Un `admin_staff` doté de `admin.listings.manage` peut donc passer le middleware et être refusé par le contrôleur. C'est une incohérence de logique visible dans le code, à confirmer par un test ciblé avant correction.

### Permissions non attribuables sur main

Dans la référence main, `AdminAccessController::MANAGEABLE_PERMISSIONS` omet notamment :
- `admin.listings.view` et `admin.listings.manage` ;
- `admin.banners.view` et `admin.banners.manage`.

Le middleware les attend et les seeders les déclarent. Les agents ne peuvent donc pas les recevoir par le flux normal de gestion du rôle staff dans cette référence.

Les omissions `admin.users.manage_permissions`, `admin.users.manage_roles` et `admin.users.delete` peuvent être des restrictions voulues au super-admin : les routes `access/*` et `users/{id}/role` ont des restrictions explicites. Il faut distinguer restrictions intentionnelles et permissions fonctionnelles oubliées.

### Correction candidate déjà présente sur Phase 2 API

La branche `feat/admin-navigation-phase-2` ajoute `admin.listings.view/manage` et `admin.banners.view/manage` à `MANAGEABLE_PERMISSIONS` et ajoute un test dans `AdminGovernanceWorkflowTest`. Cette amélioration n'est pas présente dans main au SHA audité ; la branche Phase 2 doit encore être testée et revue avant intégration.

### Dashboard

Le middleware associe `GET /dashboard` à `admin.reports.view`. Vérifier que le dashboard ne divulgue pas des agrégats financiers ou commerciaux à un staff non autorisé et que la réponse est adaptée aux permissions.

### KYC et documents sensibles

Les routes documents et numéro d'identité utilisent `admin.kyc.view_sensitive`. Tester accès aux documents, journalisation, réponse HTTP et identifiants croisés.

### KYC propriétaire

`AdminKycController` utilise `SellerKycSubmission`, `SellerKycDocument`, `sellerProfile` et `SellerKycService`. Le rattachement au propriétaire LogeFacile n'est pas démontré.

### Utilisateurs et données commerciales

`AdminUserController` charge encore des relations/agrégats de commandes et dépenses. Leur pertinence et leur exposition doivent être vérifiées pour les rôles locataire/propriétaire.

## Tests de sécurité requis

- 401 sans token ; 403 pour tenant/owner.
- Admin staff avec permission et sans permission.
- Vérification super-admin et restrictions de rôle.
- Identifiant inexistant et identifiant appartenant à un autre utilisateur.
- Documents KYC privés et pièces jointes support.
- Mass assignment, champs sensibles et données de réponse.
- Répétition et concurrence des décisions.
- Journalisation de l'acteur, du motif et de l'état précédent/suivant.

Aucune vulnérabilité exploitable n'est déclarée sans test ciblé.
