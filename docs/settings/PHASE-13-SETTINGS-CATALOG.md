# Phase 13 — Audit et catalogue des paramètres LogeFacile

## Décision de consolidation

Le module SHOPPRO existant est conservé. La phase réutilise :

- la table `settings` et le modèle `App\\Models\\Admin\\Setting` ;
- `AdminSettingController` et ses routes administratives existantes ;
- `SettingHistory` pour l'historique ;
- les rôles et permissions centraux de la Phase 3 ;
- les mécanismes de cache Laravel déjà utilisés par `Setting::get()` ;
- l'écran, le modèle, le repository, le provider et le client API d'administration Flutter.

Aucune deuxième table de paramètres, aucun deuxième contrôleur de paramètres et aucun RBAC autonome ne sont introduits. Le backend ajoute un registre déclaratif (`PlatformSettingRegistry`) et consolide les opérations de lecture/écriture dans `SettingManagementService`.

## Changements de schéma ciblés

Les migrations de cette phase étendent les structures existantes :

| Structure existante | Évolution | Raison |
|---|---|---|
| `settings` | `version` entier, défaut 1 | Concurrence optimiste et prévention des écrasements silencieux |
| `setting_history` | `reason` nullable | Motif de la modification |
| `setting_history` | `change_type` (`value` ou `activation`) | Distinguer une vraie valeur d'un événement d'activation afin que l'historique d'activation ne remplace jamais la valeur effective |
| `visits` | `expires_at` nullable | Conserver l'échéance décidée au moment de la création d'une demande |

Les paramètres immobiliers nouvellement introduits sont insérés par migration avec `updateOrInsert`. Le seeder utilise désormais `firstOrCreate` afin qu'une exécution ultérieure ne réinitialise pas les valeurs déjà personnalisées par l'administration.

## Catalogue des paramètres

Les valeurs par défaut ci-dessous sont les valeurs de départ introduites par la migration. Elles ne sont pas des constantes métier : elles peuvent être modifiées par un administrateur possédant la permission du domaine.

### Général

| Clé | Type / valeur initiale | Validation | Exposition / effet | Permission |
|---|---|---|---|---|
| `site_name` | texte | 2–120 caractères, texte simple | publique, immédiat | `admin.settings.general.update` |
| `site_description` | texte | 10–500 caractères, texte simple | publique, immédiat | idem |
| `site_logo` | fichier | image réelle JPG/JPEG/PNG/WebP, 2 Mo maximum, dimensions minimales 128×128 | publique, immédiat ; téléversement uniquement | idem |
| `about_mission` | texte | texte simple, 3 000 caractères maximum | publique, immédiat | idem |
| `about_features` | JSON | tableau de textes simples, 200 caractères maximum par élément | publique, immédiat | idem |
| `website_url` | URL | HTTPS obligatoire | publique, immédiat | idem |
| `meta_title` | texte | longueur limitée par le registre | publique | idem |
| `meta_description` | texte | longueur limitée par le registre | publique | idem |

Le logo ne peut pas être modifié par l'envoi d'un chemin arbitraire. Laravel valide le fichier, génère le nom et stocke le chemin sous `platform/branding/`. Le remplacement supprime l'ancien fichier local après l'enregistrement réussi.

### Immobilier

| Clé | Type / défaut | Validation | Consommateur | Effet |
|---|---|---|---|---|
| `default_currency` | texte / valeur existante, repli USD | doit appartenir aux devises autorisées | création d'annonce | nouvelles annonces |
| `real_estate.allowed_currencies` | JSON / [USD, CDF] | tableau non vide, valeurs uniques limitées aux codes pris en charge ; doit inclure la devise par défaut | FormRequests et ListingService | nouvelles créations/modifications de devise ; aucune conversion des anciennes annonces |
| `real_estate.max_listing_images` | entier / 8 | 1–20 | ListingService et réordonnancement des photos | prochains uploads |
| `real_estate.max_image_size_kb` | entier / 5120 | 256–10240 Ko | UploadListingPhotoRequest | prochains uploads |
| `real_estate.minimum_title_length` | entier / 5 | 5–100 | publication et validation d'annonce | prochaines validations |
| `real_estate.minimum_description_length` | entier / 10 | 10–10000 | publication et validation d'annonce | prochaines validations |
| `real_estate.require_photo_for_publication` | booléen / true | booléen strict | ListingService | prochaines publications |
| `real_estate.visit_request_validity_hours` | entier / 48 | 1–168 heures | VisitService et ExpireStaleVisits | uniquement les nouvelles demandes |
| `real_estate.visit_response_target_hours` | entier / 24 | 1–168 heures | statistiques de supervision de AdminVisitController | indicateur uniquement, sans expiration automatique |

L'échéance d'une demande est enregistrée dans `visits.expires_at` lors de sa création. Une modification ultérieure du paramètre ne recalcule pas les demandes déjà ouvertes. Les anciennes visites sans échéance conservent le mécanisme de repli historique basé sur la configuration serveur.

Le délai indicatif de réponse est utilisé uniquement pour compter les demandes en attente dont la date de création dépasse le seuil dans les statistiques de supervision. Il ne confirme, ne refuse et n'expire jamais une visite. Les règles de disponibilité et de modération ne sont pas déplacées dans le registre : les transitions restent sous l'autorité des services métier des annonces et des visites.

