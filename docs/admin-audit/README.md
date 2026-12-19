# Audit administratif LogeFacile — API

**État : Phase 0 en cours, non acceptée.** Référence de lecture : `main` SHA `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`. Branche documentaire : `audit/admin-phase-0`.

## Documents
- `00-scope-and-baseline.md` — périmètre, références et divergences Git.
- `01-api-routes-inventory.md` — routes et middlewares.
- `02-api-controllers-services.md` — contrôleurs, services, Requests, Resources et Policies.
- `03-api-database-models-migrations.md` — modèles, relations et migrations.
- `04-api-security-permissions.md` — contrôles d'accès et risques.
- `05-api-tests-and-results.md` — tests identifiés et résultats réellement observés.
- `05-ci-status-review.md` — historique CI par SHA.
- `10-dependencies-and-risks.md` — dépendances, visites, support, KYC et legacy.
- `11-phase-0-acceptance-report.md` — verdict et conditions de levée.

## Limites
Lecture distante statique. Aucun test PHPUnit local, aucune migration, aucun accès à une base déployée. Le rapport est bloqué jusqu'à l'exécution des validations et à la sélection d'une baseline consolidée.

**Règle Git :** aucun merge dans `main` pendant la Phase 0.
