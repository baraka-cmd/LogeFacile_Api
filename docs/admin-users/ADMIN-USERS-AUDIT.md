# Phase 5 — Audit et décisions d’architecture du module utilisateurs

## 1. Portée

Ce document décrit l’implémentation de la Phase 5 sur le module administratif existant. Le périmètre est la gestion d’un compte commun, avec un profil métier locataire ou propriétaire. Il ne crée pas deux modules de comptes indépendants et ne réintroduit pas les statistiques commerciales de SHOPPRO.

La branche de travail est `feat/phase-5-admin-user-management`, basée sur `logefacile-phase-1`.

## 2. Éléments réutilisés

- `AdminUserController` et les routes administratives existantes.
- Le modèle `User`, ses relations `roles`, `profile`, `listings`, `listingFavorites`, `visitsAsTenant` et `visitsAsOwner`.
- Le registre central `RolesAndPermissionsSeeder` et `CheckAdminPanelAccess`.
- `AdminLog` pour les décisions administratives.
- Sanctum et le mécanisme serveur de révocation des tokens.
- Les modèles immobiliers existants : `Listing`, `Visit`, `ListingFavorite`, `ListingReview`, `ListingReviewReport`.
- `SupportTicket` pour les tickets associés à un utilisateur.

Le service ajouté `AdminUserService` centralise les requêtes de liste et les compteurs/collections d’activité. Il ne remplace pas les services métiers existants de visites, annonces, avis ou support.

## 3. Modèle métier réel

### Identité commune

Le compte reste un enregistrement `User`. Les informations de profil sont conservées dans `UserProfile`.

### Profil métier

- `owner` : propriétaire.
- `tenant` : locataire.
- `seller` et `client` sont reconnus uniquement comme alias historiques respectifs de propriétaire et locataire pendant la transition des anciens comptes.

Le profil métier est distinct des rôles administratifs `admin` et `admin_staff`. Le changement de profil métier n’accorde jamais un rôle administratif.

### Statut administratif

Les états utilisés sont ceux déjà présents dans le projet : `active`, `deactivated`, `suspended` et `banned`. Le filtre administratif ajoute `deleted` uniquement pour exposer les comptes Soft Deletes. La restauration d’un compte le remet en état désactivé ; elle ne le réactive pas.

### Dernière connexion

`last_login_at` est utilisé lorsqu’il est renseigné. Aucune date de dernière activité fiable n’est déduite de `updated_at` : `last_activity_at` est renvoyé à `null` tant qu’un vrai mécanisme d’activité n’existe pas.

## 4. Liste, recherche, filtres et pagination

Route : `GET /api/v1/admin/users`.

Paramètres validés :
- `search` : nom, email, téléphone ou identifiant numérique exact ;
- `profile_type` : `owner` ou `tenant` ;
- `role` : rôle existant, distinct du profil métier ;
- `status` : actif, inactif/désactivé, suspendu ou banni ;
- `needs_attention` ;
- `sort_by` : liste blanche `id`, `created_at`, `name`, `email`, `last_login_at` ;
- `sort_direction` : `asc` ou `desc` ;
- `page` et `per_page` (1 à 50).

La recherche et les filtres sont appliqués à la requête Eloquent avant la pagination. Si une saisie numérique correspond à un identifiant existant, cet identifiant exact est prioritaire ; sinon la recherche textuelle s’applique. Pour les téléphones, le serveur compare également une version normalisée des chiffres, sans espaces, parenthèses, tirets ni signe plus, sans réécrire les données stockées. La réponse expose `total`, `count`, `per_page`, `current_page`, `last_page` et `has_more`.

### Définition de « nécessite une intervention »

La catégorie est volontairement limitée à des signaux réels disponibles :
- ticket de support de l’utilisateur avec statut `open`, `pending` ou `reopened` ;
- signalement d’avis lié à un propriétaire avec statut `open` ou `pending`.

Les rôles historiques seller/client sont reconnus respectivement comme alias owner/tenant, y compris dans la visibilité publique des annonces. Le projet ne possède pas encore de workflow de vérification administrative du propriétaire ni de relation normalisée « alerte de sécurité de compte ». Ces situations ne sont donc pas inventées ni ajoutées artificiellement au filtre.

## 5. Fiche détaillée et activité immobilière

Route : `GET /api/v1/admin/users/{id}`.

La fiche contient les données communes, le profil métier et les compteurs correspondants.

### Propriétaire
- annonces totales, publiées, disponibles, louées et retirées ;
- visites reçues, en attente, confirmées et terminées ;
- avis publiés et avis signalés ;
- tickets de support.

### Locataire
- favoris de logements ;
- visites demandées, en attente, confirmées, terminées et annulées/rejetées/expirées ;
- avis publiés et avis signalés ;
- tickets de support.

Les compteurs sont agrégés sur les relations du compte ciblé. Ils ne sont pas confondus avec des listes individuelles.

### Listes détaillées paginées

Route : `GET /api/v1/admin/users/{id}/activity?section=visits|reviews|favorites|support`.

La permission `admin.users.view_activity` est obligatoire. Les requêtes sont limitées au compte ciblé, paginées côté serveur et ne renvoient que les champs nécessaires. Les favoris d’un compte qui n’est pas locataire renvoient une collection vide.

## 6. Création et modification

### Création

Route : `POST /api/v1/admin/users`.

La création administrative accepte uniquement un profil `owner` ou `tenant`. Elle ne permet pas de créer un administrateur ou un membre du personnel.

Aucun mot de passe permanent n’est choisi par l’administrateur. Le serveur génère un secret aléatoire non communiqué et déclenche le mécanisme Laravel de lien de réinitialisation/définition du mot de passe. La réponse indique explicitement si l’envoi du lien a réussi.

