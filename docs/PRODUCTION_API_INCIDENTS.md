# Procédure de diagnostic et de correction des erreurs de production — API LogeFacile

> Document opérationnel de référence pour les interventions sur l'API Laravel de LogeFacile.
> Périmètre : dépôt `baraka-cmd/LogeFacile_Api`, branche de livraison `logefacile-phase-1`, déploiement Render et base TiDB Cloud.

## 1. Objectif et principes

Cette documentation décrit la méthode utilisée pour diagnostiquer, corriger, tester et livrer les anomalies rencontrées en production côté API, sans dégrader les parcours déjà fonctionnels des propriétaires, locataires et administrateurs.

Principes obligatoires :

- **Partir d'un symptôme reproductible et de preuves** : réponse HTTP, corps JSON, logs Laravel/Render, route réellement déclarée, code exécuté et schéma SQL réel.
- **Identifier la cause racine avant de modifier le code**. Ne pas masquer une erreur par un message générique, une désactivation de validation ou un changement arbitraire de statut HTTP.
- **Limiter le périmètre** : corriger le service, contrôleur, ressource, politique, route ou schéma directement impliqué. Ne pas réécrire un module complet pour résoudre une anomalie ciblée.
- **Préserver les contrats existants** : authentification, autorisations côté serveur, formats JSON, statuts métier, relations et parcours des autres rôles.
- **Ne jamais pousser directement une correction non vérifiée sur la branche de livraison**. Travailler sur une branche dédiée, ouvrir une pull request, exécuter les contrôles, puis fusionner.
- **Ne jamais publier de secrets** : clés Cloudinary, mots de passe, jetons, clés API ou données personnelles ne doivent figurer ni dans le code, ni dans les commits, ni dans les journaux partagés.
- **Ne jamais supposer qu'une migration a été exécutée sur TiDB**. Le code et le schéma de production doivent être vérifiés séparément.

## 2. Chaîne de traitement d'un incident

### Étape A — Décrire et reproduire

Pour chaque incident, consigner :

1. le rôle concerné (visiteur, propriétaire, locataire, administrateur) ;
2. la fonctionnalité et l'action exacte ;
3. l'environnement (production, préproduction ou test) ;
4. la route HTTP, la méthode, le statut HTTP et l'heure approximative ;
5. le message retourné et, si disponible, le JSON complet de validation ;
6. les étapes permettant de reproduire le problème.

Ne pas demander ni conserver le mot de passe ou le jeton d'accès d'un utilisateur. Pour les requêtes authentifiées, utiliser un compte de test autorisé et des jetons temporaires protégés.

### Étape B — Suivre la requête dans l'API

Vérifier dans cet ordre :

1. route déclarée dans `routes/api.php` et préfixes/version ;
2. middleware d'authentification et de rôle ;
3. contrôleur et validation des entrées ;
4. Form Request éventuelle ;
5. Policy/Gate et permissions ;
6. service métier et règles de domaine ;
7. modèles Eloquent, relations et ressources JSON ;
8. stockage des fichiers et configuration des disques ;
9. tables, colonnes, index, contraintes et données réellement présentes dans TiDB.

Une réponse **404 / ressource introuvable** peut provenir d'une route absente, d'un modèle non trouvé, d'un filtrage par propriétaire, d'une relation ou d'une ressource liée. Vérifier le point précis avant de changer le message.

Une réponse **401/403** doit être analysée comme un problème d'authentification ou d'autorisation. Ne pas rendre une route publique pour faire disparaître l'erreur.

Une réponse **422** doit exposer le champ invalide et sa règle. Vérifier aussi les écarts entre les données envoyées par Flutter (notamment les booléens multipart) et les types attendus par Laravel.

Une réponse **500** exige l'analyse de l'exception et de sa trace dans les journaux. Ne jamais renvoyer la trace complète, les secrets ou les détails internes au client en production.

### Étape C — Examiner les journaux

Sources à consulter :

- journaux de l'application Laravel (notamment `storage/logs/laravel.log`, selon la configuration) ;
- événements et journaux de build/runtime du service Render ;
- résultat HTTP et corps JSON de la requête ;
- journaux SQL lorsque disponibles, en masquant les données confidentielles.

Corréler l'heure, la route et l'identifiant de requête lorsqu'il existe. Distinguer une erreur de code, une configuration d'environnement, un problème réseau, une indisponibilité de stockage et une incompatibilité du schéma SQL.

