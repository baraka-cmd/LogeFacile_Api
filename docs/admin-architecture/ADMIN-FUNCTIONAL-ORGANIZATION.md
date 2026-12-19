# Organisation fonctionnelle de l’administration LogeFacile

- **Statut :** référence fonctionnelle de la phase 1 — audit documentaire du code existant
- **Date de l’audit :** 19 décembre 2026
- **Dépôts concernés :** `baraka-cmd/LogeFacile_Api` et `baraka-cmd/LogeFacile_Mobile`
- **Branche de travail :** `docs/admin-functional-organization-2026-12-19`
- **Branche de référence auditée :** `logefacile-phase-1`

> Ce document distingue systématiquement l’existant observé, la cible fonctionnelle et les écarts à traiter. Les rôles et permissions proposés ne sont pas présentés comme déjà implémentés. Cette phase formalise l’architecture ; elle ne remplace pas les phases ultérieures d’implémentation et de validation d’exécution.

## 1. Objectif et règles d’architecture

L’administration LogeFacile doit être un espace de supervision et de gestion de la plateforme immobilière. Son organisation doit être cohérente dans Laravel et Flutter sans reconstruire les domaines métier existants.

Les notions sont distinctes :

- **Domaine fonctionnel :** responsabilité métier de haut niveau.
- **Module :** capacité métier appartenant à un domaine.
- **Opération :** action précise autorisée ou interdite.
- **Permission :** autorisation attachée à une opération ou capacité.
- **Route API :** contrat d’accès technique.
- **Service métier :** autorité qui applique les règles métier.
- **Écran Flutter :** interface qui permet à un acteur d’utiliser une capacité.
- **Test :** preuve attendue du comportement et des contrôles d’accès.

Principes non négociables :

1. Laravel reste l’autorité pour l’authentification, l’autorisation, les transitions métier et les données.
2. Masquer une destination Flutter n’est jamais un contrôle de sécurité suffisant.
3. Une permission de consultation ne donne pas automatiquement le droit de modifier ou modérer.
4. Toute ressource chargée par identifiant doit être vérifiée contre l’acteur, son périmètre et sa permission (prévention IDOR/BOLA).
5. Les décisions sensibles exigent validation serveur, motif lorsque requis et traçabilité.
6. Les services métier existants restent la référence ; ne pas dupliquer VisitService, Listing ou les services de notification.
7. Ne pas supprimer un module hérité avant d’avoir vérifié ses dépendances et son usage effectif.

## 2. Les sept domaines fonctionnels de référence

| Domaine | Modules | Responsabilité |
|---|---|---|
| 01. Vue générale | Tableau de bord, indicateurs, activités récentes, alertes | Donner une synthèse fiable et orienter vers les dossiers à traiter. |
| 02. Utilisateurs et propriétaires | Locataires, propriétaires, comptes, vérifications, historique | Superviser les comptes, leur état et les dossiers de confiance. |
| 03. Gestion immobilière | Annonces, visites, avis, signalements | Superviser le cycle de vie immobilier et les litiges associés. |
| 04. Assistance et communication | Tickets, messages de support, notifications, campagnes | Résoudre les demandes et communiquer officiellement. |
| 05. Contenu de la plateforme | FAQ, catégories FAQ, documents légaux, bannières | Administrer les informations publiques officielles. |
| 06. Sécurité et configuration | Personnel, rôles, permissions, paramètres, audit | Protéger l’administration et tracer les opérations sensibles. |
| 07. Rapports et analyses | Activité immobilière, qualité, performance, exports | Analyser les données agrégées sans reproduire le tableau de bord. |

Cette organisation est fonctionnelle. Elle n’impose pas sept nouveaux sous-systèmes backend.

## 3. Détail fonctionnel attendu

### 3.1 Vue générale

Indicateurs immobiliers : utilisateurs, propriétaires, locataires, annonces publiées, logements disponibles et loués.

Activité des visites : demandes en attente, visites confirmées, visites du jour, visites terminées, expirées ou litigieuses.

Qualité et confiance : annonces signalées, vérifications en attente, avis signalés et tickets non résolus.

Activité récente : comptes, annonces, décisions de modération et actions administratives.

Les cartes doivent ouvrir la liste correspondante avec le filtre approprié. Les états chargement, erreur, résultat vide, erreur partielle et actualisation doivent être distincts.

**Existant observé :** `AdminDashboardController` délègue à `AdminDashboardService`, qui retourne actuellement huit compteurs : utilisateurs, propriétaires, locataires, annonces, publiées, disponibles, louées et retirées. Le service compte encore les rôles `seller` avec `owner`, et `client` avec `tenant`. Le dashboard actuel ne couvre pas encore les statistiques de visites, la qualité/confiance ni les activités récentes.

**Écart :** enrichir le service à partir des définitions canoniques et des services existants. Les compteurs devront utiliser exactement les mêmes critères que les listes détaillées. Éviter les requêtes répétées et mesurer les besoins d’agrégation/indexation avant toute optimisation.

### 3.2 Utilisateurs et propriétaires

**Locataires :** recherche, fiche, état du compte, activité pertinente, suspension/réactivation et historique des décisions.

**Propriétaires :** fiche, annonces, visites, avis reçus, état du compte et dossier de vérification.

**Vérification :** file d’attente, examen, approbation/refus, documents manquants, motif et historique. La vérification du propriétaire est indépendante de la modération de chacune de ses annonces.

**Existant observé :**
- Routes administratives utilisateurs sous `/api/v1/admin/users` : liste, création, détail, mise à jour, suppression/restauration, rôle, activation/désactivation, suspension/réactivation, bannissement et avatar.
- Les routes vendeurs et KYC sont présentes mais conditionnées par `legacy.commerce_enabled`.
- Le seeder définit aujourd’hui les rôles `admin`, `admin_staff`, `seller`, `delivery_driver`, `client`, `tenant` et `owner`.

