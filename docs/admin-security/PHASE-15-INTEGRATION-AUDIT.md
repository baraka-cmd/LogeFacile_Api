# Phase 15 — Audit d'intégration des fondations

Date de l'audit : 2026-12-19

## Périmètre inspecté

- API : `baraka-cmd/LogeFacile_Api`
- Branche API : `feature/phase-15-security-governance`
- Base de la PR API #60 : `logefacile-phase-1`
- Mobile : `baraka-cmd/LogeFacile_Mobile`
- Branche Mobile : `feature/phase-15-security-governance`
- PR Mobile : #67

L'audit a été effectué sur les arbres de fichiers, routes, contrôleurs, services, middlewares, modèles, migrations, tests et workflows GitHub Actions. Les constats ci-dessous distinguent les éléments présents dans la branche Phase 15 des éléments existant uniquement dans d'autres branches.

## Fondations déjà présentes dans la branche Phase 15

### API

- `AdminAccessController` pour le catalogue de permissions, le rôle administratif de base, les rôles personnalisés et les affectations du personnel.
- `AdminAuditController` pour les journaux, les événements de sécurité, le détail et l'export.
- `CheckAdminPanelAccess` et `CheckAdminPermission` pour les contrôles d'accès administratifs.
- `AdminPermissionCatalog` comme catalogue de référence.
- `AdminAuditService`, `AdminLog` et `SecurityEvent` pour la traçabilité.
- Protection des comptes désactivés, révocation des jetons, protection du dernier administrateur et contrôle de concurrence des éditeurs de permissions.
- Tests de gouvernance, d'immutabilité, d'export CSV, de révocation et de cohérence du catalogue.

### Flutter

- `admin_access_screen.dart`
- `admin_audit_screen.dart`
- `admin_governance_api.dart`
- Tests widget des écrans d'accès et d'audit.

Les écrans utilisent les endpoints API et restent subordonnés aux autorisations Laravel.

## Corrections réalisées pendant cette continuation

- Les changements de paramètres passent désormais par `AdminAuditService`, avec acteur, ressource, état avant/après et contexte de requête.
- Les modifications de paramètres verrouillent la ligne concernée dans la transaction afin de limiter les écrasements concurrents.
- Les activations/désactivations de paramètres enregistrent leur audit dans la même transaction que la modification.
- La détection des clés de paramètres sensibles couvre aussi les identifiants de type credential, access key, encryption key et signing key.
- Les snapshots d'audit masquent ces familles de secrets.
- Des tests couvrent le contexte d'audit des paramètres et l'absence de divulgation des valeurs de credentials.

Les historiques métier `SettingHistory` restent distincts des journaux d'audit.

## Dépendances de phases antérieures non présentes dans la branche Phase 15

La branche Phase 15 est basée sur `logefacile-phase-1`. Les fonctionnalités suivantes ont été retrouvées dans des branches séparées :

| Fondation | Branche existante | État de la PR/API |
|---|---|---|
| Vérification des propriétaires | `feat/phase-6-owner-verification-integration` | PR #39 ouverte, basée sur Phase 5 |
| Supervision administrative des visites | `feature/phase-8-admin-visit-supervision` | PR #41 ouverte |
| Centre administratif du support | `feat/phase-10-admin-support-center` | PR #45 fusionnée dans `main`, mais absente de la base Phase 15 actuelle |
| Gestion des contenus | `feature/phase-12-content-management` | PR #55 ouverte |
| Paramètres centralisés finalisés | `feature/phase-13-settings-center-final` | PR #59 fusionnée dans la branche Phase 12, pas dans la base Phase 15 actuelle |
| Rapports immobiliers | `feature/phase-14-real-estate-reports-final` | PR #58 ouverte |

Ces branches ne doivent pas être fusionnées aveuglément. Il faut établir une base d'intégration cohérente, vérifier les commits communs, les migrations, les routes, les catalogues de permissions et les contrats Flutter avant de les intégrer.

## Points à traiter lors de l'intégration

### Vérification des propriétaires

Le module immobilier existant est `OwnerVerification` (`OwnerVerificationCase`, documents, événements, Policies et services dédiés) dans la branche Phase 6.

Le `AdminKycController` historique basé sur `SellerKycSubmission` est encore lié au contexte vendeur/commerce et ses routes sont conditionnées par `legacy.commerce_enabled`. Il ne faut pas activer ces routes pour remplacer la vérification des propriétaires.

Les services `OwnerVerificationDecisionService` et `OwnerVerificationReviewService` écrivent actuellement directement dans `AdminLog`. Leur intégration à Phase 15 devra les faire passer par `AdminAuditService`, sans remplacer les événements métier du workflow.

### Visites

La branche Phase 8 contient `AdminVisitController`, `AdminVisitDisputeController` et `AdminVisitService`.

Le service administratif doit être raccordé à `AdminAuditService`. `VisitStatusHistory` doit rester l'historique métier et ne doit pas être remplacé par le journal d'audit.

### Support

La branche Phase 10 contient `AdminSupportController` et le workflow administratif des tickets.

Une correction d'intégration est nécessaire : certaines opérations créent un `AdminLog`, puis tentent de compléter `target_type` et `target_id` avec `forceFill()->save()`. Ce mode opératoire est incompatible avec la protection append-only du modèle d'audit introduite dans Phase 15. L'événement doit être créé avec sa cible dès l'origine via le service central.

Les tickets et messages doivent conserver leurs Policies et leur historique métier.

## Décision de sécurité

Ne pas :

- réactiver le KYC vendeur hérité du commerce pour contourner l'absence du workflow propriétaire ;
- créer un deuxième RBAC, un deuxième historique des visites ou un deuxième système d'audit ;
- copier des contrôleurs d'une branche sans leurs Requests, Resources, Services, migrations, routes, permissions et tests ;
- déclarer les domaines visites, support ou vérification propriétaires couverts tant que leurs fondations ne sont pas intégrées et testées dans la branche cible.

La prochaine étape d'intégration doit partir d'une comparaison explicite des branches et d'un plan de fusion ordonné, puis ajouter les événements d'audit centraux dans les services métiers existants.
