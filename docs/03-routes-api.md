📦 FICHIER : docs/03-routes-api.md (Laravel API)

---

```markdown
# 🧭 ROUTES API - SHOPPRO

---

## 📋 URL DE BASE

```

http://127.0.0.1:8000/api/v1

```

---

## 🏠 DÉCOUVERTE LOGEFACILE

### Routes publiques

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/proprietaires?q=&page=&per_page=` | Liste paginée des propriétaires ayant des logements disponibles |
| GET | `/proprietaires/{ownerId}?page=&per_page=` | Profil public et annonces disponibles d'un propriétaire |
| GET | `/annonces` | Liste paginée des logements disponibles |
| GET | `/annonces/{listingId}` | Détail d'un logement disponible |

Un propriétaire n'apparaît qu'une fois dans la liste. Son compteur correspond à ses annonces actuellement visibles et disponibles. Le détail propriétaire ne retourne que ses propres annonces disponibles.

### Gestion des annonces propriétaire

Toutes les routes ci-dessous nécessitent une session authentifiée et le rôle propriétaire. Les listes sont paginées et limitées aux annonces du compte connecté. La liste accepte `search` (titre/quartier), `filter` (`all`, `available`, `draft`, `rented`, `flagged`, `archived`), `property_type`, `sort` (`recent`, `oldest`, `rent_asc`, `rent_desc`, `favorites`, `visits`), `page` et `per_page`.

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/owner/listings` | Liste filtrable et triable; retourne les compteurs réels de favoris et de visites |
| POST | `/owner/listings` | Créer une annonce en brouillon |
| GET | `/owner/listings/{listingId}` | Détail propriétaire avec photos ordonnées |
| PUT | `/owner/listings/{listingId}` | Modifier le titre, type, quartier, loyer, devise, chambres ou description |
| POST | `/owner/listings/{listingId}/publish` | Publier après validation des champs, de la modération et des photos |
| POST | `/owner/listings/{listingId}/unpublish` | Remettre en brouillon |
| PATCH | `/owner/listings/{listingId}/availability` | Passer entre `available` et `rented`; le passage à `rented` annule les demandes actives et visites confirmées futures avec historique et notification |
| POST | `/owner/listings/{listingId}/photos` | Ajouter une photo JPEG, PNG ou WebP (maximum 8 photos, 5 Mo chacune) |
| PUT | `/owner/listings/{listingId}/photos/order` | Réordonner la galerie (`photo_ids` doit contenir exactement les photos du logement) |
| DELETE | `/owner/listings/{listingId}/photos/{photoId}` | Supprimer une photo appartenant à cette annonce |
| DELETE | `/owner/listings/{listingId}` | Archiver l'annonce sans supprimer ses visites, favoris ou avis |
| POST | `/owner/listings/{listingId}/restore` | Restaurer une annonce archivée |

Une annonce publiée doit garder au moins une photo. Les statuts de publication et de disponibilité sont distincts; la demande ou la confirmation d'une visite ne marque jamais automatiquement le logement comme loué.

### Avis des logements

| Méthode | Endpoint | Accès | Description |
|---------|----------|-------|-------------|
| GET | `/annonces/{listingId}/reviews` | Public | Avis publiés et statistiques d'un logement (`rating`, `with_photos`, `sort_by`, pagination) |
| GET | `/me/annonces/{listingId}/reviews/eligibility` | Locataire | Vérifier si une visite terminée autorise un avis |
| POST | `/me/annonces/{listingId}/reviews` | Locataire | Publier un avis après une visite terminée, avec jusqu'à cinq photos |
| GET | `/owner/reviews/summary` | Propriétaire | Statistiques globales des avis reçus |
| GET | `/owner/reviews/listings` | Propriétaire | Avis et note moyenne regroupés par logement |
| GET | `/owner/reviews` | Propriétaire | Liste paginée et filtrable des avis de ses logements (`listing_id`, `rating`, `has_response`, `with_photos`) |
| POST / PUT | `/owner/reviews/{reviewId}/response` | Propriétaire | Publier ou modifier sa réponse publique à un avis |

Un locataire ne peut publier qu'un seul avis par logement, après une visite enregistrée comme terminée. Les routes propriétaires ne retournent que les avis des logements leur appartenant; seuls ces propriétaires peuvent répondre.

### Demandes de visite

Toutes les routes nécessitent une session authentifiée. Les routes `/me/visits` sont réservées aux locataires (y compris les anciens comptes `client`) ; les routes `/owner/visits` sont réservées aux propriétaires. Une visite ne réserve pas le logement : seul un créneau confirmé engage les participants.

| Méthode | Endpoint | Accès | Description |
|---------|----------|-------|-------------|
| POST | `/me/visits` | Locataire | Demander une visite (`listing_id`, `requested_for` futur, `message` facultatif) |
| GET | `/me/visits` | Locataire | Historique paginé des demandes du locataire (`listing_id`, `status`, `page`, `per_page`) |
| GET | `/me/visits/{visitId}` | Participant | Détail, participants et historique des changements |
| POST | `/me/visits/{visitId}/confirm` | Locataire | Confirmer une date acceptée par le propriétaire ou une nouvelle proposition |
| POST | `/me/visits/{visitId}/propose-time` | Participant | Proposer un autre créneau futur (`proposed_for`, motif facultatif) |
| POST | `/me/visits/{visitId}/cancel` | Participant | Annuler une demande active (`reason` facultatif) |
| GET | `/owner/visits` | Propriétaire | Visites reçues pour ses logements (`listing_id`, `status`, `page`, `per_page`) |
| GET | `/owner/visits/{visitId}` | Participant | Détail réservé au locataire et au propriétaire concernés |
| POST | `/owner/visits/{visitId}/accept` | Propriétaire | Accepter la date demandée ; le locataire doit ensuite la confirmer |
| POST | `/owner/visits/{visitId}/reject` | Propriétaire | Refuser une demande en attente (`reason` facultatif) |
| POST | `/owner/visits/{visitId}/confirm` | Propriétaire | Accepter une nouvelle date proposée par le locataire |
| POST | `/owner/visits/{visitId}/propose-time` | Propriétaire | Proposer un autre créneau futur |
| POST | `/owner/visits/{visitId}/cancel` | Propriétaire | Annuler une demande ou une visite active |
| POST | `/owner/visits/{visitId}/complete` | Propriétaire | Marquer une visite confirmée comme terminée après son horaire |
| POST | `/owner/visits/{visitId}/no-show` | Propriétaire | Signaler une absence après l'horaire confirmé |

Statuts métier : `pending`, `awaiting_tenant_confirmation`, `reschedule_pending`, `confirmed`, `rejected`, `cancelled`, `completed`, `no_show`, `expired`. Les transitions sont autorisées par le serveur et chaque changement est historisé. Une confirmation vérifie également qu'aucune autre visite confirmée du même propriétaire ne chevauche le créneau (durée de créneau actuelle : 60 minutes). « Aujourd'hui » et « À venir » sont des filtres temporels du client, pas des statuts persistés.

Le scheduler Laravel évalue les visites confirmées chaque minute et crée des rappels in-app pour les deux participants environ 24 heures et 1 heure avant le rendez-vous. Les rappels sont dédupliqués par visite, échéance et destinataire ; une annulation ou un report supprime l'éligibilité des rappels du créneau précédent.

---

## 🔐 AUTHENTIFICATION

### Routes publiques (sans token)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/auth/register` | Inscription |
| POST | `/auth/login` | Connexion |
| POST | `/auth/forgot-password` | Mot de passe oublié |
| POST | `/auth/reset-password` | Réinitialisation |
| POST | `/auth/refresh-token` | Rafraîchir le token |
| POST | `/auth/verify-email` | Vérifier email |
| POST | `/auth/resend-verification` | Renvoyer vérification |

