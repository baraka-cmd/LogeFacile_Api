# Phase 11 — Notifications et campagnes LogeFacile

## Périmètre réellement livré dans cette branche

Cette branche prolonge `feat/phase-10-admin-support-center`. Elle conserve le moteur de notifications existant (`notifications`, `NotificationService`, `UserNotificationPreference`) et les deux contrôleurs administratifs existants.

### Notifications événementielles raccordées

- Inscription locataire/propriétaire : notification de bienvenue après le commit du compte.
- Publication d'annonce : service de publication existant.
- Modération d'annonce : notification au propriétaire après une décision effective de retrait ou de remise en ligne.
- Visites : notifications du `VisitService`; une confirmation informe désormais les deux participants.
- Avis signalé : alerte aux agents possédant `admin.reviews.view` ou `admin.reviews.moderate`, après enregistrement du signalement.
- Support : alertes de ticket urgent et réponses, adressées aux agents habilités ou au demandeur selon l'événement.

Les notifications métier utilisent le type de stockage existant `system` avec `target_type` et `target_id` pour l'aiguillage LogeFacile. Les clés de déduplication restent propres à l'événement et au destinataire.

### Campagnes

- Nom interne, titre, message, audience et canal.
- Audiences contrôlées : `all`, `tenant`, `owner`. Les alias commerciaux ne sont pas proposés par le formulaire. Le ciblage actuel applique uniquement le type de compte et l'état actif; les filtres par quartier/date/annonces publiées ne sont pas exposés tant que leur sémantique et les colonnes exactes n'ont pas été auditées.
- Canal activé : `in_app` uniquement. Push, e-mail et SMS sont refusés tant qu'un fournisseur réel n'est pas configuré.
- Prévisualisation calculée côté serveur.
- Liste filtrable, recherchable et paginée côté serveur; le détail expose l'historique d'audit et les résultats par destinataire.
- Approbation/refus obligatoire pour l'audience globale. Le créateur ne peut ni approuver ni refuser sa propre campagne; le motif de refus est conservé.
- Une modification après approbation invalide l'approbation et impose une nouvelle vérification.
- Toute modification d'un brouillon invalide une approbation antérieure.
- Instantané des destinataires au moment de la planification ou du lancement.
- Vérification finale du statut du compte et des préférences juste avant la création de la notification.
- Jobs idempotents, traitement par lots, résultats par destinataire, reprise des destinataires en échec.
- Commande planifiée `notifications:dispatch-scheduled-campaigns` exécutée chaque minute; elle lance les campagnes arrivées à échéance et récupère les campagnes de traitement bloquées depuis 10 minutes.

### Préférences

Les campagnes respectent `all_notifications` lorsqu'une préférence explicite existe et la préférence configurable `platform_announcements` issue de `NotificationPreferenceRegistry`. Les préférences absentes conservent la valeur par défaut active.

### Sécurité

- L'inbox accepte `admin.notifications.view` en lecture et `admin.notifications.manage` pour les mutations. Les campagnes distinguent `admin.notifications.campaigns.view`, `admin.notifications.campaigns.manage`, `admin.notifications.broadcast` et `admin.notifications.campaigns.view_recipients`; la liste des campagnes ne donne pas automatiquement accès aux informations des destinataires.
- Les notifications administratives sont strictement filtrées par `user_id` de l'agent connecté; un identifiant appartenant à un autre agent retourne 404.
- Les audiences ne reçoivent jamais de requête SQL libre depuis Flutter.
- Les listes de destinataires exposent le nom et le statut, pas les coordonnées.
- Les opérations de campagne sont écrites dans `AdminLog`.

## Migrations ajoutées

- `2026_12_19_140000_extend_notification_campaign_workflow`
- `2026_12_19_140001_add_admin_notification_archive_fields`
- `2026_12_19_140002_add_notification_campaign_internal_name`

Appliquer les migrations dans un environnement de test avant déploiement. Vérifier les index/contraintes avec le moteur SQL réel du projet.

## Routes de campagne ajoutées

Sous `/api/v1/admin/notifications/campaigns` :

- `POST /{id}/preview`
- `POST /{id}/submit-review`
- `POST /{id}/approve`
- `POST /{id}/reject-review`
- `GET /{id}/recipients`
- `GET /{id}/statistics`
- `POST /{id}/retry`

Les routes existantes de création, détail, modification, envoi, planification et annulation sont conservées.

## Exploitation obligatoire

Le code n'active pas lui-même un worker de production. L'environnement doit démarrer un worker persistant, par exemple :

```bash
php artisan queue:work database --queue=default --tries=3 --timeout=120
```

Le cron Laravel doit appeler `php artisan schedule:run` chaque minute. Le commutateur d'arrêt d'urgence `NOTIFICATION_CAMPAIGNS_ENABLED=false` bloque les nouveaux envois, la planification et les reprises, et interrompt les lots actifs au prochain destinataire. Après réactivation, le scheduler récupère les campagnes restées bloquées. Vérifier avec `php artisan schedule:list` que `notifications:dispatch-scheduled-campaigns` est enregistré. Configurer et surveiller `failed_jobs`.

Aucun fichier de déploiement/worker propre à l'hébergeur n'a été trouvé dans le dépôt au moment de l'audit. L'exécution en production ne peut donc pas être déclarée validée depuis le seul code source.

## Dépendance Phase 6 non présente dans la branche de base

La branche `feat/phase-10-admin-support-center` ne contient pas les classes du workflow LogeFacile `OwnerVerification` présentes sur la branche `feat/phase-6-owner-verification-integration`. Le KYC commercial `SellerKycService` n'est volontairement pas réutilisé comme s'il s'agissait de la vérification immobilière.

Le raccordement des événements « dossier propriétaire soumis / vérification mise à jour / décision administrative » doit être effectué après intégration réelle du workflow de la Phase 6 dans la branche de base. Ne pas créer un deuxième workflow de vérification pour contourner cette dépendance.

## Vérifications à exécuter avant fusion

```bash
php artisan migrate:fresh --env=testing
php artisan test --filter=AdminNotificationManagementTest
php artisan test --filter=LogeFacileNotificationTest
php artisan test
vendor/bin/pint --test
```

La fusion n'est autorisée qu'après exécution réussie des tests sur le vrai environnement CI, vérification des migrations sur MariaDB/MySQL et validation de l'exploitation queue + scheduler.
