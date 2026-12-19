# Phase 0 — Baseline et périmètre de l'audit administratif API

**État :** audit en cours — baseline Git établie, audit non terminé.  
**Règle :** aucune modification du code applicatif, aucune migration exécutée, aucun merge dans main pendant la Phase 0.

## Dépôt et références vérifiées

- Dépôt : https://github.com/baraka-cmd/LogeFacile_Api
- Branche par défaut GitHub : `logefacile-phase-1`
- Branche `main` observée : `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`
- Branche par défaut observée : `d6208a4280de92b7bf90c37e5a521833e195f344`
- Release historique : `17fd311f41f44a1c790db515a5d834dbf5336149`
- Branche d'audit créée : `audit/admin-phase-0`, à partir de `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.

## Divergences à résoudre avant de déclarer une baseline consolidée

La comparaison `main...logefacile-phase-1` indique une divergence : un commit propre à chaque branche. Le commit de la branche par défaut contient notamment la réconciliation des filtres et du résumé des annonces propriétaire (`OwnerListingIndexRequest`, compteurs de visites et tests associés). Le commit de `main` apporte notamment les flux de conversations et des ajustements du cycle des visites.

La release historique est également divergente de `main` : 1 commit en avance et 18 en retard selon la comparaison GitHub. Elle ne doit pas être fusionnée aveuglément.

**Décision provisoire :** `main` est utilisée comme référence d'observation pour cet audit, car elle porte le commit le plus récent consulté. Ce choix ne signifie pas que son contenu est déjà la baseline consolidée définitive. La réconciliation du commit spécifique de `logefacile-phase-1` doit être documentée et validée avant toute adaptation fonctionnelle.

La branche `main` n'est pas protégée selon les métadonnées GitHub consultées. Aucun statut CI n'est retourné pour le SHA observé ; cela ne prouve ni succès ni échec des tests.

## Première cartographie des domaines

- Routes administratives : groupe `v1/admin`, protégé par `auth:sanctum`, `user.active`, `admin.panel`.
- Dashboard : `AdminDashboardController` → `AdminDashboardService` → `AdminDashboardResource`.
- Annonces : `AdminListingController`, `AdminListingService`, `ModerateListingRequest`, `AdminListingResource`.
- Utilisateurs : `AdminUserController`.
- Avis : `AdminListingReviewController`, rapports et historique de réponse.
- Vérification : `AdminKycController` et service KYC vendeur historique.
- Accès : `AdminAccessController`, rôles, permissions et middleware.
- Visites : domaine métier existant via `VisitController`, `VisitService`, `Visit`, `VisitStatusHistory`.
- Assistance : tickets et messages côté utilisateur, mais inbox administrative non identifiée dans le groupe admin.

## Limites de cette baseline

Les métadonnées et fichiers GitHub ont été lus à distance. L'état du working tree local, les modifications non poussées, les variables d'environnement, l'état réel de la base et les tests exécutés localement ne sont pas vérifiables par cette lecture distante. Ils restent à confirmer dans un environnement local isolé.

## Historique de sécurité du travail

- Aucun merge effectué.
- Aucune migration lancée.
- Aucun fichier applicatif modifié.
- Branche d'audit indépendante créée.
