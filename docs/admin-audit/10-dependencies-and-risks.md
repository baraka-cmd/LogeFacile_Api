# Dépendances et risques — premier relevé API

**Référence :** branche `main`, SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**Niveau :** constats de lecture à confirmer par tests.

## Écart entre permissions middleware, permissions attribuables et permissions seedées

Trois sources doivent être alignées :
1. `CheckAdminPanelAccess::permissionFor()` ;
2. `AdminAccessController::MANAGEABLE_PERMISSIONS` ;
3. permissions déclarées par les migrations et seeders.

Premiers écarts relevés :

| Permission | Middleware | Liste attribuable (`MANAGEABLE_PERMISSIONS`) | Seeder / migration |
|---|---|---|---|
| `admin.users.manage_permissions` | utilisée pour `/access` | absente | présente |
| `admin.users.manage_roles` | utilisée pour `/users/{id}/role` | absente | présente |
| `admin.users.delete` | utilisée pour suppression utilisateur | absente | présente |
| `admin.listings.view` | utilisée pour lecture annonces | absente | présente |
| `admin.listings.manage` | utilisée pour modération annonces | absente | présente |
| `admin.banners.view` | utilisée pour lecture bannières | absente | présente |
| `admin.banners.manage` | utilisée pour gestion bannières | absente | présente |

**Impact potentiel :** ces permissions existent dans le système et certaines sont attendues par le middleware, mais elles ne sont pas proposées par la liste blanche utilisée pour attribuer les permissions au rôle `admin_staff`. Un agent ne peut donc pas recevoir ces droits par le flux normal de gestion du personnel.

Il faut écrire des tests démontrant les permissions exposées, assignables, effectivement appliquées et refusées. Ne pas corriger avant d'avoir vérifié tous les rôles et usages existants.

## Contrôle de modération redondant

Le middleware autorise un membre du personnel qui possède `admin.listings.manage`, mais `AdminListingController::moderate()` exige aussi `isAdmin()`. Cela crée une incohérence d'autorisation possible.

## Domaine visites

`VisitService` centralise les transitions métier (demande, acceptation, confirmation, refus, proposition de créneau, annulation, clôture/absence), avec transactions, verrouillage et historique. Il faut réutiliser ce domaine et ses règles, pas créer une deuxième machine à états administrative.

Aucune route de supervision admin des visites n'est identifiée dans `routes/api.php`.

## Domaine support

Les modèles et contrôleurs de tickets/messages existent, mais aucune inbox administrative n'est identifiée dans le groupe admin. Distinguer support et messagerie privée locataire-propriétaire.

## Dépendances SHOPPRO

Les relations commandes, dépenses, vendeurs, KYC vendeur, produits, stocks et promotions restent dans le code. Leur présence ne justifie ni suppression immédiate ni exposition dans LogeFacile. Chaque dépendance doit être classée avant désactivation.

## Vérifications restantes

- Policies et autorisations objet pour chaque modèle sensible.
- FormRequests, Resources et champs exposés.
- Transactions, historique et notification après commit.
- Migrations et seeders, sans exécuter de migration sur une base réelle.
- Tests de non-régression sur les rôles admin et admin_staff.
