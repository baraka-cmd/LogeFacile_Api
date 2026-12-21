# Phase 13 — Paramètres de plateforme LogeFacile

## Source de vérité

Le module conserve `settings`, `AdminSettingController`, `SettingManagementService` et `SettingHistory`. `PlatformSettingRegistry` définit la liste blanche des clés administrables, leur domaine, type, défaut, limites, permission, exposition publique et effet métier. Les services consomment les valeurs via l’accesseur central `Setting::get`, avec invalidation des clés de cache à l’écriture.

## Paramètres enregistrés et consommateurs

| Domaine | Clés principales | Validation et consommateurs |
| --- | --- | --- |
| Général | `site_name`, `site_description`, `site_logo`, `about_mission`, `about_features`, `website_url`, métadonnées SEO | Texte borné, URL HTTPS, logo image validé et nom généré; `/app/about` et l’identité publique. |
| Immobilier | devise par défaut et devises autorisées, limites d’images, longueurs du titre et de description, photo requise, délais de visite | Validation serveur dans `ListingService` et les FormRequests; `VisitService` calcule `expires_at` à la création, donc une nouvelle durée ne réécrit pas les visites existantes. Le délai indicatif ne fait que piloter les indicateurs. |
| Communication | email, téléphone, adresse, WhatsApp, liens sociaux, message informatif de maintenance | Format/HTTPS validés et exposés via la liste blanche publique; le texte de maintenance n’active pas le mode maintenance Laravel. |
| Sécurité | domaine visible, sans paramètre de désactivation des protections ni secret | Authentification, sessions, secrets, limites techniques fondamentales et rétention restent côté serveur tant qu’une politique métier sûre n’est pas définie. |

Les anciennes clés commerce/logistique non reconnues par le registre ne sont ni servies ni modifiables depuis le centre LogeFacile. Les paramètres d’identité de communication restent groupés par domaine de registre même si certaines lignes historiques ont un groupe DB ancien.

## Permissions, audit et concurrence

Les permissions centrales `admin.settings.{domain}.view/update` et `admin.settings.history.view` contrôlent l’accès. Chaque écriture vérifie la clé, son domaine, le type et les contraintes métier, exige une version ou un `updated_at` attendu, puis conserve la valeur précédente, la nouvelle valeur, l’auteur et le motif dans l’historique. Les mises à jour sont transactionnelles. Les clés inconnues et secrets ne sont pas retournés par les endpoints admin ou publics.

Le logo utilise l’endpoint multipart dédié, contrôle type/dimensions/taille, reçoit un nom aléatoire généré serveur et remplace l’ancien fichier après validation de l’écriture. Le client mobile propose les quatre domaines et n’active chaque champ que si la permission correspondante est présente; Laravel reste l’autorité. L’historique est accessible seulement avec sa permission.

## API et propagation

`GET /app/about` renvoie uniquement une liste blanche publique. L’en-tête oblige les clients HTTP à revalider la représentation pour que les modifications récentes ne restent pas en cache HTTP. L’écran « À propos » recharge l’API, conserve un cache de secours explicitement marqué obsolète hors ligne et affiche le message public de maintenance lorsqu’il existe.

La programmation de changements à date n’est pas activée. Les modifications d’annonces s’appliquent aux nouvelles opérations; les devises historiques restent conservées. Les protections de publication et d’upload sont côté Laravel, même lorsque Flutter utilise les mêmes limites pour son expérience de formulaire.

## Ajouter un paramètre

1. Ajouter une clé et ses métadonnées dans `PlatformSettingRegistry` avec domaine, type, limites, exposition, permission et impact.
2. Ajouter sa valeur initiale dans `SettingsSeeder`; créer une migration idempotente pour une clé de production nouvelle.
3. Ajouter une validation métier dédiée au registre si une contrainte croisée existe.
4. Faire lire la valeur par le service métier via `Setting::get`; ne pas ajouter une deuxième lecture directe dans les contrôleurs.
5. Ajouter une clé à la liste blanche de `/app/about` seulement si elle est destinée au public, puis la consommer dans le client correspondant.
6. Ajouter les tests de permission, type, concurrence, cache, exposition et effet métier; vérifier que les paramètres ne modifient pas silencieusement les données historiques.

## Vérifications exécutées

`AdminSettingsCenterTest` et `UserPreferencesSettingsTest` : **22 tests réussis, 100 assertions**. La relance Flutter ciblée a été interrompue après démarrage sans sortie; l’exécution Flutter reste à confirmer dans un environnement où le runner Dart démarre normalement.
