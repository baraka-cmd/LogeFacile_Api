# Migration des permissions administratives

## Migrations ajoutées

- `2026_12_19_124200_add_canonical_admin_permissions.php` : ajoute six permissions canoniques sans supprimer ni réécrire les affectations existantes.
- `2026_12_19_124300_add_admin_role_lock_version.php` : ajoute `roles.lock_version`, initialisé à 1.

Les migrations sont transactionnelles lorsque le moteur le permet. Le rollback des permissions supprime uniquement les entrées créées par la migration, identifiées par une marque dans `description`, et leurs pivots. Les permissions préexistantes ne sont pas supprimées.

## Permissions canoniques ajoutées

- `admin.dashboard.view`
- `admin.listing_reviews.view`
- `admin.listing_reviews.moderate`
- `admin.notifications.view`
- `admin.content.view`
- `admin.content.manage`

Le seeder `RolesAndPermissionsSeeder` s'appuie sur le catalogue central `config/admin_permissions.php`.

## Compatibilité maintenue

| Route/fonction | Permission canonique | Fallback historique |
|---|---|---|
| Tableau de bord | `admin.dashboard.view` | `admin.reports.view` |
| Lecture des signalements d'avis | `admin.listing_reviews.view` | `moderate-review` |
| Modération des signalements d'avis | `admin.listing_reviews.moderate` | `moderate-review` |
| Lecture des notifications | `admin.notifications.view` | `admin.notifications.manage` |
| Lecture du contenu FAQ/légal | `admin.content.view` | `admin.faq.manage`, `admin.legal.manage`, approbation/publication légale déjà autorisée |
| Mutation FAQ/légal | `admin.content.manage` | `admin.faq.manage`, `admin.legal.manage` |

Les fallbacks restent connus et sont documentés pour permettre une transition sans coupure. Ils ne sont pas des conversions automatiques de permissions SHOPPRO.

## Conservation des affectations

Les mises à jour du rôle `admin_staff` et des rôles personnalisés conservent les permissions déjà liées qui sont non attribuables, inactives ou inconnues du catalogue. Ces entrées sont retournées avec `assignable=false`, `known=false` si elles sont inconnues, et ne peuvent pas être ajoutées par le client.

Aucune permission historique n'est supprimée silencieusement. Toute suppression ultérieure doit être préparée par inventaire, décision métier, migration réversible et comparaison des droits effectifs avant/après.

## Procédure de déploiement

1. Sauvegarder la base.
2. Tester les migrations sur une copie isolée.
3. Exécuter les migrations.
4. Exécuter le seeder de rôles/permissions selon la procédure de déploiement du projet.
5. Comparer les permissions et affectations effectives avant/après.
6. Tester la connexion d'un administrateur principal et l'écran de gestion des accès.
7. Ne jamais exécuter directement sur la production sans validation du rollback et du compte administrateur de secours.
