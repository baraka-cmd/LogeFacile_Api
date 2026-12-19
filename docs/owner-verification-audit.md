# Phase 6.0 — Audit des composants existants

Date de l'audit : 19 décembre 2026  
Périmètre : branche `feat/phase-5-admin-user-management`, API Laravel et application Flutter LogeFacile.

## 1. Constat sur l'ancien KYC SHOPPRO

L'ancien flux est construit autour du vendeur et de son activité commerciale :

- `app/Http/Controllers/Api/Admin/AdminKycController.php` traite les soumissions KYC vendeurs.
- `app/Http/Controllers/Api/Admin/AdminSellerController.php` administre les profils vendeurs.
- `app/Services/Admin/SellerKycService.php` porte les règles commerciales de soumission, d'examen et de décision.
- `app/Models/Seller/SellerKycSubmission.php`, `SellerKycDocument.php` et `SellerKycReview.php` sont liés au dossier KYC vendeur.
- `app/Models/Seller/SellerProfile.php` porte des attributs de statut KYC propres au vendeur.
- `database/migrations/2026_12_01_000002_create_seller_kyc_submissions_table.php` définit le schéma de ces soumissions commerciales.
- Les routes historiques restent sous les endpoints KYC administratifs et ne constituent pas le contrat du nouveau dossier immobilier.

Le modèle historique est donc trop lié au vendeur, au profil commercial et aux anciens types de justificatifs pour devenir directement le modèle d'une vérification immobilière. Ses statuts ne distinguent pas de façon fiable l'identité de la personne et son droit de proposer un logement.

**Décision :** conserver les anciens contrôleurs, modèles, tables et données pour leur compatibilité historique ; ne pas les renommer en Owner et ne pas convertir leurs statuts ou documents en approbations immobilières.

Un compte portant encore le rôle historique `seller` peut démarrer un nouveau dossier immobilier. Il doit cependant fournir les justificatifs du nouveau catalogue ; aucun ancien statut KYC ni ancien document commercial ne lui donne automatiquement le statut vérifié.

## 2. Composants techniques réutilisés

| Composant existant | Constat | Décision Phase 6 |
|---|---|---|
| `Storage::disk('local')` dans `config/filesystems.php` | Le disque local utilise le répertoire privé Laravel `storage/app/private`. | Réutilisé, avec stockage opaque, visibilité privée et interdiction explicite du disque `public`. |
| `App\\Models\\Support\\Notification` | Mécanisme de notification déjà partagé par l'application. | Réutilisé avec des messages génériques et des événements déclenchés après validation de la transaction. |
| `App\\Models\\Admin\\SecurityEvent` | Journalise les événements de sécurité et les refus d'accès. | Réutilisé pour les accès refusés et les tentatives IDOR/BOLA. |
| `App\\Models\\Admin\\AdminLog` | Journal administratif transversal avec acteur, cible, action et données avant/après. | Réutilisé pour les actions administratives sensibles. |
| Client HTTP mobile existant | Le projet possède déjà son client API authentifié basé sur `http`. | Réutilisé ; aucun second client réseau n'est introduit pour cette fonctionnalité. |

## 3. Composants non réutilisés comme logique métier

| Composant | Pourquoi il n'est pas repris tel quel |
|---|---|
| `SellerKycService` | Ses règles sont attachées au vendeur et au KYC commercial. |
| `SellerKycSubmission` / `SellerKycDocument` / `SellerKycReview` | Ils ne séparent pas les deux résultats immobiliers requis et leur cycle de vie ne représente pas les mandataires ni les remplacements documentaires du nouveau parcours. |
| `AdminKycController` | Il expose les contrats et décisions de l'ancien KYC vendeur. |
| `AdminSellerController` | Il reste responsable de la gestion du profil vendeur ; il ne doit pas devenir implicitement le moteur de vérification immobilière. |
| `admin_kyc_screen.dart` et `AdminMarketplaceApi` | Ils présentent le parcours commercial historique et ses anciens contrats. Le nouveau module possède ses propres contrats API et son visualiseur privé intégré à l'application. |

## 4. Audit du stockage et de la consultation des anciens documents

L'ancien KYC utilise le disque local Laravel et des routes de consultation protégées. Il ne fournit toutefois pas à lui seul toutes les garanties exigées par le nouveau périmètre : analyse antivirus obligatoire, statut de sécurité séparé du statut administratif, chaîne de remplacement, empreinte du fichier, accès différencié par dossier et journal métier append-only.

**Décision :** réutiliser le disque privé Laravel, mais appliquer un nouveau service documentaire dédié. Les fichiers du nouveau dossier ne sont jamais placés dans `public/storage`, aucun chemin physique ni URL permanente n'est renvoyé au client, et l'accès passe par une route authentifiée et autorisée à chaque requête.

L'analyse antivirus est fail-closed : un fichier dont l'analyse n'est pas confirmée saine n'est pas consultable et ne permet pas la soumission ou l'approbation du dossier. L'environnement de déploiement doit fournir un moteur ClamAV fonctionnel.

## 5. Audit des mécanismes d'historique et de sécurité

Les composants historiques ont des responsabilités différentes :

- `AdminLog` est conservé pour la traçabilité administrative transversale.
- `SecurityEvent` est conservé pour les refus et événements de sécurité.
- `OwnerVerificationEvent` est ajouté pour la chronologie métier propre au dossier immobilier, avec les transitions, acteurs, motifs et métadonnées.

Ces trois mécanismes ne sont pas interchangeables : l'événement métier alimente l'historique du dossier, AdminLog alimente l'audit administratif général et SecurityEvent trace les incidents d'accès. Les événements métier sont append-only au niveau du modèle.

## 6. Décisions de conception issues de l'audit

1. Aucun renommage automatique de Seller vers Owner.
2. Aucun transfert automatique d'un KYC vendeur vers un dossier immobilier.
3. Identité et autorisation de proposer un logement restent deux résultats distincts.
4. Propriétaire direct et mandataire sont représentés explicitement.
5. Les documents sont stockés sur un disque privé et analysés avant toute consultation.
6. Les notifications, journaux de sécurité et journaux administratifs existants sont réutilisés.
7. Un nouvel historique métier est justifié par le cycle de vie propre à la vérification immobilière.
8. La dernière vérification du propriétaire est la référence pour la visibilité publique des annonces. Une nouvelle vérification en cours neutralise l'ancienne approbation pour la publication, sans supprimer l'historique antérieur.

## 7. Limites et opérations à effectuer au déploiement

- Installer et configurer ClamAV dans chaque environnement API ; ne jamais remplacer l'analyse absente par un statut sain.
- Définir les durées de conservation des justificatifs avec la politique de confidentialité et les obligations applicables en RDC avant d'activer une purge automatique.
- Valider sur l'environnement de production le disque privé partagé entre les instances si l'API est déployée sur plusieurs instances.
- Tester le parcours complet sur un appareil Android réel avec l'API déployée, en complément des tests automatisés backend et Flutter.