### Routes protégées (auth:sanctum)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/auth/logout` | Déconnexion |
| POST | `/auth/logout-all` | Déconnexion totale |
| GET | `/auth/profile` | Voir profil |
| PUT | `/auth/profile` | Modifier profil |
| POST | `/auth/change-password` | Changer mot de passe |
| POST | `/auth/upload-avatar` | Upload avatar |
| GET | `/auth/check-token` | Vérifier token |

---

## 📦 PRODUITS

### Routes publiques

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/products` | Liste paginée |
| GET | `/products/{id}` | Détails |
| GET | `/products/featured` | En vedette |
| GET | `/products/popular` | Populaires |
| GET | `/products/recent` | Récents |
| GET | `/products/on-sale` | En promotion |
| GET | `/products/search` | Recherche |
| GET | `/products/filter` | Filtres avancés |
| GET | `/products/category/{id}` | Par catégorie |
| GET | `/products/brand/{id}` | Par marque |
| GET | `/products/{id}/similar` | Similaires |
| GET | `/products/{id}/reviews` | Avis du produit |

### Routes admin (auth:sanctum + role:admin)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/admin/products` | Créer |
| PUT | `/admin/products/{id}` | Modifier |
| DELETE | `/admin/products/{id}` | Supprimer |
| POST | `/admin/products/{id}/restore` | Restaurer |
| POST | `/admin/products/{id}/images` | Upload images |
| DELETE | `/admin/products/{id}/images/{imageId}` | Supprimer image |

