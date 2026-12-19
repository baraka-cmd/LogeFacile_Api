# Phase 13 — Audit technique initial du système de paramètres

Date de l'audit : 2026-12-19  
Branche d'audit : `feature/phase-13-settings-center`  
Base : `feature/phase-12-content-management`

## Périmètre et méthode

Audit en lecture seule des dépôts Laravel et Flutter, à partir de l'arbre GitHub et des fichiers existants. Aucun déploiement, aucune migration exécutée et aucune donnée de production modifiée pendant cet audit.

## Backend Laravel — inventaire constaté

| Élément | État constaté | Décision initiale |
|---|---|---|
| `AdminSettingController` | Contrôleur existant de 797 lignes, avec lecture, écriture, validation, historique, cache et statistiques | Personnaliser et alléger progressivement |
| `Setting` | Modèle existant sur la table `settings`, casts booléen, accès typé et cache par clé | Conserver, corriger le cast booléen |
| `SettingHistory` | Historique des anciennes/nouvelles valeurs, auteur et date d'effet | Conserver et compléter le motif |
| Table `settings` | Clé, valeur, groupe, type, description, visibilité publique, activation | Conserver |
| Permissions | `admin.settings.view` et `admin.settings.update` existent ; `CheckAdminPanelAccess` les applique par domaine de route | Réutiliser le RBAC central |
| Routes | Routes administratives existantes sous `/api/v1/admin/settings` | Conserver les contrats compatibles |
| Cache | `setting_{key}` et `settings_all`, invalidés lors de mises à jour | Conserver et harmoniser |
| API publique | `AboutController::show` expose une liste blanche d'informations de plateforme | Étendre ce contrat existant |
| Tests | Tests des préférences utilisateur présents ; aucun fichier de test dédié au centre administratif des paramètres n'a été repéré dans l'arbre inspecté | Ajouter une couverture ciblée |

### Constatations fonctionnelles

- La liste modifiable du contrôleur ne couvre que les clés historiques d'identité, de SEO et de réseaux sociaux.
- Les groupes du seeder comprennent encore des concepts de présentation/SEO/social, sans domaine immobilier dédié.
- Les paramètres SHOPPRO de livraison et de taxe sont désactivés par le seeder, mais le modèle et l'interface conservent encore des concepts commerciaux.
- La réponse administrative filtre quelques clés par motif de nom, mais ne s'appuie pas sur un registre déclaratif complet.
- Les méthodes de lecture attrapent des exceptions générales et certaines réponses contiennent encore le message d'exception.
- L'historique ne possède pas de champ dédié au motif.
- Le contrôleur réalise directement plusieurs opérations Eloquent, de validation, de cache et de journalisation.

## Consommation métier réelle observée

### Annonces et médias

- `Listing::MAX_PHOTOS` fixe la limite à 8.
- `ListingService::addPhoto` vérifie cette constante et renvoie un message codé en dur.
- `UploadListingPhotoRequest` fixe le poids maximal à 5120 Ko.
- `StoreListingRequest` et `UpdateListingRequest` acceptent uniquement USD/CDF par règle codée en dur.
- `ListingService::publish` fixe les longueurs minimales du titre et de la description, exige une photo et contrôle directement les devises.

### Visites

- `config/visits.php` définit les délais de réponse du propriétaire et de proposition.
- `ExpireStaleVisits` calcule les échéances à partir de `created_at` et `updated_at`.
- La table `visits` ne possède pas d'échéance individuelle enregistrée.
- Une modification globale de configuration peut donc influencer des demandes déjà ouvertes ; une échéance figée à la création est préférable pour respecter la règle de prise d'effet sur les nouvelles demandes.

## Flutter — inventaire constaté

| Élément | État constaté | Décision initiale |
|---|---|---|
| Écran | `admin_settings_screen.dart` existe | Personnaliser |
| Modèle / entité | `AdminSettingModel` et `AdminSetting` existent | Étendre les métadonnées sans remplacer |
| API | `AdminSettingApi` utilise le client HTTP authentifié | Conserver |
| Repository | `AdminSettingRepositoryImpl` existe | Compléter |
| Provider | `AdminSettingProvider` existe, avec cache local | Compléter et contrôler le rafraîchissement |
| Historique | Chargement possible depuis l'API, affichage limité à une petite liste de clés | Généraliser selon autorisation |

L'écran contient une liste blanche locale de clés éditables et déduit globalement le droit d'écriture. Il doit consommer les métadonnées et permissions retournées par Laravel plutôt que décider seul de l'éligibilité d'un paramètre.

## Décisions d'architecture

1. Réutiliser `settings`, `Setting`, `SettingHistory`, `AdminSettingController`, les routes existantes et la couche Flutter existante.
2. Déclarer les domaines LogeFacile : général, immobilier, communication et sécurité.
3. Ne pas rendre administrables les secrets, les sessions techniques, les clés de fournisseur ni les protections de sécurité fondamentales.
4. Faire appliquer les règles immobilières par les services Laravel ; Flutter ne fournit qu'une aide d'affichage.
5. Conserver les échéances des demandes de visite existantes ; figer la durée applicable lors de la création des nouvelles demandes.
6. Construire l'API publique à partir d'une liste blanche explicite.
7. Ne pas supprimer les anciennes clés SHOPPRO avant d'avoir vérifié toutes leurs références.

## Limites de preuve

Cet audit statique ne prouve pas encore le comportement d'exécution. Les tests PHPUnit, les tests Flutter, les migrations et les scénarios d'intégration doivent être exécutés sur un environnement de validation avant toute déclaration de fin de phase.
