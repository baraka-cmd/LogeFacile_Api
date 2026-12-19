# Architecture des accès administratifs LogeFacile

## Autorité de décision

Laravel reste l'autorité de sécurité. Flutter ne fait que présenter les capacités reçues de l'API ; masquer un bouton ou une page ne protège jamais une route.

## Chaîne de contrôle

1. Sanctum authentifie la requête.
2. Le compte doit être actif et autorisé à accéder à l'application.
3. Le périmètre administratif est réservé au rôle système actif `admin` ou au marqueur `admin_staff`.
4. `CheckAdminPanelAccess` associe la route et la méthode HTTP aux permissions canoniques attendues.
5. `CheckAdminPermission` vérifie les permissions déclarées explicitement par les routes qui l'utilisent.
6. Une Policy ou un contrôle métier doit encore protéger l'objet ciblé lorsque l'autorisation dépend de la ressource.
7. Le Controller délègue au service métier existant et journalise les opérations sensibles.
8. Les Resources exposent uniquement les données nécessaires.

## Composants conservés

- `AdminAccessController` : personnel, rôles, permissions, affectations et historique des changements d'accès.
- `CheckAdminPanelAccess` : entrée du périmètre administratif et résolution route/méthode.
- `CheckAdminPermission` : permission explicite, catalogue connu et appartenance au personnel.
- `AdminPermissionCatalog` : source centrale des identifiants, libellés, domaines, actions, sensibilité, attribution et héritage.
- `AdminAuditController` : consultation des traces existantes.
- `AdminUserController` : protections déjà présentes sur les comptes administrateurs et le dernier administrateur opérationnel.

Aucune deuxième bibliothèque RBAC n'est introduite.

## Résolution des droits

Les permissions effectives viennent des permissions actives des rôles actifs affectés à l'utilisateur. L'audit des modèles/migrations n'a pas identifié de pivot de permissions directes par utilisateur : les droits sont donc dérivés des rôles. Le `UserResource` existant expose déjà les rôles actifs et l'union des permissions actives ; aucun endpoint parallèle de capacités n'a été ajouté. Le rôle `admin_staff` identifie le périmètre personnel mais n'accorde aucun accès universel. Un rôle personnalisé regroupe uniquement les permissions qui lui sont attribuées.

Le rôle `admin` conserve son privilège principal, après vérification de l'état actif du compte. Les opérations de gestion des rôles et permissions restent réservées à l'administrateur principal.

## Compatibilité historique

Pendant la transition, certaines routes acceptent un identifiant canonique ou un ancien identifiant déjà utilisé. Les anciens identifiants restent connus mais ne sont pas nécessairement attribuables. Ils ne sont pas convertis automatiquement en droits commerciaux LogeFacile.

## Modifications concurrentes

Les rôles possèdent un `lock_version`. Les modifications de permissions du rôle `admin_staff` et des rôles personnalisés transmettent `expected_version`, verrouillent la ligne avec `lockForUpdate()`, puis incrémentent la version. Une version périmée reçoit HTTP 409 `STALE_ROLE_VERSION`.

## Données historiques

Les permissions non attribuables, inactives ou inconnues déjà liées à un rôle sont retournées avec leurs métadonnées et conservées lors d'une mise à jour. Le client ne peut pas les ajouter ; il ne transmet que les permissions actives et attribuables. Leur retrait nécessite une migration explicite et auditée.