**Décision :** réutiliser `User` et ses relations. Le KYC vendeur n’est qu’un candidat à adapter ; ses documents et son cycle de vie doivent être audités avant réutilisation. Les fichiers sensibles doivent passer par un accès privé autorisé, jamais par une URL publique prévisible.

### 3.3 Gestion immobilière

#### Annonces

Capacités : consulter, rechercher, filtrer, examiner, modérer et consulter l’historique. Respecter les états réels du domaine : statut de publication, disponibilité et statut de modération sont des dimensions différentes.

Une annonce louée n’est pas automatiquement interdite ou retirée. La modération ne doit pas écraser l’état de disponibilité.

**Existant :** `GET /api/v1/admin/annonces`, `GET /api/v1/admin/annonces/{listing}`, `PATCH /api/v1/admin/annonces/{listing}/moderation`, contrôleur `AdminListingController` et service `AdminListingService`. Permissions déjà déclarées : `admin.listings.view` et `admin.listings.manage`.

#### Visites

Les visites sont une mise en relation, jamais une commande. Capacités administratives attendues : consulter, rechercher par participant/logement, filtrer par date/statut, consulter les participants et l’historique, repérer les retards et examiner les contestations.

Valeurs canoniques déclarées par `App\\Models\\Visit::STATUSES` :

`pending`, `awaiting_tenant_confirmation`, `reschedule_pending`, `confirmed`, `rejected`, `cancelled`, `completed`, `no_show`, `expired`.

**Existant :** `Visit`, `VisitStatusHistory`, `VisitController` et `VisitService` gèrent le workflow locataire/propriétaire et historisent les transitions. Les routes existantes sont principalement `/api/v1/me/visits` et `/api/v1/owner/visits`.

**Écart :** aucune route dédiée `/api/v1/admin/visits` n’a été identifiée dans le catalogue audité. Ajouter ultérieurement une façade de supervision administrative, sans créer un second `VisitService` et sans permettre de modifier arbitrairement un statut. Toute intervention exceptionnelle doit avoir permission, motif, validation d’état et audit.

#### Avis et signalements

Les avis doivent rester rattachés au logement et à une visite terminée. Conserver l’avis original et la réponse du propriétaire ; historiser toute décision de modération.

**Existant :** routes `/api/v1/admin/listing-review-reports` pour consulter et résoudre les signalements d’avis. Le middleware utilise actuellement la permission historique `moderate-review`. Le contrôleur `AdminListingReviewController` existe.

**Écart :** le périmètre observé couvre les signalements, pas un module complet d’administration de tous les avis avec historique de modération. Un signalement est un dossier à examiner, pas une preuve automatique de faute. Les objets possibles sont annonce, avis, propriétaire, comportement, fraude suspectée et problème de visite ; ne déclarer comme opérationnels que les types réellement pris en charge par le schéma.

### 3.4 Assistance et communication

Modules attendus :
- **Tickets :** liste, recherche, priorité, messages, réponse, affectation si supportée, résolution, clôture et historique.
- **Messages :** appartiennent au ticket et doivent contrôler auteur, ordre, visibilité et pièces jointes.
- **Notifications :** distinguer notifications enregistrées, tentatives d’envoi et push effectivement envoyées.
- **Campagnes :** audience, contenu, canal, programmation, résultats, échecs et annulation ; respecter les préférences de communication.

**Existant :** `SupportTicketController` et `TicketMessageController` existent pour le support utilisateur sous les routes `/api/v1/support/tickets`. Les routes administratives de notifications et campagnes existent dans le groupe admin.

**Écart :** aucune inbox administrative de tickets n’a été confirmée dans le groupe `/api/v1/admin`. Les routes utilisateur ne doivent pas être détournées pour donner un accès transversal aux agents. Concevoir les endpoints et permissions de support dédiés après audit des modèles et transitions.

Les statuts cibles à vérifier contre le code réel sont : `open`, `pending`, `in_progress`, `waiting_user`, `resolved`, `closed`, `reopened`. Ne pas introduire ces valeurs si le modèle courant en utilise d’autres.

Un ticket de support n’est pas une conversation privée entre locataire et propriétaire.

### 3.5 Contenu de la plateforme

Modules : FAQ et catégories, documents légaux versionnés, bannières.

**Existant observé :**
- Routes administratives `/api/v1/admin/faqs` et `/api/v1/admin/faq-categories`.
- Routes `/api/v1/admin/legal-documents`, dont versions, soumission en revue, approbation, publication et dépublication.
- Routes `/api/v1/admin/banners` pour consulter, créer, modifier et supprimer.
- Contrôleurs dédiés déjà importés dans `routes/api.php`.

**Règles :** validation serveur du contenu, contrôle MIME/taille des médias, contrôle de la destination des liens, audience et période d’affichage des bannières. Une modification de document légal doit préserver la version et la date d’entrée en vigueur ; ne pas remplacer silencieusement un document déjà accepté.

### 3.6 Sécurité et configuration

Modules : personnel administratif, rôles et permissions, paramètres classés par domaine, journaux d’audit.

**Existant observé :**
- `AdminAccessController` expose permissions, rôle du personnel, rôles, personnel et affectation de rôles.
- `AdminAuditController` expose journaux, événements de sécurité, événements techniques et export.
- `AdminSettingController` expose paramètres, groupes, historique et mises à jour.
- `CheckAdminPanelAccess` contrôle les routes admin et journalise les accès refusés dans `SecurityEvent`.

**Point de sécurité à traiter avant l’extension :** le middleware donne un accès complet aux utilisateurs reconnus par `isAdmin()`. Pour le personnel, il bloque actuellement tout chemin `access/*` avant l’évaluation de permission, alors que certaines routes de lecture/gestion des permissions ont aussi une correspondance dans `permissionFor()`. Il faut clarifier cette séparation : le personnel ne doit jamais pouvoir s’élever lui-même, mais un administrateur explicitement délégué peut éventuellement gérer un périmètre limité si la politique le permet.

Autre écart : la route dashboard est actuellement mappée à `admin.reports.view`, pas à une permission dédiée `admin.dashboard.view`. Le document cible propose des permissions par capacité ; toute création/renommage doit être accompagnée d’une migration compatible, du seeder, du middleware, des tests et de la mise à jour Flutter.

