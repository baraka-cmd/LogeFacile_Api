# Plan de tests — accès administratifs

## Tests automatisés API

Fichier principal : `tests/Feature/AdminPermissionCatalogTest.php`.

Les tests couvrent :

- Toutes les permissions citées par le middleware sont présentes dans le catalogue.
- Chaque route `admin.panel` est vérifiée automatiquement : elle doit être associée à une permission connue du catalogue.
- Les permissions attribuables sont un sous-ensemble du catalogue.
- Le seeder persiste toutes les permissions du catalogue.
- Les six permissions canoniques et la colonne `roles.lock_version` sont créées par migration.
- Les permissions inconnues sont refusées, même pour un administrateur.
- Un compte inactif ne conserve pas l'accès administratif.
- Un propriétaire/locataire ne devient pas membre du personnel parce qu'une permission `admin.*` lui est attachée.
- `CheckAdminPermission` refuse aussi les utilisateurs non membres du personnel.
- Le dashboard accepte la permission canonique et le fallback historique.
- La lecture et la modération des signalements d'avis sont séparées.
- Les permissions de lecture et mutation du contenu/notifications sont séparées.
- Les permissions sensibles/non attribuables ne peuvent pas être attribuées depuis l'éditeur.
- Les permissions non attribuables, inactives ou inconnues déjà affectées sont préservées.
- Une version périmée d'un rôle reçoit HTTP 409.
- Le dernier administrateur actif ne peut pas être supprimé et le compte racine configuré reste protégé.

Tests de régression complémentaires : `tests/Feature/AdminLogeFacileTest.php` et `tests/LegacyShopPro/AdminMarketplaceAccessTest.php`.

## Tests automatisés Flutter

- `test/features/admin/navigation/admin_navigation_resolver_test.dart` : le périmètre administratif exige `admin` ou `admin_staff`, les permissions canoniques et fallbacks contrôlent les destinations.
- `test/features/admin/presentation/pages/admin_access_screen_test.dart` : compile et construit l'écran de gestion des accès.
- `flutter test` exécute la suite existante.
- Le workflow qualité inclut une analyse ciblée de l'écran d'accès et des clients API pour les futures PR.

## Contrôles manuels avant fusion

1. Administrateur principal : ouvrir personnel, rôles, permissions et historique.
2. Personnel de modération : consulter/modérer les annonces et avis selon les droits, sans ouvrir les écrans d'accès.
3. Agent de support : ne pas consulter les documents KYC sans permission dédiée.
4. Locataire/propriétaire : recevoir 403 sur les routes administratives, même si une permission anormale est attachée.
5. Retirer une permission pendant une session : la requête suivante doit être refusée par Laravel.
6. Modifier un rôle depuis deux sessions : la seconde sauvegarde avec une version périmée doit recevoir 409.
7. Vérifier que les permissions historiques inconnues restent visibles comme non modifiables et ne sont pas supprimées lors d'une sauvegarde.
8. Vérifier l'accès du compte administrateur principal et la protection du dernier administrateur sur une base de test.

## Commandes de validation

API :
```bash
php artisan test --filter=AdminPermissionCatalogTest
php artisan test --filter=AdminLogeFacileTest
php artisan test
php artisan migrate:fresh --seed
```

Flutter :
```bash
flutter analyze
flutter test
flutter build apk --debug
```

Les commandes de base de données doivent être exécutées uniquement sur une base locale de test. Ne jamais utiliser `migrate:fresh` sur une base contenant des données à conserver.