Les réponses destinées au client doivent rester sûres et compréhensibles. Les détails techniques restent dans les logs protégés.

## 3. Règles de correction et de sécurité

- Respecter les validations métier ; ne pas les supprimer pour faire passer un test.
- Vérifier l'appartenance de la ressource à l'utilisateur connecté et les permissions sur le serveur.
- Encadrer les écritures multi-étapes par une transaction SQL lorsque leur cohérence l'exige.
- Utiliser un verrouillage adapté (par exemple `lockForUpdate()`) pour les limites et séquences soumises à des requêtes concurrentes.
- Éviter les changements incompatibles de noms de champs, de relations ou de structure JSON sans nécessité documentée.
- Ne pas exposer les exceptions SQL, chemins internes, clés ou données privées dans les réponses API.
- Ajouter ou mettre à jour un test de régression qui reproduit le scénario fautif et vérifier les parcours voisins.
- Préférer une correction rétrocompatible et ciblée. Ne pas fusionner toute une branche d'intégration pour récupérer un seul module.

## 4. Tests avant fusion

Selon le périmètre, exécuter et vérifier :

- tests unitaires et tests fonctionnels Laravel ;
- tests des routes et des réponses JSON ;
- tests des permissions et de l'isolation entre comptes ;
- tests de régression des parcours propriétaires et locataires ;
- tests des fonctionnalités administrateur concernées ;
- tests de migrations sur une base de test compatible ;
- contrôles de qualité / formatage configurés dans GitHub Actions.

Pour une correction de galerie, par exemple, tester plusieurs photos, la limite maximale, le dépassement de limite, la publication et les accès d'un autre propriétaire.

Une pull request ne doit être fusionnée que lorsque les contrôles obligatoires sont verts, que le diff a été relu et qu'aucune régression évidente n'est introduite. Si un contrôle est indisponible ou non concluant, le signaler explicitement au lieu de le présenter comme réussi.

## 5. Livraison GitHub vers Render

Procédure normale :

1. partir de la dernière version de `logefacile-phase-1` ;
2. créer une branche dédiée à une seule correction ou à une documentation cohérente ;
3. effectuer les changements et ajouter les tests/documents nécessaires ;
4. ouvrir une pull request vers `logefacile-phase-1` ;
5. vérifier le diff, les contrôles CI et les éventuels conflits ;
6. fusionner la pull request ;
7. vérifier sur GitHub le commit présent sur la branche de livraison ;
8. vérifier dans Render qu'un déploiement correspondant à ce commit a bien démarré puis terminé avec succès ;
9. tester l'API réellement déployée avec des scénarios non destructifs.

**Important : fusionner une pull request ne prouve pas que Render a terminé le déploiement.** La fusion peut déclencher un déploiement automatique si l'auto-deploy est activé et si le service surveille la bonne branche. Le statut doit être vérifié dans Render. En cas d'échec, consulter les logs de build et de runtime avant toute nouvelle modification.

Après déploiement, vérifier au minimum :

- disponibilité de l'endpoint de santé ou d'une route publique prévue à cet effet ;
- connexion et authentification avec un compte de test ;
- route corrigée et réponse attendue ;
- parcours propriétaire et locataire voisins ;
- journaux Render/Laravel sans nouvelle exception liée au changement.

Ne pas déclarer une correction « en production » tant que le commit déployé et le test réel n'ont pas été confirmés.

## 6. Particularités de TiDB Cloud et migrations manuelles

Le déploiement du code Laravel ne met pas automatiquement à jour le schéma TiDB lorsque les migrations de production ne sont pas exécutées par le processus de déploiement.

Pour toute modification de base :

1. identifier la migration existante et les opérations SQL exactes ;
2. examiner le schéma actuel avec `SHOW CREATE TABLE nom_table;`, `SHOW COLUMNS FROM nom_table;` et `SHOW INDEX FROM nom_table;` ;
3. faire une sauvegarde adaptée avant toute modification ;
4. vérifier chaque colonne, index et contrainte avant de lancer le SQL ;
5. exécuter uniquement les opérations manquantes, dans l'ordre documenté ;
6. vérifier le schéma après exécution ;
7. tester les opérations API qui utilisent les éléments modifiés.

Ne pas exécuter aveuglément un script contenant des `ALTER TABLE` déjà appliqués. Adapter le nom d'un index à celui réellement retourné par TiDB. Prévoir une fenêtre de maintenance si l'opération peut verrouiller une table ou affecter le trafic.