Les secrets techniques ne doivent jamais être exposés par les paramètres fonctionnels. Les journaux ne doivent contenir ni tokens, ni mots de passe, ni données personnelles inutiles. L’export d’audit et les exports de rapports nécessitent des droits distincts.

### 3.7 Rapports et analyses

Rapports distincts du dashboard :
- activité immobilière par période, quartier et type de logement ;
- activité des visites et délais de réponse ;
- qualité des annonces et motifs de signalement ;
- nouveaux propriétaires/locataires, avis et tickets ;
- taux de complétion des visites et qualité de service.

Chaque rapport doit définir période, filtres, indicateurs, source, agrégation, permission, limite de volume et export éventuel.

**Existant :** les routes `/api/v1/admin/reports/*` et les rapports du dashboard orientés ventes sont encore conditionnés par `legacy.commerce_enabled`. Le middleware contient des autorisations historiques financières.

**Décision :** ne pas réutiliser les calculs de chiffre d’affaires, commandes, produits ou stocks sous des libellés immobiliers. Construire des agrégations immobilières à partir des modèles et services réels. L’export doit être une capacité distincte et contrôlée.

## 4. Rôles administratifs : existant et cible

### 4.1 Existant vérifié dans le seeder

Les rôles enregistrés par `RolesAndPermissionsSeeder` comprennent `admin` et `admin_staff`. Le rôle `admin` reçoit toutes les permissions présentes dans le seeder ; `admin_staff` est décrit comme un accès limité par permission.

Les rôles `super_admin`, `platform_admin`, `property_moderator`, `verification_agent`, `support_agent` et `analyst` ne sont **pas** établis par cet audit comme rôles déjà implémentés.

### 4.2 Profils fonctionnels cibles proposés

| Profil cible | Responsabilité | Limites principales |
|---|---|---|
| Super administrateur | Gouvernance globale, personnel, permissions et configuration sensible | Accès fortement protégé et actions tracées. |
| Administrateur plateforme | Supervision transversale selon délégations | Pas d’élévation de privilège implicite. |
| Modérateur immobilier | Annonces, avis et signalements | Pas d’accès aux documents KYC ni aux paramètres sensibles. |
| Agent de vérification | Dossiers et documents propriétaires | Pas d’accès général aux données privées des locataires. |
| Agent de support | Tickets et communications autorisées | Pas de modération directe hors procédure d’escalade. |
| Analyste | Indicateurs et rapports autorisés | Lecture seule ; export distinct. |

Ces profils constituent une cible métier. Leur création et leur matrice de permissions nécessitent une phase dédiée, après vérification du mécanisme de rôles réel.

## 5. Référentiel des permissions

### 5.1 Permissions actuellement identifiées

Le seeder et le middleware contiennent notamment :
- Utilisateurs : `admin.users.view`, `admin.users.create`, `admin.users.update`, `admin.users.suspend`, `admin.users.ban`, `admin.users.restore`, `admin.users.delete`, `admin.users.manage_roles`, `admin.users.manage_permissions`.
- Annonces : `admin.listings.view`, `admin.listings.manage`.
- Avis signalés : `moderate-review` (permission historique non alignée sur la convention `admin.*`).
- Audit : `admin.audit.view` et contrôle `admin.audit.export` dans le middleware ; vérifier l’existence et l’attribution de cette dernière dans toutes les sources.
- Bannières : `admin.banners.view`, `admin.banners.manage`.
- KYC historique : `admin.kyc.view`, `admin.kyc.review`, `admin.kyc.approve`, `admin.kyc.reject`, `admin.kyc.view_sensitive`.
- Paramètres : `admin.settings.view`, `admin.settings.update`.
- Notifications : `admin.notifications.manage`, `admin.notifications.broadcast`.
- Rapports : `admin.reports.view`, `admin.reports.financial`.
- Marketplace historique : permissions vendeurs, produits, commandes, stocks et catalogue.

### 5.2 Permissions cibles à spécifier

Convention proposée, à comparer au registre réel avant toute migration :

```
admin.dashboard.view
admin.dashboard.activity.view

admin.users.view
admin.users.manage
admin.users.suspend

admin.owners.view
admin.owners.verify
admin.owners.suspend

admin.listings.view
admin.listings.moderate

admin.visits.view
admin.visits.manage
admin.visits.resolve_disputes

admin.reviews.view
admin.reviews.moderate

admin.reports.view
admin.reports.export
admin.support.view
admin.support.reply
admin.support.manage
admin.notifications.view
admin.notifications.manage
admin.notifications.broadcast
admin.content.view
admin.content.manage
admin.security.staff.manage
admin.security.permissions.manage
admin.security.audit.view
admin.security.audit.export
admin.settings.view
admin.settings.update
```

Cette liste est un référentiel cible, pas une liste de permissions déjà actives. Une permission par capacité métier, jamais une permission globale par écran. La consultation et la mutation doivent être distinctes.

### 5.3 Contrôles de cohérence obligatoires

Maintenir une seule source de vérité et comparer :
- migrations et seeders ;
- modèle Permission et méthode `hasPermission` ;
- middleware `CheckAdminPanelAccess` ;
- Policies et FormRequests ;
- contrôleurs et services ;
- permissions retournées à Flutter ;
- rôles et affectations ;
- tests d’accès autorisé/refusé.

Résoudre notamment les écarts entre `moderate-review` et `admin.reviews.moderate`, entre `admin.reports.view` et la permission dashboard dédiée, et entre les routes `access/*` et leur traitement particulier par le middleware.

## 6. Catalogue API — état observé et cible

Toutes les routes ci-dessous sont relatives à `/api/v1/admin`, sauf indication contraire.

