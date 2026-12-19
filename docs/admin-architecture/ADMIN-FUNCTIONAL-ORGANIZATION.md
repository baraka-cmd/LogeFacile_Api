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
