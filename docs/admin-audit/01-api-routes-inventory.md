# Inventaire initial des routes administratives API

**Référence lue :** `routes/api.php`, branche `main`, SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**État :** inventaire initial, à compléter par tests d'autorisation et contrats Flutter.

## Groupe de routes

Le groupe administratif est déclaré sous `Route::prefix('v1/admin')` avec les middlewares `auth:sanctum`, `user.active` et `admin.panel`.

## Domaines identifiés dans ce groupe

| Domaine | Routes / contrôleurs identifiés | Observation |
|---|---|---|
| Tableau de bord | `GET /dashboard` → `AdminDashboardController@index` | Indicateurs immobiliers de base |
| Annonces | `GET /annonces`, `GET /annonces/{listing}`, `PATCH /annonces/{listing}/moderation` | Domaine LogeFacile existant |
| Signalements d'avis | `/listing-review-reports` | Consultation et résolution |
| Utilisateurs | `/users` et sous-routes | CRUD, statut, rôle, avatar |
| Propriétaires historiques | `/sellers` | Contrôleur et vocabulaire vendeur |
| Vérification | `/kyc` | KYC vendeur à examiner pour les propriétaires |
| Accès | `/access` | Rôles et permissions du personnel |
| Audit | `/audit` | Journaux, événements de sécurité, technique |
| Documents légaux | `/legal-documents` | Versions, validation, publication |
| FAQ | `/faqs`, `/faq-categories` | Gestion de contenu |
| Bannières | `/banners` | Gestion de contenu |
| Catalogue commercial | `/products`, `/categories`, `/brands` | Héritage SHOPPRO |
| Commandes et stocks | `/orders`, `/stocks` | Héritage commercial |
| Notifications | `/notifications`, campagnes | Canaux et livraison à vérifier |
| Rapports historiques | `/reports`, `/dashboard/*` | Présence de métriques commerciales |
| Livraison | route d'affectation de livreur | Fonction commerciale résiduelle |

## Lacunes confirmées par lecture de routes

Aucune route dédiée à la supervision administrative des visites n'a été trouvée dans le groupe `v1/admin`. Le domaine de visites existe séparément dans les routes locataire/propriétaire.

Aucune inbox administrative de tickets n'a été trouvée dans ce groupe. Les contrôleurs de tickets et messages sont présents dans les routes utilisateur.

## Contrôles à réaliser ensuite

1. Extraire toutes les routes et méthodes, sans se limiter aux noms de préfixes.
2. Relier chaque route au contrôleur et à la méthode exacte.
3. Relever les paramètres, FormRequests, Resources et réponses JSON.
4. Comparer chaque permission avec `CheckAdminPanelAccess::permissionFor()`, les permissions seedées et les contrôles internes aux contrôleurs.
5. Identifier les tests couvrant chaque opération.
6. Relier les appels réels Flutter aux routes.
7. Tester les accès anonymes, utilisateurs ordinaires, personnel administratif et administrateurs.

Aucune route manquante ne doit être créée avant d'avoir terminé cette cartographie.
