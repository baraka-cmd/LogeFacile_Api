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

---

## Résultats après implémentation — classification finale

| Composant | Décision | Traitement réalisé |
|---|---|---|
| `AdminSettingController` | Personnaliser | Conservé comme point d'entrée HTTP ; les lectures et écritures sont déléguées au service central. |
| Modèle `Setting` | Compléter | Conservé ; cast booléen corrigé, version optimiste ajoutée et cache invalidé pour les écritures internes. |
| Table `settings` | Conserver / compléter | Aucune table parallèle ; ajout ciblé de `version`. |
| `SettingHistory` | Compléter | Réutilisé avec motif et type d'événement (`value` / `activation`). |
| `SettingsSeeder` | Corriger | Les valeurs déjà personnalisées ne sont plus réinitialisées par un seeding répété. |
| RBAC Phase 3 | Compléter | Permissions de lecture et d'écriture par domaine ; aucune logique RBAC parallèle. |
| Cache Laravel existant | Corriger | Invalidation par clé connue ; pas de purge globale du cache de l'application. |
| API publique | Personnaliser | Réponse explicite par liste blanche ; aucun dump de la table `settings`. |
| Écran Flutter existant | Personnaliser | Quatre domaines, métadonnées serveur, droits, motif, historique, conflit 409 et téléversement du logo. |
| Repository / provider Flutter | Compléter | Transmission de la version attendue et actualisation après succès ; absence de fallback administratif silencieux après erreur API. |
| ListingService et FormRequests | Personnaliser | Devises, photos et règles de publication consommées côté serveur. |
| VisitService / ExpireStaleVisits | Personnaliser | Échéance individuelle figée lors de la création ; repli historique pour les demandes sans échéance. |
| AdminVisitController | Compléter | Délai indicatif de réponse relié aux statistiques sans transition de statut. |

## Paramètres réellement appliqués

1. Une devise retirée est refusée pour les nouvelles annonces et les changements de devise. Les annonces historiques ne sont ni converties ni réécrites.
2. Le nombre maximal et le poids des photos sont contrôlés par Laravel lors des uploads ; la réorganisation respecte aussi la limite.
3. Les règles de publication sont vérifiées par le service métier, pas uniquement par Flutter.
4. Une demande de visite reçoit son échéance propre. Modifier le paramètre ne recalcule pas les demandes déjà créées.
5. Le délai indicatif de réponse compte les demandes en attente dépassant le seuil dans les statistiques de supervision ; il ne confirme, ne refuse et n'expire jamais une visite.
6. Les informations officielles sont exposées par l'API publique via une liste blanche.
7. Le logo est téléversé par un endpoint dédié ; le chemin de stockage est généré côté serveur. L'endpoint générique de mise à jour ne peut pas recevoir un chemin arbitraire.

## Limites délibérées

Les secrets, clés privées, jetons, mots de passe, durées de session Sanctum, protections d'autorisation et mécanismes de sécurité fondamentaux restent côté serveur.

Les éléments suivants ne sont pas exposés comme paramètres mobiles :

- limites de fréquence techniques, tant qu'une politique sûre et bornée par opération n'est pas définie ;
- politique de conservation des documents d'identité et journaux, en attente d'une politique documentée et validée au regard des obligations applicables en RDC ;
- mécanisme de maintenance, car l'audit n'a pas établi de mécanisme administrable existant ;
- interrupteur global de notifications, car il risquerait de neutraliser des notifications transactionnelles ou d'écraser les préférences individuelles de la Phase 11.

Ces fonctions sont explicitement différées plutôt que simulées par de simples champs d'interface.

Les modifications programmées ne sont pas proposées dans l'interface Phase 13. Les anciennes entrées programmées restent compatibles avec la lecture effective existante ; toute nouvelle programmation nécessitera un contrat, une permission et des tests dédiés.

## Documentation livrée

- `docs/settings/PHASE-13-SETTINGS-CATALOG.md` : catalogue, validations, permissions, exposition, consommateurs, effets, cache et procédure d'ajout.
- Le présent document : inventaire initial, écarts constatés et décisions finales.

## Validation automatisée

Les workflows GitHub Actions exécutent les migrations MariaDB 10.4, PHPUnit, `flutter analyze` ciblé et `flutter test`. Les résultats doivent être contrôlés sur les derniers commits des deux PR avant fusion ; un ancien résultat vert ne valide pas un commit plus récent.

## Corrections de consolidation finale

- Les mises à jour groupées refusent explicitement toute date d'effet tant que la programmation des paramètres n'est pas activée ; aucune méthode financière non définie n'est appelée.
- La validation de `about_features` respecte désormais la structure réellement utilisée par le seeder (`key`, `title`, `description`, `icon`) et refuse les contenus HTML/scripts.
- Les tests couvrent ces deux cas, en plus des scénarios de permissions, concurrence, historique, cache, API publique, annonces et échéances des visites.
- Les routes et permissions de révision des documents légaux ainsi que le réordonnancement des FAQ de la Phase 12 sont conservés dans la branche de Phase 13.

- Toute écriture administrative exige désormais un jeton de concurrence (`expected_version` ou `expected_updated_at`) ; les mises à jour groupées Flutter transmettent également ces références.
- L’API administrative fournit une URL publique contrôlée pour l’aperçu du logo ; les secrets techniques ne sont pas concernés.
- L’écran Flutter utilise une sélection multiple pour les devises et affiche l’aperçu du logo après chargement ou remplacement.

### Décision sur les devises des annonces

L’audit du flux immobilier existant confirme que `ListingService` et le formulaire Flutter des annonces utilisent actuellement les codes `USD` et `CDF`. Le registre conserve donc ces deux codes comme choix actuellement pris en charge, sans conversion des annonces historiques. La table `currencies` et son seeder (`FCFA`, `USD`, `EUR`) appartiennent à un mécanisme de référence hérité distinct et ne sont pas utilisés par le flux de création/modification des annonces ; ils ne sont donc pas pris comme source de vérité pour les loyers LogeFacile. L’interface Flutter consomme désormais les codes autorisés renvoyés par l’API au lieu de maintenir une seconde liste codée en dur.
