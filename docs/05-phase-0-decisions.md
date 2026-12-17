# Decisions - Phase 0

## Decision architecturale

Conserver l'architecture SHOPPRO existante, adapter les concepts et eviter les recreations paralleles.

## Conservations

- Sanctum et refresh tokens.
- Roles/permissions et middlewares.
- Form Requests, Resources, Policies.
- Architecture Flutter par fonctionnalites.
- Providers comme controllers de presentation.
- Stockage local et mecanismes hors connexion existants.
- Notifications, support et contenu seulement lorsqu'ils seront reaudites.

## Adaptations

- `client` vers `tenant`.
- `seller` vers `owner`.
- Produits vers annonces.
- Disponibilite commerciale vers statut immobilier.
- Favoris produits vers favoris annonces.
- Navigation vendeur vers navigation proprietaire.
- Identite ShopPro vers LogeFacile.

## A remplacer

- Les appels API principaux: Dio vers le package `http`.
- Les recherches produits: filtres quartier/loyer/chambres.
- Les formulaires commerciaux: formulaire de logement.
- Les tests fondes sur les routes produits.

## Hors perimetre initial

- Panier, commande, paiement, livraison, livreur, stock, promotion, retour, remboursement.

## Validation Phase 0

- Deux reposidentifies sur les commits locaux de reference.
- Deux remotes `shoppro-upstream` configures.
- Deux branches `logefacile-phase-0` creees.
- API: Composer installe, PHP 8.6 compatible avec PHP ^8.3.
- Mobile: Flutter 3.44.9, Dart 3.12.2, architecture inventoriee.
- Favoris identifies comme incomplets cote API.
- Dio identifie comme client actuel, HTTP prepare comme migration obligatoire.
