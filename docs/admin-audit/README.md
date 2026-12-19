# Audit administratif LogeFacile — API

**État : Phase 0 en cours, non acceptée.** Référence de lecture : `main` SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`. Branche documentaire : `audit/admin-phase-0`.

## Documents
- `00-scope-and-baseline.md` — périmètre, références et divergences Git.
- `01-api-routes-inventory.md` — routes, volume des déclarations et middlewares.
- `02-api-controllers-services.md` — contrôleurs, services, Requests, Resources et Policies.
- `03-api-database-models-migrations.md` — modèles, relations et migrations.
- `04-api-security-permissions.md` — contrôles d'accès et risques.
- `05-api-tests-and-results.md` — tests identifiés et résultats CI.
- `05-ci-status-review.md` — historique CI initial par SHA.
- `10-dependencies-and-risks.md` — dépendances, visites, support, KYC et legacy.
- `11-phase-0-acceptance-report.md` — verdict et conditions de levée.
- `12-admin-access-phase-3-review.md` — revue de la branche de refonte des permissions.

## État de validation
La CI API sur la branche d'audit a réussi : tests Laravel complets, migrations + seeders sur MariaDB 10.4 et régression annonces propriétaire. La Phase 0 reste néanmoins bloquée par la baseline divergente, les scénarios de sécurité spécifiques, les branches Phase 2/3 non intégrées et les décisions d'assignabilité des permissions critiques.

## Limites
Lecture distante statique et CI isolée. Aucun accès à l'état local ou à la base déployée. Aucune migration exécutée sur une base utilisateur.

**Règle Git :** aucun merge dans `main` pendant la Phase 0.