| Domaine / module | Existant observé | État / écart |
|---|---|---|
| Dashboard | `GET /dashboard` | Actif ; permission actuellement mappée à `admin.reports.view`. |
| Annonces | `GET /annonces`, `GET /annonces/{listing}`, `PATCH /annonces/{listing}/moderation` | Actif ; s’appuie sur Listing et AdminListingService. |
| Signalements d’avis | `GET /listing-review-reports`, `POST /listing-review-reports/{report}/resolve` | Actif ; permission historique `moderate-review`. |
| Utilisateurs | `/users` et sous-routes de gestion de compte | Actif ; vérifier Policies, motif et historique pour chaque mutation. |
| Personnel / permissions | `/access/permissions`, `/access/staff-role`, `/access/roles`, `/access/staff` | Actif pour admin ; restriction spéciale staff à clarifier. |
| Audit | `/audit/logs`, `/audit/security`, `/audit/technical`, `/audit/logs/export` | Actif ; export distinct. |
| Documents légaux | `/legal-documents` et sous-routes | Actif ; cycle de revue/version à préserver. |
| FAQ | `/faqs`, `/faq-categories` | Actif. |
| Bannières | `/banners` | Actif. |
| Paramètres | `/settings` et sous-routes | Actif ; secrets techniques exclus. |
| Notifications / campagnes | `/notifications`, `/notifications/campaigns` | Routes présentes ; contrôler audiences, préférences et canaux. |
| Visites administratives | Aucune route dédiée identifiée | À concevoir ; réutiliser VisitService et VisitStatusHistory. |
| Inbox support admin | Aucune route dédiée identifiée | À concevoir après audit des tickets/messages. |
| Rapports immobiliers | Pas de catalogue complet confirmé | À définir ; ne pas recycler les métriques commerciales. |

### 6.1 Routes héritées conditionnées

Les routes produits, catégories, marques, commandes, avis commerciaux, stocks, promotions, vendeurs, KYC et plusieurs rapports de vente sont conditionnés par `config('legacy.commerce_enabled', false)`.

Elles doivent rester identifiées comme héritage SHOPPRO. Ne pas les supprimer dans cette phase. Vérifier leurs dépendances, leur activation réelle et leurs consommateurs avant de décider de les désactiver définitivement ou d’adapter un composant (par exemple KYC).

### 6.2 Contrats API

Les listes administratives doivent supporter pagination, recherche, filtres, tri autorisé et relations strictement nécessaires. Les réponses doivent conserver l’enveloppe JSON déjà utilisée dans le projet.

Pour une opération sensible : authentifier, contrôler l’état du compte, vérifier la permission, charger et autoriser la ressource, valider l’état courant et le motif, appeler le service métier, enregistrer l’audit et retourner une réponse stable.

Conserver les codes HTTP usuels : 401 authentification, 403 permission, 404 ressource non accessible, 409 conflit d’état, 422 validation, 429 limitation. Flutter ne doit pas exposer les traces techniques.

## 7. Navigation Flutter cible

Menu de référence :

1. **Vue générale**
   - Tableau de bord
2. **Utilisateurs et propriétaires**
   - Locataires
   - Propriétaires
   - Vérifications
3. **Gestion immobilière**
   - Annonces
   - Visites
   - Avis
   - Signalements
4. **Assistance et communication**
   - Tickets de support
   - Notifications
   - Campagnes
5. **Contenu de la plateforme**
   - FAQ
   - Documents légaux
   - Bannières
6. **Sécurité et configuration**
   - Personnel administratif
   - Rôles et permissions
   - Paramètres
   - Journaux d’audit
7. **Rapports et analyses**
   - Activité immobilière
   - Qualité des annonces
   - Performances

La navigation doit être définie dans un catalogue central de destinations (label, route, icône, permission, enfants). Drawer, Sidebar et navigation mobile doivent présenter le même référentiel selon leur espace disponible. Sur mobile, ne pas tasser les sept domaines dans la barre inférieure : garder les destinations prioritaires et un accès « Plus »/navigation complète.

Chaque destination doit être masquée selon les permissions effectives reçues du backend, tout en laissant Laravel contrôler chaque requête.

### 7.1 Existant Flutter observé

- La route `/admin/dashboard` ouvre `LogeFacileAdminDashboardScreen` avec un guard de route.
- L’accueil redirige l’admin et le personnel ayant une permission `admin.*` vers ce dashboard.
- Ce dashboard spécialisé contient actuellement trois onglets : vue globale, utilisateurs, annonces.
- Il utilise `LogeFacileAdminProvider`, repository et `LogeFacileAdminApi`, basés sur `package:http` et le service de token.
- L’API mobile appelle `/admin/dashboard`, `/admin/users`, `/admin/annonces` et leurs détails/actions.
- Les routes nommées admin historiques restent nombreuses dans `AppRoutes`. Le `RouteGenerator` possède un mécanisme de blocage de routes commerciales héritées.
- `RoleDashboard` contient encore un ancien `AdminDashboard` SHOPPRO avec chiffres statiques de produits, commandes et revenus. L’accueil actuel utilise cependant le dashboard LogeFacile dédié pour les rôles admin/admin staff.

**Décision :** le dashboard LogeFacile dédié est la base à faire évoluer. Ne pas reconstruire les écrans existants avant d’avoir inventorié leurs routes, providers et consommateurs. Le vieux dashboard commercial doit être traité comme héritage à vérifier, pas supprimé aveuglément.

### 7.2 Correspondance cible des écrans

| Domaine | Écrans Flutter cibles |
|---|---|
| Vue générale | `AdminDashboardScreen`, cartes, alertes, activités, filtres temporels |
| Utilisateurs | `TenantsScreen`, `OwnersScreen`, `UserDetailScreen`, `OwnerDetailScreen`, `OwnerVerificationScreen`, historique |
| Gestion immobilière | `AdminListingsScreen`, détail, `AdminVisitsScreen`, détail/historique, avis, signalements |
| Assistance | `SupportInboxScreen`, détail ticket, notifications, campagnes |
| Contenu | FAQ, catégories, documents légaux/version, bannières/aperçu |
| Sécurité | Personnel, rôles/permissions, paramètres, audit |
| Rapports | Activité, qualité, performance, exports autorisés |