### Communication

| Clé | Type | Validation | Consommateur | Exposition |
|---|---|---|---|---|
| `contact_email` | e-mail | format e-mail | informations publiques et support | publique |
| `contact_phone` | téléphone | 7–15 chiffres après normalisation | informations publiques | publique |
| `contact_address` | texte | 500 caractères maximum, texte simple | informations publiques | publique |
| `whatsapp_number` | téléphone | 7–15 chiffres après normalisation | lien WhatsApp officiel | publique |
| `facebook_url` | URL | HTTPS obligatoire | liens sociaux | publique |
| `instagram_url` | URL | HTTPS obligatoire | liens sociaux | publique |

Le message de maintenance et un interrupteur global de notifications ne sont pas ajoutés : l'audit n'a pas établi de mécanisme de maintenance administrable ni de sémantique globale sûre permettant de ne pas écraser les préférences individuelles et les notifications transactionnelles de la Phase 11. Ils ne doivent pas être simulés par de simples champs d'interface.

### Sécurité

Le domaine est visible uniquement avec `admin.settings.security.view` (ou la permission globale de consultation). Aucun secret, clé privée, mot de passe, jeton, durée de session Sanctum ou limiteur technique n'est exposé comme valeur modifiable depuis Flutter.

Les politiques de session, de rate limiting et de conservation restent dans la configuration serveur et les services concernés. Toute future politique de conservation devra préciser les données, le point de départ, la durée et les exceptions légales applicables en RDC avant d'être rendue administrable.

## Permissions

Les permissions granulaires sont enregistrées dans le système RBAC existant :

- `admin.settings.general.view` / `admin.settings.general.update`
- `admin.settings.real_estate.view` / `admin.settings.real_estate.update`
- `admin.settings.communication.view` / `admin.settings.communication.update`
- `admin.settings.security.view` / `admin.settings.security.update`
- `admin.settings.history.view`

La permission globale `admin.settings.view` reste compatible pour la lecture. Une permission globale historique `admin.settings.update` peut encore ouvrir la route au niveau du middleware, mais elle ne contourne pas le contrôle du registre : pour modifier un paramètre, un membre du personnel doit posséder la permission exacte du domaine. Le rôle administrateur conserve le comportement central déjà défini par le RBAC.

## Contrats API réutilisés / complétés

- `GET /api/v1/admin/settings` — paramètres visibles par l'utilisateur, avec filtres ;
- `GET /api/v1/admin/settings/grouped` — regroupement par domaine ;
- `GET /api/v1/admin/settings/group/{group}` — paramètres d'un domaine ;
- `GET /api/v1/admin/settings/{key}` — détail autorisé ;
- `PUT /api/v1/admin/settings/{key}` — modification typée ;
- `PUT /api/v1/admin/settings/bulk-update` et `PUT /api/v1/admin/settings/group/{group}` — opérations atomiques ;
- `GET /api/v1/admin/settings/{key}/history` — historique protégé ;
- `POST /api/v1/admin/settings/logo` — téléversement contrôlé du logo ;
- `GET /api/v1/app/about` — informations publiques construites explicitement à partir d'une liste blanche.

Les modifications transmettent `expected_version`. Une version périmée reçoit HTTP 409. Les modifications réussies augmentent la version, enregistrent l'auteur, le motif et l'événement, puis invalident les clés de cache concernées.

## Procédure pour ajouter un paramètre

1. Définir sa clé stable, son domaine, son type, sa valeur initiale, sa visibilité, sa validation, sa permission et son effet dans `PlatformSettingRegistry`.
2. Ajouter la valeur initiale dans une migration idempotente si elle doit exister dans les environnements déjà déployés ; le seeder sert au développement et ne doit pas écraser les valeurs existantes.
3. Ajouter le consommateur backend dans le service métier propriétaire. Ne jamais considérer Flutter comme l'autorité.
4. Ajouter ou adapter les tests : validation, permission, exposition publique, cache et scénario métier.
5. Vérifier que le domaine et les métadonnées sont correctement retournés ; l'écran Flutter génère le contrôle à partir du type et des métadonnées.
6. Documenter le comportement historique et l'effet de prise d'effet.

## Cache, restauration et dépannage

- Les lectures utilisent `Setting::get()` et le cache existant.
- Une écriture réussie invalide la clé du paramètre et le cache global des paramètres.
- Une valeur incorrecte est rejetée côté serveur ; l'ancienne valeur demeure inchangée.
- Une restauration se fait en appliquant à nouveau une valeur validée, avec un nouveau motif et une nouvelle entrée d'historique. L'historique n'est pas modifié rétroactivement.
- Si une valeur a été modifiée simultanément, HTTP 409 demande à l'administrateur de recharger les données avant de recommencer.
- Les erreurs administratives ne réutilisent pas silencieusement un ancien cache Flutter lorsque l'API échoue ou refuse l'accès.

## Secrets et données sensibles

Les secrets d'infrastructure restent dans l'environnement serveur ou un gestionnaire de secrets. Ils ne sont pas dans le registre, les Resources API publiques, les réponses Flutter ni l'historique des valeurs. Les journaux des tentatives refusées enregistrent la clé, la permission attendue et les champs en erreur, jamais la valeur invalide soumise.
