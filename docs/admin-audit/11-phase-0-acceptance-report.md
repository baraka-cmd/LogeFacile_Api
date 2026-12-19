# Rapport d'acceptation — Phase 0 API

**Verdict : NON ACCEPTÉE / BLOQUÉE.** Ce rapport clôt la lecture statique des éléments consultés, mais ne certifie pas l'acceptation de la Phase 0.

## 1. Périmètre et références

- Dépôt : `baraka-cmd/LogeFacile_Api`
- Référence analysée : `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`
- Branche de documentation d'audit : `audit/admin-phase-0`
- Aucun fichier applicatif modifié dans cette branche d'audit.
- Aucun merge effectué.
- Aucune migration exécutée.

## 2. Résultats vérifiables

| Critère | État | Preuve / réserve |
|---|---|---|
| Références Git distantes | Partiel | SHAs et branches enregistrés ; état local/working tree non accessible |
| Divergence main / phase-1 / release | Confirmé par comparaison Git | Baseline consolidée non décidée |
| Routes admin | Lecture statique réalisée | 1 groupe v1/admin, nombreuses routes legacy conditionnelles |
| Contrôleurs et services | Cartographie initiale détaillée | Revue méthode par méthode et contrats de réponse à compléter |
| Modèles et migrations | Inventaire statique | Schéma réellement déployé inconnu |
| Permissions | Écarts identifiés | Scénarios d'autorisation non exécutés |
| Tests | Fichiers inventoriés | Pas d'exécution locale ; SHA courant sans run push retrouvé |
| Visites | Domaine existant confirmé | Supervision admin absente des routes observées |
| Support | Modèles/routes utilisateur confirmés | Inbox admin absente des routes observées |
| KYC propriétaire | Héritage vendeur confirmé | Décision de modèle non prise |
| Sécurité | Risques priorisés | Pas de preuve dynamique BOLA/IDOR |
| Préservation des parcours existants | Aucun changement applicatif par l'audit | Non-régression à exécuter |

## 3. Anomalies et risques

### Élevé — incohérence d'autorisation modération
Le middleware mappe la modération d'annonces à `admin.listings.manage`, mais `AdminListingController::moderate()` exige ensuite `isAdmin()`. Un membre `admin_staff` peut donc être refusé malgré la permission attendue. À reproduire avec test Feature avant correction.

### Élevé — permissions de gestion non alignées
La liste `MANAGEABLE_PERMISSIONS` de `AdminAccessController` omet notamment `admin.listings.view/manage` et `admin.banners.view/manage`, alors que le middleware les demande et que les seeders les déclarent. D'autres omissions (`admin.users.manage_roles`, `manage_permissions`, `delete`) peuvent être réservées au super-admin ; les règles spéciales des routes d'accès doivent être conservées et testées.

### Élevé — KYC encore centré vendeur
Les routes KYC sont sous `legacy.commerce_enabled` et utilisent les modèles/services Seller. L'administration du propriétaire LogeFacile n'est pas démontrée.

### Élevé — absence de supervision administrative visites et support
Les domaines existent, mais les routes d'administration et les clients Flutter dédiés ne sont pas présents dans la référence observée.

### Moyen — baseline Git non consolidée
`main` et `logefacile-phase-1` sont divergentes (1 commit unique de chaque côté). La release API est également divergente (1 commit en avance, 18 en retard). Le commit spécifique de la branche de phase doit être examiné et réconcilié explicitement.

### Moyen — migrations à valider
112 fichiers de migration recensés ; migrations de support/FAQ historiques et collisions de préfixes temporels à vérifier sur base isolée et schéma de référence.

## 4. Conditions de levée du blocage

1. Comparer et sélectionner explicitement la baseline API après revue des commits propres à chaque branche.
2. Exécuter les suites PHPUnit sur cette baseline et conserver les logs.
3. Ajouter/exécuter les tests d'autorisation et BOLA/IDOR prioritaires.
4. Vérifier le schéma réel avec `migrate:status` et tester les migrations sur copie isolée.
5. Finaliser les contrats JSON des routes administratives et leur correspondance Flutter.
6. Faire approuver les décisions métier KYC, visites, support et modules legacy.
7. Produire le rapport commun API + Flutter avec toutes les conditions levées.

## 5. Décision Git

Le document de référence de la Phase 0 interdit tout merge dans `main` pendant cette phase. Ce rapport n'autorise donc aucun merge de la branche d'audit. Une fusion documentaire ne sera envisageable qu'après acceptation explicite de la Phase 0 et revue du diff final ; elle ne doit pas intégrer de code applicatif par inadvertance.