Ces noms décrivent les responsabilités attendues, pas l’affirmation que tous ces écrans existent déjà.

## 8. Dépendances et événements entre domaines

Les domaines ne doivent pas appeler directement les contrôleurs les uns des autres. Ils utilisent des services métier ou des événements explicitement définis.

Exemples à respecter :
- Suspension d’un propriétaire : service de compte → règles de disponibilité/annonces et visites concernées → notifications → audit.
- Retrait d’une annonce : service de modération → conséquences de visite prévues par le domaine → notification → audit.
- Ticket de fraude : support → escalade vers signalement/modération → décision dans le domaine compétent → retour d’information au demandeur dans les limites de confidentialité.

Les traitements transversaux doivent être transactionnels lorsque nécessaire, idempotents lorsque rejouables, et traçables.

## 9. Décisions de conservation / adaptation / complément

| Élément | Décision phase 1 |
|---|---|
| `AdminDashboardController` / `AdminDashboardService` | Conserver, enrichir les indicateurs immobiliers après définition canonique. |
| `AdminUserController` | Conserver, compléter les vues locataire/propriétaire et l’historique. |
| `AdminListingController` / `AdminListingService` | Conserver et adapter la modération. |
| `AdminListingReviewController` | Conserver ; compléter le périmètre de modération des avis si requis. |
| `VisitController` / `VisitService` / historique | Conserver ; ajouter une façade de supervision admin sans deuxième service. |
| `AdminAccessController` / `CheckAdminPanelAccess` | Conserver et auditer en priorité les divergences de permissions. |
| `AdminAuditController` | Conserver ; vérifier intégrité, portée et permission d’export. |
| Notifications / campagnes | Conserver ; contrôler audiences, préférences et canaux réellement actifs. |
| FAQ / catégories / documents légaux / bannières | Conserver et adapter au contexte immobilier. |
| Vendeurs / KYC | Adapter seulement après audit des dépendances et de la pertinence du KYC propriétaire. |
| Produits / commandes / stocks / promotions / paiements commerciaux | Héritage SHOPPRO ; laisser sous leur feature flag et décider après audit. |
| Rapports de vente | Ne pas les rebaptiser ; remplacer par de vraies agrégations immobilières. |
| Support tickets | Réutiliser les modèles/services ; ajouter une inbox et des autorisations administratives dédiées. |

## 10. Sécurité transversale

- Authentification Sanctum et compte actif pour les routes administratives.
- Permission par opération ; contrôle de ressource et de périmètre à chaque accès.
- FormRequests pour validation ; Policies/services pour autorisation et règles métier.
- Ne jamais faire confiance à un rôle, statut, montant, identifiant d’acteur ou permission fournis par Flutter.
- Motif requis pour suspension, refus, retrait et intervention exceptionnelle.
- Historiser acteur, date, ressource, décision et motif sans journaliser les secrets.
- Protéger les documents privés de vérification et les pièces jointes.
- Séparer consultation, mutation, export et gestion des privilèges.
- Interdire l’auto-élévation ; empêcher un agent de modifier ses propres privilèges.
- Faire appliquer rapidement la révocation de rôle/permission côté serveur.
- Confirmer les actions à fort impact et envisager une double validation selon la politique métier.

## 11. Matrice opérationnelle centrale

| Domaine | Module | Opérations principales | Permission cible indicative | État |
|---|---|---|---|---|
| Vue générale | Dashboard | Consulter indicateurs/activité | `admin.dashboard.view` | Partiel |
| Utilisateurs | Locataires | Consulter/rechercher/suspendre | `admin.users.view`, `admin.users.suspend` | Partiel |
| Utilisateurs | Propriétaires | Consulter/suspendre | `admin.owners.view`, `admin.owners.suspend` | À aligner |
| Utilisateurs | Vérifications | Examiner/décider | `admin.owners.verify` | KYC hérité conditionnel |
| Gestion immobilière | Annonces | Consulter/modérer/historiser | `admin.listings.view`, `admin.listings.moderate` | Partiel actif |
| Gestion immobilière | Visites | Superviser/contester/historiser | `admin.visits.view`, `admin.visits.resolve_disputes` | API admin à créer |
| Gestion immobilière | Avis | Consulter/modérer | `admin.reviews.view`, `admin.reviews.moderate` | Signalements partiels |
| Gestion immobilière | Signalements | Examiner/résoudre | permission dédiée à définir | Signalements avis existants |
| Assistance | Tickets | Consulter/répondre/résoudre | `admin.support.view`, `admin.support.manage` | Inbox admin à créer |
| Assistance | Notifications/campagnes | Consulter/gérer/diffuser | `admin.notifications.*` | Routes existantes à vérifier |
| Contenu | FAQ | Créer/modifier/publier | `admin.content.manage` | Actif |
| Contenu | Documents légaux | Versionner/approuver/publier | permissions dédiées à aligner | Actif |
| Contenu | Bannières | Gérer/planifier | `admin.banners.view/manage` | Actif |
| Sécurité | Personnel | Gérer les agents | `admin.security.staff.manage` | Contrôleur existant, politique à clarifier |
| Sécurité | Permissions | Attribuer/retirer | `admin.security.permissions.manage` | Contrôleur existant, divergence middleware |
| Sécurité | Paramètres | Consulter/modifier | `admin.settings.view/update` | Actif |
| Sécurité | Audit | Consulter/exporter | `admin.security.audit.view/export` | Actif, vérifier attribution export |
| Rapports | Activité/qualité/performance | Analyser/exporter | `admin.reports.view/export` | À construire côté immobilier |

## 12. Ordre d’exécution des phases suivantes

1. Finaliser l’inventaire des rôles et la matrice des permissions réelles.
2. Résoudre les divergences entre seeders, migrations, middleware, contrôleurs et tests.
3. Compléter le catalogue API : visites admin, inbox support, rapports immobiliers, détails de vérification propriétaire.
4. Définir les contrats de pagination, filtres, statuts, erreurs et transitions.
5. Centraliser les destinations et permissions dans Flutter.
6. Faire correspondre chaque écran à une route et une opération réellement disponibles.
7. Implémenter les domaines par ordre de priorité et réutiliser les services métier.
8. Exécuter les tests Laravel/Flutter et les contrôles de sécurité sur chaque phase.

