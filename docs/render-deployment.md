# Déploiement de LogeFacile API sur Render

Le dépôt contient un Dockerfile pour PHP 8.4, Apache et les outils utilisés par Laravel, DomPDF, Excel, Intervention Image, Google Auth et les sauvegardes MySQL. Le Blueprint `render.yaml` prépare un service web, un contrôle de disponibilité applicative et base de données sur `/ready`, les migrations avant déploiement et un disque persistant pour les fichiers.

## Préparer les services externes

Render ne fournit pas de base MySQL managée dans ce Blueprint. Pour TiDB Cloud Starter/Essential, récupérez les paramètres depuis **Connect** dans TiDB Cloud et configurez `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` dans les variables Render. Utilisez le port TiDB Cloud **4000** et conservez TLS avec `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt` (la chaîne de certificats du conteneur Debian). Le nom d'utilisateur TiDB inclut le préfixe fourni par TiDB Cloud, souvent sous la forme `<préfixe>.root`; copiez exactement la valeur de **Connect**. Ne mettez jamais le mot de passe dans Git.

Dans l'accès réseau/IP Access List de TiDB Cloud, autorisez les adresses de sortie du service Render de la région sélectionnée. Les plages se trouvent dans Render sous **Connect → Outbound** pour le service; un refus d'IP ou un mauvais hôte/port empêche les migrations, les écritures et le worker de queue de fonctionner.

Le port local reste **3306** dans le `.env` local. Ces réglages Blueprint concernent Render uniquement. Les sauvegardes de restauration utilisent un compte distinct et limité aux bases `lf_restore_*`; réglez `LOGEFACILE_BACKUP_RESTORE_PORT` selon leur serveur cible (4000 si c'est TiDB Cloud).

Le Blueprint exécute `php artisan migrate --force` dans la commande pre-deploy. Render n'exécute cette commande que sur les offres qui prennent en charge les commandes pre-deploy; choisissez une offre compatible avant de déployer. Ne lancez pas en parallèle une migration manuelle sur la même base pendant un déploiement.

## Renseigner les variables sensibles

Dans Render, renseignez les valeurs marquées `sync: false` :

- `APP_KEY` : générez-la avec `php artisan key:generate --show`; gardez la même clé après le premier déploiement.
- `APP_URL` : URL HTTPS publique du service, par exemple `https://logefacile-api.onrender.com`.
- `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` : valeurs exactes du panneau TiDB Cloud **Connect**. Le Blueprint fixe `DB_PORT=4000` et le chemin CA TLS système pour TiDB Cloud Starter/Essential.
- `CORS_ALLOWED_ORIGINS` : liste séparée par des virgules des origines web exactes autorisées. Pour l'application Flutter native, aucune origine navigateur n'est nécessaire.
- `GOOGLE_SERVER_CLIENT_ID` : ID client OAuth Web utilisé pour vérifier les jetons Google; le secret OAuth n'est pas utilisé par l'API mobile.
- `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` : SMTP réel pour les courriels et campagnes.
- `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET` : stockage S3 privé pour les sauvegardes chiffrées.
- `LOGEFACILE_BACKUP_KEY` : clé de chiffrement aléatoire encodée en base64 (32 octets). Gardez-en une copie sécurisée hors de Render; perdre cette clé rend les sauvegardes chiffrées illisibles.
- `LOGEFACILE_BACKUP_RESTORE_HOST`, `LOGEFACILE_BACKUP_RESTORE_USERNAME`, `LOGEFACILE_BACKUP_RESTORE_PASSWORD` : accès de restauration séparé et restreint aux bases préfixées `lf_restore_*`. `LOGEFACILE_BACKUP_RESTORE_PORT` reste réglable selon la cible.

`LOGEFACILE_BACKUP_DISK=s3` est configuré dans le Blueprint parce que le code bloque les sauvegardes locales en production. N'accordez au compte S3 que l'accès nécessaire au bucket de sauvegarde. Pour un endpoint S3 compatible non AWS, ajoutez `AWS_ENDPOINT` et réglez `AWS_USE_PATH_STYLE_ENDPOINT` selon le fournisseur.

## Stockage et processus

Le disque Render est monté sur `storage/app`. Les images publiques d'annonces, les pièces privées et les journaux Laravel restent donc présents après redémarrage. Les sauvegardes elles-mêmes vont dans le bucket S3 privé. Un disque Render est attaché à une seule instance : gardez `numInstances: 1` et ne séparez pas les workers de queue dans un service distinct tant que les pièces jointes locales y sont utilisées.

Le conteneur lance Apache, un worker Laravel sur la queue `database` et `schedule:work` sous Supervisor. Les migrations de Laravel créent les tables de sessions, de cache et de queue utilisées par cette configuration. Le endpoint `/ready` renvoie HTTP 200 uniquement si Laravel peut exécuter une requête sur la base; une erreur de connexion renvoie HTTP 503 sans exposer de détail sensible. Vérifiez aussi les journaux Render pour les trois processus. Un déploiement marqué « Live » confirme le démarrage du conteneur, pas la réussite des écritures métier; `/ready` et les parcours API permettent de contrôler la DB.

## Déploiement

1. Dans Render, créez un Blueprint à partir du dépôt et sélectionnez `render.yaml`.
2. Choisissez une offre compatible avec le disque persistant et la commande pre-deploy. Le Blueprint configure un disque de 5 Go; la taille du service et du disque peut entraîner des frais Render.
3. Renseignez les variables sensibles et vérifiez que la base et le bucket sont accessibles depuis Render.
4. Déployez, puis contrôlez le journal de build, la commande des migrations, l'état des processus Supervisor et `/ready`.
5. Configurez `APP_URL` avec le domaine HTTPS définitif et vérifiez les URL des images, les courriels, les notifications en queue et une sauvegarde/restauration de test.

Le conteneur exige `APP_KEY` et refuse `APP_DEBUG=true` en production. Il écoute sur la variable `PORT` fournie par Render, avec 10000 comme valeur locale par défaut.