### Modification

Route : `PUT /api/v1/admin/users/{id}`.

Liste blanche : nom, email, téléphone, pays, ville, adresse et avatar. Une modification d’email invalide `email_verified_at`. Le statut, les rôles, les permissions, l’identifiant et le mot de passe ne sont pas modifiables par cette route.

La suppression d’avatar est explicite via `remove_avatar` et ne peut pas être combinée à l’envoi d’un nouvel avatar dans la même requête.

## 7. Rôles et protection du personnel

Route : `PUT /api/v1/admin/users/{id}/role`.

Seuls les profils métier `owner` et `tenant` sont acceptés. Les rôles métier historiques sont remplacés de manière transactionnelle ; les rôles administratifs ne sont jamais attribués par cette opération.

Un membre du personnel ne peut pas modifier un compte `admin` ou `admin_staff`. La permission `admin.users.manage_roles` est contrôlée côté serveur.

## 8. Statuts, sessions et dernier administrateur

Les actions passent par des routes explicites :
- `POST /users/{id}/activate`
- `POST /users/{id}/deactivate`
- `POST /users/{id}/suspend`
- `POST /users/{id}/unsuspend`
- `POST /users/{id}/ban`
- `POST /users/{id}/unban`
- `POST /users/{id}/restore`
- `DELETE /users/{id}`

La suspension exige un motif et accepte une durée ou une date de fin ; l’absence de date de fin représente une suspension sans échéance. Une suspension à échéance est restaurée côté serveur lorsque l’utilisateur revient après expiration et que le contrôle d’accès/authentification s’exécute ; les anciens tokens ayant été révoqués, il doit se réauthentifier. Le bannissement exige un motif.

Les transitions de statut, la révocation des tokens et le journal d’audit sont traités dans une transaction. Les opérations qui peuvent retirer un administrateur opérationnel verrouillent les lignes des comptes administrateurs dans un ordre stable et vérifient qu’il en restera au moins un. L’acteur ne peut pas désactiver, suspendre ou bannir son propre compte.

La révocation Sanctum est faite côté serveur ; supprimer le token local Flutter n’est pas considéré comme suffisant.

### Conséquences explicites pour les annonces et visites

Le scope immobilier `Listing::visibleToPublic()` exige un propriétaire actif avec `account_status=active` (ou ancien statut nul) et un rôle owner. Une désactivation, suspension ou un bannissement retire donc immédiatement ses annonces du catalogue public et empêche de nouvelles demandes de visite via `VisitService::request()`. Les annonces restent dans leur état métier publié/disponible : aucune publication ou suppression n’est déclenchée par l’action sur le compte. Après activation, seules les annonces qui sont toujours publiées, disponibles et non bloquées par la modération redeviennent visibles. Les annonces retirées par modération ne sont pas republiées.

Les visites déjà créées ne sont pas automatiquement annulées par une restriction du compte. Elles restent historisées et doivent être traitées via le workflow de visites/support ; la restriction empêche le propriétaire de répondre tant que son compte n’est pas réactivé. Cette décision évite de supprimer silencieusement des engagements existants.

La restauration Soft Deletes remet le compte en état désactivé. Elle ne republie aucune annonce et ne réactive pas automatiquement les visites.

## 9. Journal d’audit et confidentialité

Les décisions importantes sont enregistrées dans le journal `AdminLog` existant : création, modification, changement de profil métier, avatar, activation, désactivation, suspension, levée de suspension, bannissement, levée de bannissement, suppression et restauration.

L’historique de la fiche est limité à 30 entrées et n’est exposé qu’aux administrateurs ou aux acteurs possédant `admin.audit.view`. Les données avant/après sont filtrées sur une liste blanche ; les mots de passe, tokens, documents et coordonnées ne sont pas ajoutés à cet historique.

Permissions de visibilité ajoutées au registre central :
- `admin.users.view_contact` : email et téléphone ;
- `admin.users.view_sensitive` : date de naissance, genre, adresse privée et motifs sensibles ;
- `admin.users.view_activity` : listes d’activité métier ;
- `admin.users.activate` et `admin.users.deactivate` : actions distinctes.

L’administrateur principal conserve le bypass administratif déjà prévu par le modèle de rôles.

## 10. Limites explicites

- Aucun statut de vérification propriétaire n’est affiché, car aucun workflow immobilier correspondant n’a été confirmé dans le schéma actuel.
- `last_activity_at` reste indisponible tant qu’il n’existe pas de mesure fiable.
- Le filtre « nécessite une intervention » utilise uniquement les tickets de support ouverts/en attente/réouverts et les signalements d’avis ouverts/en attente.
- La liste de support affichée dans la fiche concerne les tickets de l’utilisateur ; elle ne remplace pas la future boîte de réception générale du support.
- Aucun compteur de commande, de panier, de vente ou de dépense SHOPPRO n’est renvoyé par le module utilisateurs.

## 11. Tests ajoutés

`tests/Feature/AdminUserManagementTest.php` couvre notamment :
- recherche par nom, téléphone et identifiant ;
- filtres combinés profil/statut ;
- rejet des filtres et colonnes de tri inconnus ;
- remplacement du profil métier sans attribution de rôle administratif ;
- révocation de sessions lors d’une suspension ;
- création avec lien de définition du mot de passe ;
- liste blanche de modification ;
- historique conditionné par permission ;
- retrait du catalogue public des annonces d’un propriétaire désactivé, puis retour contrôlé après activation ;
- protection transactionnelle du dernier administrateur opérationnel ;
- masquage des coordonnées ;
- activité paginée et permission dédiée.

Validation CI confirmée : les workflows Laravel quality, review quality, complete integration, search API, owner listings, profile regression et public catalog quality gate sont tous terminés avec succès sur le commit validé.