## 13. Critères d’acceptation de la phase 1

- [x] Les sept domaines sont définis.
- [x] Les modules et frontières métier sont explicités.
- [x] Les rôles actuellement seedés sont séparés des profils cibles proposés.
- [x] Les permissions existantes et les écarts principaux sont documentés.
- [x] Les routes API observées sont distinguées des routes manquantes.
- [x] Les écrans Flutter existants sont distingués des écrans cibles.
- [x] Les composants SHOPPRO à conserver, adapter ou laisser conditionnels sont identifiés.
- [x] Les règles de sécurité et les contrats attendus sont documentés.
- [ ] Revue humaine des décisions métier et validation de la matrice cible.
- [ ] Exécution locale des tests automatisés (ce travail documentaire n’exécute pas les suites Laravel/Flutter).

## 14. Limites de cette livraison documentaire

Cette phase ne prétend pas rendre opérationnels les modules qui ne possèdent pas encore d’API ou d’écran. Elle ne modifie pas les routes, permissions, migrations, services ni écrans de production. Les constats sont fondés sur la branche `logefacile-phase-1` auditée le 19 décembre 2026. Les phases suivantes devront revalider les chemins et contrats avant toute modification du code.

Références de conception : Flutter App Architecture, Flutter Navigation and Routing, OWASP Logging Cheat Sheet.


---

## 15. Matrice de traçabilité détaillée — contrôle de clôture de la phase 1

Cette section complète la matrice synthétique de la section 11. Elle donne, pour chaque capacité, le chemin technique actuellement observé et la preuve attendue. Les noms de tests ci-dessous sont des scénarios d’acceptation à couvrir ; ils ne prétendent pas être des classes de tests déjà présentes.

### 15.1 Opérations reliées au code existant

| Domaine / opération | Contrat API observé | Backend observé | Permission / garde observée | Flutter observé | Preuve attendue / statut |
|---|---|---|---|---|---|
| Vue générale — lire les indicateurs | `GET /api/v1/admin/dashboard` | `AdminDashboardController@index` → `AdminDashboardService::dashboard` → `User`, `Listing` | `auth:sanctum`, `user.active`, `admin.panel`; le middleware associe actuellement `dashboard` à `admin.reports.view` | `LogeFacileAdminDashboardScreen`, onglet `_OverviewTab`; `LogeFacileAdminApi.dashboard()`; Provider `loadAll()` | Vérifier compteurs, rôles canoniques, données vides et permission. **Actif mais limité à huit compteurs.** |
| Utilisateurs — lister/rechercher/filtrer | `GET /api/v1/admin/users` | `AdminUserController::index`, requête Eloquent et pagination | `admin.users.view` via `admin.panel` | Onglet `_UsersTab`; `LogeFacileAdminApi.users()` | Tests pagination, filtres, rôles, statuts, absence de fuite de données. **Actif ; payload encore marqué par des agrégats commerce historiques.** |
| Utilisateurs — consulter le détail | `GET /api/v1/admin/users/{id}` | `AdminUserController::show` | `admin.users.view` | Une ancienne destination `AdminUserDetailScreen` existe dans le générateur ; aucun appel correspondant n’est exposé par `LogeFacileAdminApi` actuel | Vérifier isolation, données sensibles et contrat mobile. **API existante ; raccordement au nouveau flux admin à confirmer.** |
| Utilisateurs — activer/désactiver | `POST /api/v1/admin/users/{id}/activate`, `POST /api/v1/admin/users/{id}/deactivate` | `AdminUserController` | `admin.users.update` selon le mapping middleware | Actions de l’onglet utilisateurs via Provider et Repository | Tests autorisé/refusé, acteur non modifiable lui-même si règle applicable, audit et actualisation. **Flux mobile présent.** |
| Utilisateurs — suspendre/bannir/restaurer/changer le rôle | Sous-routes `/users/{id}/suspend`, `unsuspend`, `ban`, `unban`, `restore`, `role` | `AdminUserController` | Permissions dédiées `admin.users.suspend`, `ban`, `restore`, `manage_roles` selon action | Anciennes destinations admin ; pas toutes intégrées au nouveau Provider | Tests de motif, privilèges, auto-élévation, audit, révocation. **API présente ; parcours Flutter unifié non confirmé.** |
| Annonces — liste et détail | `GET /api/v1/admin/annonces`, `GET /api/v1/admin/annonces/{listing}` | `AdminListingController` → `AdminListingService` et modèle Listing | `admin.listings.view` | Onglet `_ListingsTab`, `AdminListingDetailScreen`, Provider/Repository/API | Tests pagination, filtres, isolation, annonces supprimées/retirées. **Actif.** |
| Annonces — modération | `PATCH /api/v1/admin/annonces/{listing}/moderation` | `AdminListingController::moderate` → `AdminListingService` | `admin.listings.manage` actuellement ; cible à distinguer en `admin.listings.moderate` après migration compatible | Dialogue de modération depuis `_ListingsTab`, `LogeFacileAdminApi.moderateListing()` | Tests transitions autorisées, motif, état concurrent, audit et absence de confusion disponibilité/modération. **Actif, convention de permission à aligner.** |
| Avis — signalements | `GET /api/v1/admin/listing-review-reports`, `POST /api/v1/admin/listing-review-reports/{report}/resolve` | `AdminListingReviewController::reports/resolve`, `ListingReviewReport`, `Review`, transaction et verrouillage | Permission historique `moderate-review` | Ancienne route `AdminReviewsScreen` ; le nouveau `LogeFacileAdminApi` n’expose pas ces opérations | Tests résolution idempotente, conflit 409, décision hide/publish, historique et accès. **API signalements active ; intégration dans l’administration LogeFacile actuelle à compléter.** |
| Personnel, rôles et permissions | Familles `/api/v1/admin/access/permissions`, `staff-role`, `roles`, `staff` | `AdminAccessController` | Le middleware bloque actuellement les chemins `access/*` pour le personnel avant le mapping de permission ; les accès GET/PUT de certaines routes sont aussi mappés à `admin.users.manage_permissions` | Destination historique `AdminAccessScreen` ; navigation centralisée non établie | Tests matrice admin/admin_staff, moindre privilège, non-auto-élévation, séparation lecture/écriture. **API présente ; politique à clarifier avant toute délégation.** |
| Audit — consulter/exporter | `GET /api/v1/admin/audit/logs`, `security`, `technical`, `logs/export` | `AdminAuditController` | `admin.audit.view`, `admin.audit.export` selon route ; existence/attribution du droit export à vérifier au registre complet | `AdminAuditScreen` historique | Tests confidentialité, filtrage, export autorisé, absence de secrets. **API et écran identifiés ; matrice des permissions à vérifier.** |
| Paramètres — lire/modifier/historiser | Famille `/api/v1/admin/settings` | `AdminSettingController` | `admin.settings.view`, `admin.settings.update` | `AdminSettingsScreen` | Tests typage, validation, historique, secrets jamais retournés. **Actif ; couverture écran/API à contrôler par opération.** |
| FAQ et catégories | Familles `/api/v1/admin/faqs`, `/api/v1/admin/faq-categories` | `AdminFaqController`, `AdminFaqCategoryController` | Permissions FAQ dédiées dans le middleware, notamment publication/gestion | `AdminFaqScreen` historique | Tests publication, ordre, validation, accès public uniquement aux contenus publiés. **API et écran identifiés.** |
| Documents légaux | Famille `/api/v1/admin/legal-documents` et transitions de version/revue/publication | `AdminLegalDocumentController` | Permissions légales d’approbation/publication distinctes | `AdminLegalScreen` historique | Tests version, approbation, publication, dépublication et conservation des versions. **API et écran identifiés.** |
| Bannières | Famille `/api/v1/admin/banners` | `AdminBannerController` | `admin.banners.view`, `admin.banners.manage` | `AdminBannersScreen` et formulaire historique | Tests média, MIME/taille, période, audience, URL et publication. **API et écran identifiés.** |
| Notifications et campagnes | Familles `/api/v1/admin/notifications` et `/api/v1/admin/notifications/campaigns` | `AdminNotificationController`, `AdminNotificationCampaignController` | `admin.notifications.manage`, `admin.notifications.broadcast` selon action | `AdminNotificationsScreen`, `AdminNotificationCampaignsScreen` | Tests audiences canoniques, préférences, programmation, échecs, annulation et journalisation. **API et écrans historiques identifiés.** |

