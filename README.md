# LogeFacile API

API Laravel de la plateforme LogeFacile : mise en relation entre propriétaires et locataires en République démocratique du Congo.

## Modules principaux

- Authentification, rôles, politiques et contrôle d'accès.
- Catalogue public des logements et recherche géographique.
- Gestion propriétaire des annonces, brouillons, publication et disponibilité.
- Demandes de visite, propositions, confirmation, report, expiration et historique.
- Avis locataires, réponses propriétaires et modération administrative.
- Favoris, notifications et préférences par catégorie.
- Profil, résumé d'activité, support et paramètres.

Les montants, statuts, autorisations et transitions métier sont contrôlés côté serveur. Les identifiants de propriétaire proviennent de l'utilisateur authentifié, jamais d'une valeur fournie par le client.

## Isolement des anciens modules SHOPPRO

Les anciennes routes de commerce (produits, commandes, vendeurs, boutiques, paiements, stocks, promotions, retours et livreurs) sont désactivées par défaut. La configuration `LOGEFACILE_LEGACY_COMMERCE_ENABLED=false` doit rester ainsi pour LogeFacile. Ne l'activez pas pour un déploiement normal.

## Prérequis

- PHP et extensions requises par Laravel 13.
- Composer.
- MariaDB/MySQL (ou SQLite pour un environnement de test compatible).
- Node.js uniquement si vous devez compiler des ressources frontend Laravel.

## Déploiement sur Render

Le dépôt fournit un Dockerfile PHP 8.4/Apache et un Blueprint Render. Consultez le [guide de déploiement Render](docs/render-deployment.md) pour les variables à renseigner, la base MySQL/MariaDB, le stockage persistant, les sauvegardes S3 et les processus de queue/planification.

## Installation locale

```powershell
git clone https://github.com/baraka-cmd/LogeFacile_Api.git
cd LogeFacile_Api
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Configurez la base dans `.env`. Exemple pour XAMPP/MariaDB :

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8002

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=logefacile
DB_USERNAME=root
DB_PASSWORD=
```

Créez d'abord la base `logefacile` dans MariaDB, puis :

```powershell
php artisan migrate
php artisan storage:link
php artisan db:seed
php artisan serve --host=0.0.0.0 --port=8002
```

L'API est alors disponible sous `http://127.0.0.1:8002/api/v1`.

Le seeder principal charge les rôles/permissions, les référentiels, les FAQ, les documents légaux et un jeu de démonstration propriétaire/locataire. Il refuse volontairement de s'exécuter hors de l'environnement `local`.

**Comptes de démonstration locaux uniquement** (mot de passe commun : `LogeFacileDemo2026!`) :

- Propriétaire : `proprietaire1@logefacile.test`
- Locataire : `locataire1@logefacile.test`

Ne réutilisez jamais ces identifiants en production.

## Planificateur et tâches asynchrones

Les rappels de visites et l'expiration des demandes/propositions reposent sur le planificateur Laravel. En développement local, lancez-le dans un terminal séparé :

```powershell
php artisan schedule:work
```

Si la configuration de queue utilise un driver asynchrone, démarrez aussi :

```powershell
php artisan queue:work
```

En production, configurez le cron Laravel et un worker de queue supervisé. Ne comptez pas sur un terminal interactif pour exécuter les tâches de production.

## Tests et vérifications

```powershell
php artisan route:list --path=api/v1
php artisan test
```

Les tests couvrent notamment l'isolation entre utilisateurs, les autorisations propriétaire/locataire, les transitions de visites, la validation des annonces, les avis et les préférences de notification.

## Configuration mobile

Le client Flutter utilise le port local **8002** par défaut. Pour un émulateur Android, démarrez l'application mobile avec :

```powershell
flutter run --dart-define=LOGEFACILE_API_BASE_URL=http://10.0.2.2:8002/api/v1
```

Pour un téléphone Android physique connecté en USB, utilisez `adb reverse tcp:8002 tcp:8002` et l'URL `http://127.0.0.1:8002/api/v1`. Pour un réseau Wi-Fi, démarrez Laravel avec `--host=0.0.0.0` et utilisez l'adresse IPv4 du PC.

## Sécurité et données

- Ne commitez jamais le fichier `.env`, les clés, jetons ou mots de passe.
- Utilisez des comptes et données de démonstration uniquement en environnement local.
- N'exposez pas `APP_DEBUG=true` en production.
- Configurez HTTPS, les tâches planifiées, le worker et les sauvegardes de base de données avant déploiement.
