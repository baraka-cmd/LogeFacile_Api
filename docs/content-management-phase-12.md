# Phase 12 — Gestion des contenus LogeFacile (API)

## Principes

Les modules FAQ, documents légaux et bannières réutilisent les contrôleurs, modèles, routes, journaux et mécanismes d'accès déjà présents. Laravel demeure l'autorité pour les audiences, permissions, publications, périodes de diffusion et acceptations. Les contenus ne déclenchent aucune opération métier (visite, annonce, avis ou maintenance).

## FAQ

### Routes publiques
- `GET /api/v1/faqs` — questions actives et accessibles à l'audience de l'utilisateur.
- `GET /api/v1/faqs/{id}` — détail soumis au même filtrage.
- `GET /api/v1/faq-categories` — catégories actives contenant du contenu visible.

Les routes publiques résolvent l'identité via Sanctum lorsqu'un jeton est fourni. Sans session, seules les questions `all` sont renvoyées. Les audiences de compte sont résolues côté serveur : `all`, `tenant`, `owner`. Les paramètres fournis par Flutter ne peuvent pas élargir l'audience.

### Administration
- `GET|POST /api/v1/admin/faqs`
- `GET|PUT /api/v1/admin/faqs/{id}`
- `POST /api/v1/admin/faqs/{id}/publish`
- `POST /api/v1/admin/faqs/{id}/unpublish`
- `PUT /api/v1/admin/faqs/reorder`
- `GET|POST /api/v1/admin/faq-categories`
- `PUT /api/v1/admin/faq-categories/{id}`
- `POST /api/v1/admin/faq-categories/{id}/publish|unpublish`
- `PUT /api/v1/admin/faq-categories/reorder`

La pagination administrative suit le format Laravel paginator (`data.data`, `current_page`, `last_page`, `total`). Les valeurs historiques `client` et `seller` sont normalisées uniquement pour les FAQ ; les rôles de sécurité ne sont pas renommés. Les anciennes catégories commerciales sont désactivées par le seeder immobilier.

## Documents légaux

### Consultation et acceptation
- `GET /api/v1/legal/documents`
- `GET /api/v1/legal/document/type/{type}`
- `GET /api/v1/legal/document/{slug}`
- `POST /api/v1/legal/documents/{id}/accept` (session authentifiée requise)

La ressource publique expose notamment `audience`, `version`, `requires_acceptance`, `is_accepted`, `published_at` et `effective_at`. L'acceptation est explicite et enregistrée par utilisateur, document et version ; l'ouverture d'un document ne vaut jamais acceptation.

### Administration
- `GET|POST /api/v1/admin/legal-documents`
- `GET /api/v1/admin/legal-documents/{id}`
- `GET /api/v1/admin/legal-documents/{id}/versions`
- `PUT /api/v1/admin/legal-documents/{id}` — modifie uniquement un brouillon ou prépare une nouvelle version.
- `POST /api/v1/admin/legal-documents/{id}/submit-review`
- `POST /api/v1/admin/legal-documents/{id}/request-changes` — corps : `{ "reason": "..." }`.
- `POST /api/v1/admin/legal-documents/{id}/approve`
- `POST /api/v1/admin/legal-documents/{id}/publish`
- `POST /api/v1/admin/legal-documents/{id}/unpublish`

États de version utilisés : `draft`, `in_review`, `approved`, `scheduled`, `published`, `archived`. Une version publiée n'est pas éditée en place. Le motif de correction est conservé dans `review_note`. La publication immédiate et l'activation programmée sont transactionnelles et auditées. Après validation de la transaction, le service de notifications existant envoie une notification dédupliquée aux comptes actifs de l'audience concernée ; une erreur de notification ne fait pas échouer une publication déjà validée. L'exigence d'acceptation est une politique du document logique ; lorsqu'elle est activée, chaque nouvelle version publiée doit être acceptée séparément, car la preuve est indexée par utilisateur, document et numéro de version. Cette politique ne peut pas être modifiée pendant que le document est publié ; il faut d'abord le dépublier.

## Bannières

### Routes
- `GET /api/v1/banners?position=home` — diffusion publique.
- `GET /api/v1/banners/{id}` — détail uniquement si la bannière est visible et admissible.
- `GET|POST /api/v1/admin/banners`
- `GET /api/v1/admin/banners/{id}`
- `PUT /api/v1/admin/banners/{id}`
- `DELETE /api/v1/admin/banners/{id}` — archivage.

La liste administrative accepte les filtres `position`, `audience` et `status` (`active`, `scheduled`, `expired`, `inactive`), ainsi que `per_page` et les paramètres de page Laravel. La diffusion est filtrée côté serveur par audience, position, statut et période ; cinq bannières au maximum sont retournées par position. Audience et position sont deux champs distincts. Les dates sont des dates calendaires : le jour de fin est inclus dans la diffusion. Flutter applique la même convention sans couper la bannière au début du jour de fin. Les médias sont validés, nommés par le stockage, et leurs anciens fichiers sont nettoyés après remplacement réussi. Les destinations sont limitées aux routes internes connues ou aux URL HTTPS.

## Permissions et audit

Le middleware central `admin.panel` applique le catalogue de permissions existant. Les permissions de révision, approbation et publication légale restent distinctes. Les modifications FAQ, décisions légales, acceptations et opérations de bannière pertinentes sont journalisées dans les journaux administratifs ou la table d'acceptation.

## Migration

Les migrations de phase sont additives. La normalisation des audiences touche exclusivement `faqs.audience` (`client` → `tenant`, `seller` → `owner`). Les comptes et rôles ne sont pas modifiés. Les données historiques de version pour lesquelles aucune exigence d'acceptation n'était enregistrée ne peuvent pas être reconstituées ; les nouvelles versions conservent cette exigence explicitement.
