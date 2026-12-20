# Phase 13 — Guide d’exploitation du centre de paramètres

Ce document complète le catalogue des paramètres et l’audit technique. Il décrit la procédure à suivre sans créer de deuxième système de configuration.

## 1. Ajouter un paramètre

Un nouveau paramètre doit être ajouté au mécanisme existant, jamais directement depuis une requête cliente.

1. Vérifier qu’un paramètre ou un service existant ne couvre pas déjà le besoin.
2. Ajouter une définition dans `PlatformSettingRegistry` : clé stable, domaine, type, valeur par défaut, règles techniques et métier, permission, exposition et effet.
3. Ajouter la valeur initiale dans `SettingsSeeder` uniquement si une valeur persistée est nécessaire. Le seeder doit rester idempotent.
4. Ajouter la validation spécifique et les contraintes croisées nécessaires.
5. Identifier les consommateurs backend et remplacer les constantes uniquement dans le service métier propriétaire.
6. Ajouter la valeur à l’API publique uniquement si elle est réellement destinée aux utilisateurs, par liste blanche explicite dans `AboutController`.
7. Ajouter le champ Flutter adapté au type et à ses métadonnées. Ne jamais laisser le client choisir la clé, le type ou la permission.
8. Ajouter des tests de lecture, écriture, autorisation, historique, cache et effet métier.

Ne pas créer une nouvelle table, un nouveau contrôleur de paramètres ou un second système RBAC pour un simple nouveau paramètre.

## 2. Définir les permissions

Les permissions appartiennent au RBAC central de la Phase 3.

- Utiliser les permissions du domaine : `admin.settings.general.view/update`, `admin.settings.real_estate.view/update`, `admin.settings.communication.view/update` et les permissions restreintes de sécurité si une option sûre est ultérieurement autorisée.
- Déclarer les permissions dans le seeder/mécanisme de permissions déjà existant.
- Affecter les permissions aux rôles par la procédure RBAC centrale.
- Vérifier séparément consultation, modification et consultation de l’historique.
- Ne jamais accepter un rôle ou une permission envoyés par Flutter.
- Ne pas donner à un administrateur fonctionnel un droit implicite sur tous les domaines.

Les secrets techniques ne deviennent jamais administrables par cette procédure.

## 3. Modifier une valeur

1. Charger la valeur et sa version depuis l’API.
2. Envoyer uniquement la clé autorisée, la nouvelle valeur, un motif utile et `expected_version` ou `expected_updated_at`.
3. Laisser Laravel vérifier la permission, le type, les contraintes métier et la version.
4. En cas de conflit HTTP 409, recharger la valeur et demander à l’administrateur de réappliquer son intention sur la version courante.
5. En cas de validation HTTP 422, corriger la valeur ; ne pas contourner le registre.
6. Après succès seulement, recharger la valeur persistée depuis l’API.

Les écritures et leur historique sont transactionnels. Les opérations groupées doivent être envoyées comme un ensemble cohérent.

## 4. Cache

Les consommateurs métier lisent les paramètres via `Setting::get` ou `SettingManagementService`, jamais par des requêtes SQL dispersées.

- Les écritures administratives invalident le cache applicatif des paramètres.
- Le prochain consommateur recharge la valeur actuelle.
- Ne pas demander un redémarrage serveur après une modification.
- Ne pas utiliser `php artisan config:cache` pour appliquer une modification de la table `settings`.
- Ne pas lire `env()` depuis les services métier ; les secrets et configurations techniques restent dans les fichiers `config`, l’environnement ou le gestionnaire de secrets.

## 5. Revenir sur une modification

La restauration doit rester traçable.

1. Consulter l’historique du paramètre et identifier la valeur antérieure.
2. Vérifier que cette valeur est encore compatible avec les règles métier et les données actuelles.
3. Soumettre cette ancienne valeur comme une nouvelle modification, avec le jeton de concurrence courant et un motif expliquant le retour arrière.
4. Vérifier le résultat métier et le nouvel événement d’historique.

Ne jamais modifier ou supprimer directement une ligne d’historique pour masquer une intervention. Ne pas restaurer automatiquement une ancienne valeur si elle n’est plus compatible.

Les migrations de Phase 13 ne doivent pas être annulées à l’aveugle : elles touchent notamment l’historique et l’échéance persistée des visites. Toute opération de rollback de schéma exige une sauvegarde vérifiée et une analyse d’impact préalable.

## 6. Configuration invalide ou incohérente

- Une valeur refusée par le registre ne doit pas être enregistrée.
- Une contrainte croisée invalide doit faire échouer toute l’opération groupée.
- En cas de conflit de version, recharger avant de réessayer.
- Si une valeur persistée est devenue invalide à la suite d’un déploiement, corriger le registre ou restaurer une valeur compatible par une écriture auditée.
- Ne pas corriger le problème en désactivant la validation ou les permissions.
- Ne pas exposer les détails d’exception, chemins privés ou secrets dans les réponses API.

## 7. Paramètres techniques et secrets

Les clés privées, `APP_KEY`, mots de passe, jetons fournisseurs, secrets SMTP, clés de paiement et identifiants d’infrastructure restent dans l’environnement serveur ou un gestionnaire de secrets. Ils ne doivent être ajoutés ni au registre, ni aux réponses API, ni à Flutter, ni à l’historique.

Les réglages de sessions Sanctum, protections d’autorisation, rate limiting et politiques de conservation restent gérés par leurs mécanismes serveur tant qu’une politique sûre, documentée et autorisée n’a pas été définie. Le groupe « Sécurité » de l’interface ne constitue pas une autorisation de modifier ces mécanismes.

## 8. Vérification avant livraison

Depuis le backend :

```bash
php artisan test --filter=AdminSettingsCenterTest
php artisan test --filter=VisitWorkflowTest
php artisan test
```

Depuis Flutter :

```bash
flutter analyze
flutter test
```

Vérifier également le diff Git, les migrations sur MariaDB, les permissions, les réponses publiques, les historiques, les effets sur les annonces et les échéances des visites. Documenter toute défaillance préexistante de la branche de base séparément ; ne pas la masquer par une modification étrangère à la phase.
