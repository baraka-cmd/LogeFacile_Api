# Phase 9 — Avis immobiliers et modération

## Périmètre métier

Le module immobilier repose exclusivement sur `ListingReview`, `ListingReviewReport` et `ListingReviewModerationEvent`. Il ne réutilise pas le système commercial `Review` / `AdminReviewController`.

- Un locataire ne peut publier qu'un seul avis par logement après une visite terminée vérifiée côté serveur.
- L'avis reste rattaché au logement, au locataire et au propriétaire enregistré au moment de sa création.
- Le propriétaire consulte les avis de ses logements et répond à un avis déterminé. Les anciennes réponses sont conservées dans l'historique.
- Les avis négatifs ne sont pas masqués pour leur seule note : une décision de modération exige un motif et une justification.
- Les signalements ont leur propre cycle de vie et leurs événements sont conservés dans l'historique immuable.
- L'administration dispose d'une liste générale, d'une file des signalements, de filtres, de statistiques, d'un détail et des actions de modération contrôlées par permissions.
- Le détail n'inclut le contenu des signalements que si l'agent possède aussi la permission de consultation des signalements; les compteurs total et ouvert restent calculés côté serveur.

## Médias des avis

Les pièces jointes d'avis sont stockées sur le disque privé `local`, jamais sur le disque public. L'API retourne une URL de ressource contrôlée :

- un média d'un avis publié est consultable publiquement ;
- un média d'un avis masqué retourne une réponse 404 aux visiteurs non autorisés ;
- l'accès administratif à un média masqué exige la permission `admin.listing_reviews.view_sensitive_data`.
- le téléchargement utilise un flux authentifié/autorisé sans dépendre des métadonnées de taille du disque, et renvoie des en-têtes de contenu privés.

## Parcours Flutter et filtres

Le centre administratif Flutter sépare la liste de tous les avis de la file des signalements. La recherche, la publication, l'état des signalements, la présence de signalement, les catégories de note, la note exacte, les dates, le logement et le propriétaire sont transmis au backend. Les dates sont aussi appliquées à la file de signalements. La pagination et les actions restent pilotées par les contrats API.

Le détail affiche l'état et la date de création des comptes auteur/propriétaire sans exposer les coordonnées de contact. L'espace propriétaire utilise les endpoints dédiés `owner/reviews` et `owner/reviews/listings`, avec un filtre d'annonce côté serveur; une réponse reste une ressource distincte et historisée.

La migration `2026_12_19_180000_secure_listing_review_media` déplace les anciens fichiers du disque public vers le disque privé et supprime leur copie publique. Son rollback est volontairement sans effet : remettre ces fichiers sur le disque public réexposerait des médias d'avis éventuellement masqués.

## Historique du propriétaire

Les nouveaux avis enregistrent un snapshot de `owner_id` à leur création. Pour les avis antérieurs à cette migration, le backfill utilise le propriétaire actuel de l'annonce disponible en base. Si l'annonce a changé de propriétaire avant la migration et qu'aucun historique de transfert n'existe, l'ancien propriétaire ne peut pas être reconstitué de manière fiable. Cette limite historique est conservée explicitement plutôt que de présenter une donnée supposée comme une certitude.

## Vérifications

La CI Phase 9 exécute les tests de régression `AdminListingReviewModerationTest` et `ListingReviewTest`. La CI générale exécute la suite Laravel complète et vérifie également les migrations sur MariaDB 10.4. Le dépôt Flutter exécute l'analyse ciblée des écrans/providers d'avis, les tests associés et la suite Flutter.

Les vérifications de sécurité portent notamment sur l'accès aux avis, l'autorisation de modération, la séparation des permissions de médias sensibles, la confidentialité des pièces jointes d'avis masqués et la conservation de l'historique.
