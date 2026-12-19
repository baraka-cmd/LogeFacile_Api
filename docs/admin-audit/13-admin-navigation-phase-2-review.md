# Revue de la branche API — feat/admin-navigation-phase-2

**Branche :** `feat/admin-navigation-phase-2`, SHA `d61eb7bfbdfcc197b38aab09086b5230f1c0fd3a`.  
**PR existante :** #27, brouillon vers `logefacile-phase-1`.  
**Verdict : CI verte, mais intégration non autorisée avant réconciliation de la baseline.

## Contenu

- Ajoute `admin.listings.view`, `admin.listings.manage`, `admin.banners.view`, `admin.banners.manage` à `AdminAccessController::MANAGEABLE_PERMISSIONS`.
- Ajoute `admin.legal.approve` à la liste attribuable.
- Ajoute un test de catalogue de permissions dans `AdminGovernanceWorkflowTest`.
- Ajoute un test où un rôle personnalisé avec seulement `admin.listings.view` peut consulter les annonces, mais ne peut pas accéder au dashboard ni modérer.

## CI sur le SHA Phase 2

Tous les workflows consultés sur le SHA `d61eb7b...` sont réussis :
- Laravel quality checks ;
- LogeFacile API complete integration ;
- Laravel review quality ;
- profile regression ;
- search API tests ;
- public catalog quality ;
- owner listings API quality.

Runs représentatifs :
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478881288
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478881233
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478680104

## Lacune restante

La branche Phase 2 ne modifie pas `AdminListingController::moderate()`. Sur la référence main, ce contrôleur exige toujours `isAdmin()` après le middleware. Le test Phase 2 couvre le refus d'un rôle avec seulement `admin.listings.view`, mais ne prouve pas qu'un staff ayant `admin.listings.manage` peut modérer.

La correction correspondante apparaît dans Phase 3, mais cette branche Phase 3 échoue actuellement à PHPUnit à cause du ParseError et du doublon de rôle documentés dans `12-admin-access-phase-3-review.md`.

## Baseline et intégration

La PR #27 cible `logefacile-phase-1`, pas `main`. La branche par défaut a évolué depuis la première inspection. La comparaison actuelle montre Phase 2 divergente de la phase-1 courante (5 commits en avance, 3 en retard).

La PR est en brouillon et mergeable au sens GitHub. Cela ne vaut pas acceptation fonctionnelle ni autorisation de merge vers main.

**Décision : conserver la PR ouverte en brouillon ; ne pas merger avant la réconciliation avec Phase 3 et la validation du droit staff de modération.**
