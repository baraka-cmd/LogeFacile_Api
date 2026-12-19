# Cartographie des contrôleurs, services et contrats backend

**Référence observée :** `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**Méthode :** lecture des routes, contrôleurs, imports, services, Requests, Resources et modèles. Ce document ne prétend pas qu'une méthode a été exécutée.

## 1. Contrôleurs du groupe `v1/admin`

| Domaine | Contrôleur | Responsabilités / méthodes repérées | Dépendances principales |
|---|---|---|---|
| Accès et rôles | `AdminAccessController` | permissions, rôle staff, CRUD rôles, attribution rôles staff | `Role`, `Permission`, `User`, `AdminLog` |
| Audit | `AdminAuditController` | logs, événements sécurité, technique, export | `AdminLog`, `SecurityEvent` |
| Catalogue historique | `AdminCatalogController` | catégories, marques | `Category`, `Brand`, `Product`, `AdminLog` |
| Dashboard immobilier | `AdminDashboardController` | index | `AdminDashboardService`, `AdminDashboardResource` |
| FAQ | `AdminFaqController` | CRUD, publication, statistiques | `Faq`, `FaqCategory`, `AdminLog` |
| Catégories FAQ | `AdminFaqCategoryController` | CRUD, réordonnancement, publication | `FaqCategory`, `AdminLog` |
| KYC hérité | `AdminKycController` | liste, statistiques, détail, historique, documents, numéro d'identité, claim, correction, approbation, rejet | `SellerKycSubmission`, `SellerKycDocument`, `SellerKycService` |
| Documents légaux | `AdminLegalDocumentController` | CRUD, versions, revue, approbation, publication | `LegalDocument`, `LegalDocumentVersion`, `AdminLog` |
| Annonces | `AdminListingController` | liste filtrée, détail, modération | `Listing`, `AdminListingService`, Request et Resource dédiées |
| Signalements d'avis immobilier | `AdminListingReviewController` | liste et résolution | `ListingReviewReport`, Request dédiée |
| Campagnes | `AdminNotificationCampaignController` | CRUD, planification, envoi, annulation | `NotificationCampaign`, `AdminNotificationCampaignService` |
| Notifications | `AdminNotificationController` | listes, filtres, états lu/archivé, actions groupées, statistiques | `Notification` |
| Commandes SHOPPRO | `AdminOrderController` | cycle de commandes, remboursements, retours, paiement, facture, suivi | `Order`, `Payment`, `CustomerOrderNotificationService`, `SellerOrderStatusService` |
| Produits SHOPPRO | `AdminProductController` | catalogue produit, historique, CRUD, restauration | modèles Catalog et `AdminLog` |
| Promotions SHOPPRO | `AdminPromotionController` | CRUD, activation, pause, statistiques, restauration | `Promotion` et modèles marketing |
| Rapports SHOPPRO | `AdminReportController` | vendeurs, produits, clients, opérations | données commerciales |
| Avis SHOPPRO | `AdminReviewController` | modération des avis produits | modèles Review historiques |
| Vendeurs SHOPPRO | `AdminSellerController` | profils, historique, activation, suspension, mise en avant | modèles Seller |
| Paramètres | `AdminSettingController` | paramètres, groupes, historique, cache | `Setting`, `SettingHistory` |
| Livraison SHOPPRO | `AdminShipmentDriverController` | affectation de livreur | domaine expédition |
| Stocks SHOPPRO | `AdminStockController` | stocks, mouvements, réservations, ajustements | `Stock`, `StockMovement` |
| Utilisateurs | `AdminUserController` | liste, détail, CRUD, rôles, activation, suspension, bannissement, restauration, avatar | `User`, relations profil/commandes historiques |

## 2. Services métiers réutilisables identifiés

- `AdminDashboardService` : agrégation du dashboard administratif LogeFacile.
- `AdminListingService` : modération des annonces et effets métier associés.
- `VisitService` : machine à états des visites, transactions, verrouillages, historique et notifications.
- `ListingReviewService` : logique d'avis immobiliers.
- `ListingFavoriteService` et `ListingSearchService` : favoris et recherche immobilière.
- `OwnerDashboardService` : agrégats de l'espace propriétaire.
- `SellerKycService` : KYC vendeur hérité, à adapter conceptuellement avant réutilisation pour propriétaire.
- `AdminNotificationCampaignService` et `NotificationService` : campagnes et notifications.
- `ConversationService`, `MessageService`, `ContactEmailService` : messagerie privée locataire-propriétaire.
- `AdminSalesReportService`, `SellerOrderStatusService`, `CustomerOrderNotificationService` : logique commerciale historique.

Tous les contrôleurs ne délèguent pas encore à un service dédié. Plusieurs contrôleurs d'administration effectuent directement des requêtes Eloquent, validations inline et écritures de journaux. Il faut évaluer chaque opération avant de décider si une extraction de service est nécessaire ; ne pas imposer une refactorisation générale pendant l'audit.

## 3. Requests et Resources retrouvées

Requests :
- `ModerateListingRequest`
- `StoreNotificationCampaignRequest`
- `ResolveListingReviewReportRequest`
- `StoreListingReviewRequest`
- `StoreListingReviewResponseRequest`
- `StoreListingReviewReportRequest`
- `OwnerListingReviewIndexRequest`
- `PublicListingReviewIndexRequest`

Resources :
- `AdminDashboardResource`
- `AdminListingResource`

Le nombre limité de Requests/Resources dédiées aux opérations administratives est un point d'attention : plusieurs contrôleurs utilisent directement `Request::validate()` et renvoient des tableaux JSON. La couverture exacte doit être contrôlée méthode par méthode.

## 4. Policies et autorisations objet

Policies retrouvées :
- `ListingPolicy`
- `ListingReviewPolicy`
- `VisitPolicy`
- `ConversationPolicy`
- `NotificationPolicy`
- Policies historiques commandes, produits, stocks, promotions et vendeur.

Aucune classe `Admin*Policy` dédiée n'a été identifiée dans l'arbre. La présence d'une Policy ne prouve pas qu'une route l'appelle. Les contrôleurs administratifs doivent être inspectés pour chaque `authorize()`, `Gate`, contrôle manuel et requête scoppée. La couverture BOLA/IDOR reste à démontrer par tests.

## 5. Écarts fonctionnels certains à partir des routes

- Aucune route d'administration des visites dans `v1/admin`, alors que `Visit`, `VisitStatusHistory`, `VisitService` et `VisitPolicy` existent.
- Aucune route/inbox administrative des tickets dans `v1/admin`, alors que `SupportTicket` et `TicketMessage` existent et supportent l'affectation à un administrateur.
- Les tickets support utilisateur sont distincts des conversations privées locataire-propriétaire ; ne pas fusionner les deux domaines.
- Les routes KYC et vendeurs sont conditionnées par `legacy.commerce_enabled`, ce qui limite l'accès au KYC propriétaire LogeFacile.
- Le dashboard immobilier et les routes annonces sont présents ; l'écran Flutter de liste des annonces administratives reste à confirmer/compléter.

## 6. Décisions d'architecture provisoires

1. Étendre la supervision des visites autour de `VisitService`, sans nouvelle machine à états.
2. Concevoir une inbox support dédiée autour de `SupportTicket` et `TicketMessage`, avec affectation, SLA, historique et contrôle d'accès.
3. Décider si le KYC propriétaire partage les tables Seller existantes ou exige un modèle immobilier distinct après analyse des données.
4. Conserver les journaux d'administration existants et vérifier l'identité de l'acteur, le motif, la ressource et les changements.
5. Ne pas supprimer les contrôleurs SHOPPRO avant vérification de la configuration `legacy.commerce_enabled`, des clients Flutter, des relations et des données existantes.

## 7. Limites

Lecture distante statique uniquement. Pas d'exécution artisan, pas de requête DB de production, pas de test d'autorisation, pas de preuve de persistance ou de notification réelle.
