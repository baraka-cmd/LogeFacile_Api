# Sauvegardes et tests de restauration LogeFacile

Le module crée des archives complètes ou ciblées de façon asynchrone. Chaque archive est chiffrée avec AES-256-GCM, stockée sur un disque privé et validée avant que son état passe à `completed`. Le manifeste porte les tables, les métadonnées et les empreintes SHA-256 des fichiers inclus.

## Configuration locale

Après `php artisan migrate`, les paramètres initiaux activent une sauvegarde complète chaque jour à 02:00, avec 14 jours de rétention quotidienne, 8 semaines hebdomadaires, 6 mois mensuels et 30 jours pour les sauvegardes manuelles. Le disque local privé et la clé dérivée de `APP_KEY` ne sont acceptés qu’en local/test.

L’environnement local utilise `QUEUE_CONNECTION=database`. Lancer les deux processus dans des terminaux séparés :

```powershell
php artisan schedule:work
php artisan queue:work --queue=backups,default --timeout=7200 --tries=1
```

Le worker doit utiliser le même serveur de queue que l’application. Le délai `DB_QUEUE_RETRY_AFTER` doit rester supérieur au timeout maximal des jobs de restauration (7 200 secondes) afin qu’un job encore actif ne soit pas redélivré.

## Production

1. Configurer un disque distant privé, par exemple le disque Laravel `s3`, puis définir `LOGEFACILE_BACKUP_DISK=s3`. Conserver la visibilité privée et utiliser un bucket chiffré côté fournisseur. Le module refuse le disque local en production par défaut.
2. Générer une clé dédiée de 32 octets (`base64_encode(random_bytes(32))`), la conserver dans le gestionnaire de secrets et définir `LOGEFACILE_BACKUP_KEY`. Ne pas réutiliser `APP_KEY`.
3. Pour une rotation, donner un nouvel `LOGEFACILE_BACKUP_ACTIVE_KEY_ID`, définir la nouvelle clé active et garder les anciennes clés dans `LOGEFACILE_BACKUP_KEY_RING` sous leur identifiant jusqu’à expiration/suppression des archives correspondantes. Exemple : `{"v1":"<ancienne-cle-base64>","v2":"<nouvelle-cle-base64>"}`.
4. Installer les clients `mysqldump`/`mariadb-dump` et `mysql`, ou définir `LOGEFACILE_BACKUP_DUMP_BINARY` et `LOGEFACILE_BACKUP_MYSQL_BINARY` avec leurs chemins absolus.
5. Configurer un utilisateur MySQL dédié à la restauration isolée via `LOGEFACILE_BACKUP_RESTORE_*`. Il doit pouvoir créer et supprimer uniquement des bases préfixées `lf_restore_`; ne pas lui accorder de privilèges d’écriture sur la base applicative.
6. Garder le cron Laravel chaque minute (`php artisan schedule:run`) et un worker supervisé (`php artisan queue:work --queue=backups,default --timeout=7200 --tries=1`). Régler `DB_QUEUE_RETRY_AFTER` à au moins `7260` secondes. Redémarrer workers après chaque déploiement/configuration.
7. Vérifier régulièrement une archive et lancer son test de restauration isolée. Le test importe dans une base temporaire, contrôle les tables et supprime cette base. La restauration destructive directe de production reste désactivée dans l’API.

Les permissions sont séparées (`admin.backups.view`, `create`, `download`, `verify`, `delete`, `restore`, `manage_schedule`) et chaque action administrative est journalisée. Les clés, dumps SQL et chemins internes ne sont jamais renvoyés dans les réponses API.

## Vérification

```powershell
php artisan schedule:list
php artisan queue:failed
php artisan test --filter=BackupEncryptionServiceTest
```

Le statut « restauration isolée disponible » confirme que les identifiants configurés et le client `mysql` sont accessibles. Il ne remplace pas l’exécution périodique d’un vrai test de restauration.
