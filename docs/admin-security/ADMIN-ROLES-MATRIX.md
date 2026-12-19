# Matrice des rôles administratifs LogeFacile

Cette matrice distingue les mécanismes actuellement implémentés des profils fonctionnels recommandés. Elle ne signifie pas que tous les rôles personnalisés ont déjà été créés ou affectés.

## Rôles système

| Rôle | Fonction | Règle |
|---|---|---|
| `admin` | Administrateur principal | Bypass centralisé, compte actif obligatoire, gestion des accès et protections des comptes privilégiés. |
| `admin_staff` | Marqueur d'appartenance au personnel | N'accorde aucune permission métier par lui-même. Les droits viennent des permissions effectives. |

## Profils personnalisés recommandés

| Profil fonctionnel | Permissions à envisager | Limites |
|---|---|---|
| Modération immobilière | `admin.dashboard.view`, `admin.listings.view`, `admin.listings.manage`, `admin.listing_reviews.view`, `admin.listing_reviews.moderate` | Pas de gestion des rôles, documents KYC ou paramètres sensibles. |
| Gestion des comptes | `admin.dashboard.view`, `admin.users.view`, `admin.users.update`, `admin.users.suspend`, `admin.sellers.view` | Les opérations de suppression, gestion des rôles et permissions restent réservées. |
| Assistance | `admin.dashboard.view` et, lorsque les routes de support seront réellement disponibles, permissions support dédiées | Aucun accès automatique aux documents d'identité, finances ou rôles. |
| Gestion du contenu | `admin.dashboard.view`, `admin.content.view`, `admin.content.manage`, `admin.faq.publish`, droits légaux nécessaires | Les opérations d'approbation/publication restent séparées. |
| Consultation des rapports | `admin.dashboard.view`, `admin.reports.view`, `admin.reports.export` | Les rapports financiers exigent leur permission dédiée. |

## Permissions non attribuables par les rôles personnalisés

Les permissions suivantes restent réservées aux mécanismes privilégiés et ne sont pas proposées comme cases à cocher ordinaires :

- `admin.users.manage_roles`
- `admin.users.manage_permissions`
- `admin.users.delete`

Le contrôle backend demeure obligatoire même si un identifiant historique ou une permission est ajouté manuellement en base.

## Permissions sensibles

Les droits de suspension, modération, vérification, publication, export ou modification des paramètres sont marqués sensibles/critique dans le catalogue. Flutter demande une confirmation avant leur attribution ; Laravel contrôle toujours l'autorisation effective.

## Domaines futurs non activés

Les permissions `admin.owners.*`, `admin.visits.*` et `admin.support.*` ne sont pas créées artificiellement tant que les endpoints administratifs et leurs workflows métier ne sont pas présents et audités. Les permissions commerciales SHOPPRO ne sont pas converties automatiquement en droits immobiliers.