### 15.2 Capacités cibles sans contrat administratif confirmé

| Domaine / opération cible | État API à la clôture de l’audit | Service métier à réutiliser / examiner | Écran Flutter cible | Critères de test avant mise en production |
|---|---|---|---|---|
| Supervision administrative des visites | Aucune route `/api/v1/admin/visits` confirmée ; les routes actuelles sont locataire `/me/visits` et propriétaire `/owner/visits` | `VisitService`, `VisitStatusHistory`, modèle `Visit` | `AdminVisitsScreen`, détail et historique | Permission de lecture, filtres/pagination, IDOR/BOLA, statuts canoniques, aucune mutation arbitraire, motif et audit des interventions exceptionnelles |
| Inbox administrative de support | Routes utilisateur `/api/v1/support/tickets` ; aucune inbox admin confirmée | `SupportTicketController`, `TicketMessageController`, modèles et transitions réellement existants à examiner | `SupportInboxScreen`, détail ticket | Cloisonnement agent/ticket, auteur et visibilité des messages, pièces jointes privées, transitions valides, audit |
| Vérification des propriétaires | KYC historique conditionné par `legacy.commerce_enabled` ; ne pas supposer qu’il s’agit déjà du KYC propriétaire | `AdminKycController` et modèle/document KYC à auditer | Écran de vérification propriétaire à adapter | Accès privé aux documents, décision motivée, historique, séparation KYC/modération annonce |
| Rapports immobiliers | Routes de rapports historiques majoritairement commerce/financières ; aucun catalogue immobilier complet confirmé | Sources Listing, Visit, Review, Ticket et services d’agrégation à définir | Écrans activité, qualité et performance | Définition de chaque KPI, période/filtres, agrégation serveur, permission export distincte, aucune réutilisation des ventes/commandes/stocks |
| Activités récentes du dashboard | Flux d’activité admin unifié non confirmé | Événements métiers/audit existants, sans lire arbitrairement tous les journaux | Section activité récente | Pagination, horodatage, masquage des données sensibles, filtrage par permission |
| Gestion détaillée des propriétaires | La liste utilisateurs supporte les rôles `owner` et `seller`, mais l’expérience propriétaire n’est pas isolée dans la nouvelle API admin | `AdminUserController`, relations Listing/Visit/Review, vérification à part | `OwnersScreen`, `OwnerDetailScreen` | Scoping, agrégats immobiliers exacts, absence d’exposition de données privées non nécessaires |

### 15.3 Constat technique complémentaire à ne pas masquer

1. `AdminUserController` charge encore des agrégats de commandes, dépenses et favoris commerciaux (`orders`, `total_spent`). Ces champs sont hérités de SHOPPRO et doivent être retirés/adaptés dans une phase d’implémentation, après vérification des consommateurs API. Ils ne doivent pas être présentés comme des indicateurs propriétaires/locataires.
2. `AdminDashboardService` compte les rôles `seller` avec `owner` et `client` avec `tenant`. La compatibilité historique est explicite, mais les KPI doivent distinguer les rôles canoniques et les alias sans double comptage.
3. Le middleware possède un traitement spécial pour `access/*`, le dashboard utilise `admin.reports.view`, les signalements d’avis utilisent `moderate-review`, et l’export audit utilise une permission à vérifier dans le seeder. Ces divergences ne doivent pas être « corrigées » par simple renommage : la migration doit préserver les comptes et affectations existants.
4. La navigation Flutter comporte un nouveau dashboard spécialisé de trois onglets et des routes admin historiques. Une destination présente dans `RouteGenerator` n’est pas une preuve qu’elle est reliée au bon contrat API ou qu’elle est accessible selon une permission précise.
5. Le générateur de routes applique un guard admin aux routes `/admin...` non désactivées ; ce garde Flutter améliore l’UX mais ne remplace jamais le middleware Laravel.