### Routes vendeur (auth:sanctum + role:seller,admin)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/seller/products` | Produits du vendeur |
| POST | `/seller/products` | Créer |
| PUT | `/seller/products/{id}` | Modifier |
| DELETE | `/seller/products/{id}` | Supprimer |

---

## 🏷️ CATÉGORIES

### Routes publiques

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/categories` | Liste |
| GET | `/categories/{id}` | Détails |
| GET | `/categories/{id}/products` | Produits |
| GET | `/categories/{id}/subcategories` | Sous-catégories |

### Routes admin

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/admin/categories` | Créer |
| PUT | `/admin/categories/{id}` | Modifier |
| DELETE | `/admin/categories/{id}` | Supprimer |

---

## 🏪 MARQUES

### Routes publiques

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/brands` | Liste |
| GET | `/brands/{id}` | Détails |
| GET | `/brands/{id}/products` | Produits |

### Routes admin

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/admin/brands` | Créer |
| PUT | `/admin/brands/{id}` | Modifier |
| DELETE | `/admin/brands/{id}` | Supprimer |

---

## ❤️ FAVORIS

### Routes protégées (auth:sanctum)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/favorites` | Liste |
| POST | `/favorites/toggle/{productId}` | Toggle |
| DELETE | `/favorites/{id}` | Supprimer |

---

## ⭐ AVIS

### Avis commerciaux ShopPro (anciens endpoints)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/products/{id}/reviews` | Avis du produit |

### Routes protégées (auth:sanctum)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| POST | `/reviews` | Créer avis |
| PUT | `/reviews/{id}` | Modifier avis |
| DELETE | `/reviews/{id}` | Supprimer avis |

---

## 👑 ROUTES ADMIN (utilisateurs)

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/admin/users` | Liste utilisateurs |
| GET | `/admin/users/{id}` | Détails |
| PUT | `/admin/users/{id}` | Modifier |
| DELETE | `/admin/users/{id}` | Supprimer |
| PUT | `/admin/users/{id}/role` | Changer rôle |

---

## 📊 STATISTIQUES

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/admin/stats/products` | Stats produits |
| GET | `/admin/stats/categories` | Stats catégories |
| GET | `/admin/stats/brands` | Stats marques |

---

## 📋 FILTRES DISPONIBLES

### GET `/products/filter`

| Paramètre | Type | Description |
|-----------|------|-------------|
| `category_id` | int | Filtrer par catégorie |
| `brand_id` | int | Filtrer par marque |
| `min_price` | float | Prix minimum |
| `max_price` | float | Prix maximum |
| `in_stock` | bool | En stock uniquement |
| `min_rating` | float | Note minimale |
| `on_sale` | bool | En promotion |
| `sort_by` | string | Tri (price, name, rating, popularity) |
| `sort_direction` | string | asc ou desc |
| `page` | int | Numéro de page |
| `per_page` | int | Éléments par page |

---

## 📋 RÉSUMÉ

Ce fichier documente :
- ✅ Les 40+ routes API
- ✅ Les endpoints par catégorie
- ✅ Les middlewares requis
- ✅ Les filtres disponibles
```

---

## 🔄 ROUTES AJOUTÉES (31/08/2026)

### 🎠 Bannières

| Méthode | Endpoint | Description |
|---------|----------|-------------|
| GET | `/banners` | Liste des bannières actives |
| GET | `/banners/{id}` | Détails d'une bannière |
| POST | `/admin/banners` | Créer (admin) |
| PUT | `/admin/banners/{id}` | Modifier (admin) |
| DELETE | `/admin/banners/{id}` | Supprimer (admin) |
```