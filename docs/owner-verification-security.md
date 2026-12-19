# Vérification immobilière des propriétaires — exploitation et sécurité

## Périmètre

Le module `owner_verification` est un domaine immobilier indépendant des soumissions KYC commerciales de `Seller`. Il conserve le compte `User` commun, mais utilise ses propres dossiers, justificatifs, demandes de correction et événements.

Aucune ancienne soumission KYC commerciale n'est convertie automatiquement. Les anciennes tables et routes KYC vendeur restent inchangées. Un compte portant encore le rôle historique `seller` peut démarrer un nouveau dossier immobilier, mais il doit fournir les justificatifs immobiliers exigés ; son ancien KYC commercial ne lui confère aucun statut vérifié.

## Migration et permissions

Après déploiement du code :

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder
```

Les permissions ajoutées sont :

- `admin.owners.view`
- `admin.owners.view` (données de contact du propriétaire)
- `admin.owners.verification.view`
- `admin.owners.verification.history.view`
- `admin.owners.verification.assign`
- `admin.owners.verification.review`
- `admin.owners.verification.correct`
- `admin.owners.verification.approve`
- `admin.owners.verification.reject`
- `admin.owners.verification.reverify`
- `admin.owners.verification.documents.view`
- `admin.owners.verification.documents.download`

Le rôle `admin` conserve le bypass administratif central. Les rôles du personnel doivent recevoir explicitement les permissions nécessaires depuis le module central des rôles. L'accès aux documents est distinct de l'accès aux dossiers.

## Stockage documentaire et antivirus

- Le disque par défaut est `local`, configuré dans Laravel sous `storage/app/private`.
- Ne pas configurer `OWNER_VERIFICATION_DISK` vers un disque public.
- Les noms stockés sont des UUID opaques ; aucun chemin ni URL de stockage n'est retourné à Flutter.
- Les formats autorisés sont JPEG, PNG et PDF ; la détection MIME serveur et la taille maximale sont vérifiées.
- Le scan ClamAV est exécuté avant de rendre le fichier disponible à l'examen.
- Définir `OWNER_VERIFICATION_CLAMAV_BINARY` avec le chemin absolu vers le binaire `clamscan` sur chaque environnement d'exécution.
- Si le binaire est absent, inaccessible ou renvoie un résultat d'erreur, le document reçoit un état `unavailable` ou `failed`. Il n'est jamais traité comme sain.
- Seuls les documents `clean` peuvent être consultés par les agents ou contribuer à l'approbation.
- Le scan est actuellement synchrone pendant le téléversement. Les environnements de production doivent prévoir le binaire ClamAV et ses mises à jour de signatures.

Vérifier après déploiement :

```bash
clamscan --version
```

Le stockage local privé n'est approprié que si le déploiement utilise un volume persistant et partagé entre les instances concernées. Pour plusieurs instances ou des conteneurs éphémères, configurer un disque objet privé partagé et vérifier la compatibilité du scanner avec le flux temporaire d'upload avant d'activer le module.

## Contrats API

Propriétaire :

- `GET /api/v1/owner/verification`
- `POST /api/v1/owner/verification`
- `PATCH /api/v1/owner/verification/{case}`
- `POST /api/v1/owner/verification/{case}/documents`
- `DELETE /api/v1/owner/verification/{case}/documents/{document}`
- `POST /api/v1/owner/verification/{case}/submit`
- `POST /api/v1/owner/verification/{case}/corrections/{correction}/respond`
- `GET /api/v1/owner/verification/history`

Administration :

- `GET /api/v1/admin/owner-verifications`
- `GET /api/v1/admin/owner-verifications/stats`
- `GET /api/v1/admin/owner-verifications/agents`
- `GET /api/v1/admin/owner-verifications/cases/{case}`
- `POST /api/v1/admin/owner-verifications/cases/{case}/assign`
- `POST /api/v1/admin/owner-verifications/cases/{case}/start-review`
- `POST /api/v1/admin/owner-verifications/cases/{case}/request-correction`
- `PATCH /api/v1/admin/owner-verifications/cases/{case}/documents/{document}/review`
- `POST /api/v1/admin/owner-verifications/cases/{case}/approve`
- `POST /api/v1/admin/owner-verifications/cases/{case}/reject`
- `POST /api/v1/admin/owner-verifications/cases/{case}/request-reverification`
- `GET /api/v1/admin/owner-verifications/cases/{case}/documents/{document}/download` (permission `admin.owners.verification.documents.download`)
- `GET /api/v1/admin/owner-verifications/cases/{case}/documents/{document}`

La consultation d'un document est un flux authentifié, pas une URL publique. L'accès est journalisé.

## Règle de publication

La publication et la visibilité publique d'une annonce exigent un dossier immobilier approuvé avec `identity_status=verified` et `authority_status=verified`. Les annonces existantes appartenant à des propriétaires non vérifiés ne sont plus exposées dans le catalogue public jusqu'à ce que le propriétaire satisfasse cette règle. Les brouillons restent disponibles dans l'espace propriétaire.

L'état du compte et la modération individuelle des annonces restent des contrôles distincts.

## Conservation et conformité

Aucune durée de conservation ni suppression automatique n'est codée à ce stade. La politique de conservation, les cas de fermeture de compte, les obligations légales et les procédures de suppression exceptionnelle doivent être validés avant d'activer une purge automatisée. Ne pas supprimer manuellement les dossiers et événements pour masquer une décision antérieure.

## Vérifications

À exécuter dans l'environnement API :

```bash
php artisan test --filter=OwnerVerificationWorkflowTest
php artisan test --filter=ListingApiTest
php artisan test --filter=ListingFavoriteAndPublicApiTest
php artisan test --filter=VisitWorkflowTest
php artisan migrate:fresh --seed
```

À exécuter dans l'environnement Flutter :

```bash
flutter pub get
flutter analyze
flutter test
```
