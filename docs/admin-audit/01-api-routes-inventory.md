# Inventaire initial des routes administratives API

**Référence lue :** `routes/api.php`, branche `main`, SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**État :** inventaire statique du groupe de routes ; les routes conditionnelles doivent être distinguées du routage réellement actif selon l'environnement.

## 1. Groupe racine

`Route::prefix('v1/admin')` avec middlewares `auth:sanctum`, `user.active` et `admin.panel`.

Une extraction statique des déclarations `Route::get/post/put/patch/delete` à l'intérieur de ce groupe source a repéré **277 déclarations** réparties sur **25 classes de contrôleurs**. Ce nombre inclut les déclarations placées sous `config('legacy.commerce_enabled', false)` et ne doit pas être interprété comme le nombre de routes actives retournées par `php artisan route:list`. Les closures multiline et les macros éventuelles exigent une comparaison avec `route:list` dans l'environnement de test.

## 2. Contrôleurs et volume de déclarations

| Contrôleur | Déclarations source |
|---|---:|
| AdminListingReviewController | 2 |
| AdminDashboardController | 1 |
| AdminListingController | 3 |
| AdminProductController | 9 |
| ProductController | 3 |
| AdminCatalogController | 8 |
| AdminUserController | 19 |
| AdminSellerController | 11 |
| AdminKycController | 10 |
| AdminAccessController | 9 |
| AdminAuditController | 4 |
| AdminLegalDocumentController | 10 |
| AdminFaqController | 8 |
| AdminFaqCategoryController | 7 |
| BannerController | 5 |
| AdminReportController | 4 |
| DashboardController | 19 |
| AdminOrderController | 32 |
| AdminReviewController | 27 |
| AdminStockController | 11 |
| AdminPromotionController | 22 |
| AdminSettingController | 18 |
| AdminNotificationCampaignController | 7 |
| AdminNotificationController | 26 |
| CategoryController / BrandController | 2 |

## 3. Groupes et domaines

| Préfixe sous `v1/admin` | Contrôleurs principaux | Condition |
|---|---|---|
| `listing-review-reports` | AdminListingReviewController | toujours déclaré |
| `dashboard` | AdminDashboardController | route immobilière toujours déclarée ; dashboard historique conditionnel |
| `annonces` | AdminListingController | toujours déclaré |
| `users` | AdminUserController | toujours déclaré |
| `access` | AdminAccessController | toujours déclaré |
| `audit` | AdminAuditController | toujours déclaré |
| `legal-documents` | AdminLegalDocumentController | toujours déclaré |
| `faqs`, `faq-categories` | AdminFaqController, AdminFaqCategoryController | toujours déclarés |
| `banners` | BannerController | toujours déclaré |
| `notifications`, `notifications/campaigns` | AdminNotificationController, AdminNotificationCampaignController | toujours déclarés |
| `products`, `categories`, `brands` | AdminProductController, AdminCatalogController, ProductController | `legacy.commerce_enabled` |
| `sellers`, `kyc` | AdminSellerController, AdminKycController | `legacy.commerce_enabled` |
| `reports` et dashboard ventes | AdminReportController, DashboardController | `legacy.commerce_enabled` |
| `orders`, `reviews`, `stocks`, `promotions` | contrôleurs SHOPPRO correspondants | `legacy.commerce_enabled` |
| affectation livreur | AdminShipmentDriverController | `legacy.commerce_enabled` |
| `stats` | ProductController, CategoryController, BrandController | `legacy.commerce_enabled` |

## 4. Contrats métier LogeFacile toujours déclarés

- `GET /v1/admin/dashboard` → `AdminDashboardController@index`.
- `GET /v1/admin/annonces` → `AdminListingController@index`.
- `GET /v1/admin/annonces/{listing}` → `AdminListingController@show`.
- `PATCH /v1/admin/annonces/{listing}/moderation` → `AdminListingController@moderate`.
- `GET /v1/admin/listing-review-reports` et `POST /{report}/resolve`.
- Routes utilisateurs et gouvernance détaillées dans `02-api-controllers-services.md`.

## 5. Lacunes confirmées

Aucune route dédiée à la supervision administrative des visites n'a été trouvée dans le groupe `v1/admin`, alors que le domaine `Visit` existe.

Aucune inbox administrative de tickets n'a été trouvée dans ce groupe. Les routes `support/tickets` et `support/tickets/{ticketId}/messages` se trouvent dans le groupe authentifié utilisateur, pas dans le groupe admin.

## 6. Contrôles de routage à exécuter

1. Exécuter `php artisan route:list --path=api/v1/admin` sur la baseline retenue.
2. Comparer chaque route runtime avec les 277 déclarations source et les conditions legacy.
3. Vérifier les paramètres de route, contraintes `whereNumber`, throttles et middlewares additionnels.
4. Comparer les routes effectives avec `CheckAdminPanelAccess::permissionFor()`.
5. Vérifier les appels Flutter réels, pas uniquement les constantes de route.
6. Ajouter les tests d'accès pour admin, admin_staff, owner, tenant et utilisateur désactivé.

Aucune route manquante ne doit être créée avant la fin de la cartographie et l'approbation des décisions métier.