### 15.4 Matrice des preuves et tests à exécuter lors des phases d’implémentation

| Domaine | Tests backend minimum | Tests Flutter minimum | Contrôle de sécurité minimum |
|---|---|---|---|
| Dashboard | Agrégats canoniques, filtres de période, valeurs nulles, cohérence liste/compteur | chargement, erreur, vide, actualisation, navigation depuis cartes | permission dashboard dédiée et agrégats sans données privées |
| Utilisateurs/propriétaires | pagination, filtres, mutations, motifs, audit, rôles | liste/détail, états, confirmations, actualisation | IDOR, séparation rôles, auto-élévation, champs sensibles |
| Annonces | états publication/disponibilité/modération, transitions, historique | recherche, filtres, détail, décision et motif | accès par permission, contrôle ressource, concurrence |
| Visites | toutes transitions canoniques, historique, retards et contestations | filtres, détail, chronologie, états | accès lecture transversal strictement autorisé, intervention limitée et auditée |
| Avis/signalements | résolution, conflit, conservation avis, statut signalement | liste, détail, décision, erreurs | permission dédiée, intégrité du dossier, aucune suppression arbitraire |
| Support | transitions réelles, messages, pièces jointes, clôture/réouverture si supportées | inbox, détail, réponse, états | isolation ticket, confidentialité des pièces jointes et messages |
| Notifications/campagnes | audiences, préférences, programmation, idempotence, erreurs | création, aperçu, statut et annulation | droit broadcast séparé, protection anti-abus |
| Contenu | validation, versions, publication, médias | formulaires, aperçu, historique | droits de publication distincts, validation MIME/URL |
| Sécurité/audit | attribution, révocation, journal, export | personnel, permissions, confirmation, audit | anti-auto-élévation, séparation des tâches, intégrité des journaux |
| Rapports | KPI de référence, bornes de dates, agrégats, limites, export | filtres, graphiques, pagination/export | données agrégées, export séparément autorisé |

### 15.5 Décisions de référence retenues pour éviter les ambiguïtés

- Les sept domaines de la section 2 constituent l’organisation fonctionnelle stable de l’administration.
- Les six profils de la section 4.2 sont des profils métier cibles ; ils ne deviennent pas automatiquement des rôles techniques dans la base.
- Les permissions de la section 5.2 sont des conventions cibles ; le code continue d’appliquer les permissions existantes tant qu’une migration compatible n’a pas été réalisée.
- Les routes d’exemple de la section 6 et les écrans cibles de la section 7 ne sont pas des contrats déjà livrés.
- Les routes commerciales restent conditionnées par `legacy.commerce_enabled` et ne doivent pas être renommées en fonctionnalités immobilières.
- Les modules visites admin, inbox support et rapports immobiliers sont des travaux de phases ultérieures.
- Le backend conserve l’autorité sur les droits, les statuts, les transitions, les motifs, les données et l’audit.

### 15.6 Vérification automatisée du commit documentaire

Pour le commit documentaire de cette phase, les workflows GitHub Actions déclenchés sur les commits de tête des PR ont terminé avec succès :

| Dépôt | Workflow | Run | Contrôles annoncés par les étapes |
|---|---|---:|---|
| API | LogeFacile API complete integration | `50477240623` | Installation PHP, préparation, validation des routes, suite de régression Laravel complète |
| API | Laravel quality checks | `50477240599` | Migrations et seed MariaDB 10.4, tests Laravel |
| Mobile | LogeFacile Mobile complete integration | `50477243846` | Installation Flutter, `flutter analyze`, suite de régression complète |
| Mobile | Flutter quality checks | `50477243911` | Analyse et tests Flutter |

Ces exécutions attestent que les arbres de code testés sur les commits correspondants passent les workflows cités. Elles ne signifient pas que les modules cibles non encore développés sont déjà testés ou fonctionnels.

### 15.7 Critères de clôture documentaires — état après complément

- [x] Sept domaines et frontières métier définis.
- [x] Modules et responsabilités décrits.
- [x] Rôles techniques existants distingués des profils cibles.
- [x] Permissions existantes distinguées des permissions proposées.
- [x] Routes API existantes et absentes séparées.
- [x] Composants Laravel et services existants associés aux capacités confirmées.
- [x] Écrans, providers et clients API Flutter actuels associés aux capacités confirmées.
- [x] Écarts entre API, permissions et navigation explicités.
- [x] Capacités futures associées à des services à réutiliser, écrans cibles et tests d’acceptation.
- [x] Héritage SHOPPRO et dépendances commerciales signalés sans suppression aveugle.
- [x] Règles de sécurité, de confidentialité, d’audit et de non-auto-élévation précisées.
- [x] Workflows CI du commit documentaire API et Mobile vérifiés en succès.
- [x] Identité des deux documents à vérifier après synchronisation finale.
- [ ] Tests fonctionnels des modules cibles : hors périmètre de la phase 1, à exécuter lors de leur implémentation.
- [ ] Validation métier finale des responsabilités des profils délégués : la présente référence conserve ces profils comme proposition et ne prétend pas disposer d’une approbation métier indépendante.

**Conclusion de phase :** la définition fonctionnelle et la traçabilité documentaire sont complétées au niveau d’audit possible sur les branches de référence examinées. La phase 1 ne livre pas les modules futurs ; elle donne une base vérifiable pour les phases d’implémentation. La fusion de ce livrable documentaire ne doit pas être interprétée comme une certification de fonctionnalités administratives non encore construites.
