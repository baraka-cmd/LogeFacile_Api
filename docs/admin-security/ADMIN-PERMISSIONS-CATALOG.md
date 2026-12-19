# Catalogue des permissions administratives LogeFacile

## Source de vérité

Le catalogue est défini dans `config/admin_permissions.php` et lu via `App\\Support\\AdminPermissionCatalog`.

Il décrit uniquement les autorisations administratives. Les permissions métier génériques héritées (par exemple `read-listing`) restent distinctes et ne sont pas automatiquement converties.

Chaque entrée contient :

- `label` : libellé fonctionnel ;
- `group` : domaine ;
- `action` : opération ;
- `sensitivity` : `normal`, `high` ou `critical` ;
- `assignable` : autorisée ou non dans l'éditeur de rôles ;
- `legacy` : identifie les permissions de commerce historiques à examiner.

## Règles

- Une permission inconnue est refusée.
- Une permission reconnue n'est pas nécessairement attribuable.
- Les rôles et affectations restent stockés dans les tables existantes.
- L'administrateur principal conserve son privilège après vérification de l'état actif du compte.
- Les routes `access/*` restent réservées à l'administrateur ; un membre du personnel ne peut pas modifier son propre rôle ni s'attribuer un droit supérieur.
- Les permissions de lecture, de mutation et les permissions sensibles restent distinctes lorsqu'elles existent dans le code.
- Une permission `legacy` n'est ni supprimée ni renommée automatiquement.

## Permissions canoniques introduites

- `admin.dashboard.view` : consultation du tableau de bord ; `admin.reports.view` reste un fallback temporaire pour les rôles historiques.
- `admin.listing_reviews.view` et `admin.listing_reviews.moderate` : séparation lecture/modération des signalements d'avis ; `moderate-review` reste un fallback historique, non attribuable.
- `admin.notifications.view` : lecture des notifications ; `admin.notifications.manage` conserve la compatibilité historique et autorise toujours les mutations.
- `admin.content.view` et `admin.content.manage` : lecture et mutation des FAQ/documents légaux ; les droits spécifiques `admin.legal.approve`, `admin.legal.publish` et `admin.faq.publish` restent distincts.

La migration `2026_12_19_124200_add_canonical_admin_permissions.php` ajoute les six permissions sans réécrire les affectations existantes. Les middlewares acceptent les anciens droits comme fallback pendant la transition. Le rollback supprime uniquement les permissions créées par cette migration et leurs pivots, identifiés par une marque de migration ; les permissions préexistantes ne sont pas supprimées.

La migration `2026_12_19_124300_add_admin_role_lock_version.php` ajoute `roles.lock_version` (défaut 1). Les mises à jour du rôle `admin_staff` et des rôles personnalisés exigent `expected_version`, verrouillent la ligne avec `lockForUpdate()`, incrémentent la version et retournent `409 STALE_ROLE_VERSION` si l'éditeur travaille sur une version périmée.

## Permissions non attribuables depuis l'éditeur

- `admin.users.delete`
- `admin.users.manage_roles`
- `admin.users.manage_permissions`

Ces opérations restent réservées à la gouvernance administrative existante. Le fait qu'une permission soit connue ne donne pas le droit de l'attribuer.

## Permissions historiques

Les permissions vendeurs, produits, commandes, stocks et catalogue sont marquées `legacy`. `moderate-review` est également conservée comme permission historique tant que sa migration vers un identifiant LogeFacile canonique n'est pas démontrée et testée.

Aucune permission de commande n'est convertie en permission de visite. Aucune permission produit n'est convertie automatiquement en permission d'annonce.

## Limite de portée

Ce catalogue réconcilie les autorisations actuellement utilisées. Il ne crée pas de capacités inexistantes : supervision administrative des visites, inbox support, contrôle d'identité propriétaire dédié et permission dashboard autonome nécessitent encore leurs routes, règles métier et tests propres.
