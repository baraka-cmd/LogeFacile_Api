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

## Permissions administratives connues

Le catalogue contient les permissions actives/historiques actuellement référencées par le contrôleur, le middleware et les seeders. Les noms exacts et leurs métadonnées sont la référence ; cette documentation ne duplique pas la liste afin d'éviter une nouvelle source divergente.

Les familles actuellement représentées incluent : utilisateurs, annonces, vendeurs historiques, KYC, bannières, audit, rapports, paramètres, notifications, FAQ, documents légaux, catalogue, produits, commandes et stocks.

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
