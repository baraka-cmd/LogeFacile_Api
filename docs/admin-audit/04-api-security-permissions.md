# Première analyse de sécurité administrative API

**Référence :** branche `main`, SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**État :** constats de lecture uniquement — aucun scénario de sécurité n'a été exécuté ici.

## Chaîne d'accès observée

Le groupe `v1/admin` utilise `auth:sanctum`, `user.active`, `admin.panel`. L'alias `admin.permission` existe également dans `bootstrap/app.php`, mais le groupe administratif observé repose sur `admin.panel`.

`CheckAdminPanelAccess` :
- refuse un utilisateur non authentifié ;
- laisse passer immédiatement un utilisateur pour lequel `isAdmin()` est vrai ;
- calcule une permission pour les autres profils à partir du chemin et de la méthode ;
- enregistre certains refus via les événements de sécurité.

`CheckAdminPermission` laisse également passer `isAdmin()` avant de tester les permissions demandées.

## Écarts et risques à vérifier

### Modération d'annonce et personnel administratif

Le middleware associe les routes `annonces` à `admin.listings.view` ou `admin.listings.manage`. Cependant, `AdminListingController::moderate()` exécute ensuite `abort_unless($request->user()->isAdmin(), 403, ...)`.

**Conséquence possible :** un membre du personnel disposant de `admin.listings.manage` passe le middleware mais reste refusé par le contrôleur. Le comportement doit être confirmé par un test d'intégration avant toute correction.

### Signalements d'avis

Le middleware associe `listing-review-reports` à l'ancienne permission `moderate-review`. Il faut vérifier la cohérence avec les permissions exposées à Flutter et les rôles réellement attribués.

### KYC et documents sensibles

Les chemins de consultation des documents et numéros d'identité utilisent `admin.kyc.view_sensitive`. Les contrôles d'accès aux fichiers, la journalisation, les réponses HTTP et les autorisations sur le dossier/document doivent être testés contre les identifiants croisés (BOLA/IDOR).

### Vérification propriétaire

Le contrôleur KYC utilise `SellerKycSubmission`, `seller.profile`, `seller.sellerProfile` et `SellerKycService`. La correspondance entre un propriétaire LogeFacile et un vendeur SHOPPRO n'est pas démontrée par la seule présence du contrôleur.

### Utilisateurs et données commerciales

`AdminUserController` charge des relations/agrégats `orders` et `total_spent`. Leur utilité, exposition et compatibilité avec les rôles locataire/propriétaire doivent être examinées.

## Tests de sécurité à ajouter ou vérifier

- 401 sans token ; 403 pour un locataire/propriétaire.
- Personnel autorisé et personnel sans permission.
- Administrateur et séparation des privilèges.
- Identifiant inexistant et identifiant appartenant à une autre ressource.
- Contrôle des champs sensibles et mass assignment.
- Accès aux documents KYC privés.
- Répétition et concurrence d'une décision de modération.
- Journalisation de l'acteur, de la ressource, du motif et des changements.
- Absence de secrets ou de documents privés dans les logs et réponses.

Aucune conclusion de vulnérabilité exploitable n'est prononcée sans test. Ces éléments sont des points de contrôle prioritaires.