### Schéma de galerie multi-photos des annonces

La fonctionnalité de galerie dépend notamment de la table `annonce_images` :

- une colonne `position` permet d'ordonner les images ;
- un ancien index UNIQUE portant uniquement sur `annonce_id` empêcherait plusieurs images pour une annonce ;
- l'index attendu est un index UNIQUE composite sur `(annonce_id, position)`.

Consulter le guide détaillé : [docs/database/tidb-listing-gallery-multiple-photos.md](../database/tidb-listing-gallery-multiple-photos.md).

Ne pas supprimer un index avant d'avoir confirmé son nom et sa définition avec `SHOW INDEX`, et après sauvegarde. Le code corrigé ne suffit pas si la base de production conserve l'ancienne contrainte.

## 7. Incidents et corrections de référence déjà intégrés

Cette section conserve une trace synthétique des corrections livrées sur la branche de production.

### Validation des booléens multipart et diagnostics 422

Correction intégrée par la PR **#72** :

- normalisation des valeurs texte multipart représentant les booléens (`true`, `false`, `1`, `0`) pour les champs concernés ;
- amélioration de la réponse de validation : le message principal indique la première erreur de champ, tandis que le détail complet reste dans `errors` ;
- sécurisation des vérifications liées aux migrations/jobs.

Objectif : rendre les erreurs de validation identifiables sans supprimer les règles métier.

### Messagerie privée propriétaire–locataire

Correction intégrée par la PR **#73** :

- réintégration ciblée des routes et composants API nécessaires aux conversations privées ;
- conservation de l'authentification et des contrôles d'accès ;
- ajout du script SQL TiDB documenté pour les tables de conversations, participants et messages.

Le code seul ne crée pas les tables TiDB. Vérifier et appliquer, si nécessaire, le script référencé dans `docs/database/tidb-private-messaging.sql` après inspection et sauvegarde. Si l'envoi échoue avec `SQLSTATE 1364: Field 'id' doesn't have a default value`, consulter `docs/database/tidb-messages-id-repair.md` : une table `messages` préexistante peut avoir échappé au `CREATE TABLE IF NOT EXISTS` sans recevoir l'attribut `AUTO_INCREMENT`.

### Galerie de photos des annonces

Correction intégrée par la PR **#74** :

- l'API autorise jusqu'à huit photos par annonce ;
- les photos reçoivent une position séquentielle ;
- l'ajout est transactionnel et verrouille l'annonce pendant le calcul de la position ;
- la neuvième photo est rejetée avec une erreur de validation explicite ;
- les tests couvrent l'ajout de huit photos et la publication avec plusieurs photos.

La base TiDB doit respecter le schéma multi-photos décrit à la section 6. Si l'ancien index UNIQUE sur `annonce_id` est toujours présent, l'ajout de la deuxième photo échouera encore côté base.

## 8. API ou application mobile : déterminer ce qui doit être reconstruit

Une correction limitée au dépôt API (Laravel, routes, services, ressources, configuration serveur) ne nécessite généralement **pas** de reconstruire l'APK : l'application installée appelle l'API en ligne.

Une reconstruction et une nouvelle distribution de l'APK sont nécessaires si le changement touche le code Flutter, les permissions Android, les ressources embarquées, la configuration compilée dans l'application ou le contrat client qui exige une modification mobile.

Toujours confirmer que le correctif est déployé sur Render avant de conclure qu'un APK existant peut tester le comportement corrigé.

## 9. Modèle de compte rendu d'incident

Pour chaque correction, renseigner :

- **Symptôme :** ce que l'utilisateur observe.
- **Périmètre :** rôle, fonctionnalité, route et environnement.
- **Cause racine prouvée :** fichier, règle, route, configuration ou contrainte SQL.
- **Correction :** changements précis et raison.
- **Régressions couvertes :** tests ajoutés et parcours voisins vérifiés.
- **CI :** contrôles réussis, échoués ou non exécutés.
- **Base de données :** SQL requis, statut d'application et vérification du schéma.
- **Livraison :** PR, commit de fusion et branche cible.
- **Render :** commit déployé et statut observé.
- **Test de production :** résultat daté, sans données personnelles ni secrets.

---

**Règle finale :** une correction est considérée comme terminée lorsque la cause racine est documentée, les tests pertinents passent, la pull request est fusionnée, les éventuelles opérations TiDB sont vérifiées, le commit est effectivement déployé sur Render et le scénario de production est retesté.
