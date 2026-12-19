# Audit du dashboard général LogeFacile

## Périmètre

L'audit couvre le contrôleur, le service, la Resource, les routes et les modèles déjà utilisés par le dashboard immobilier. Le dashboard commercial historique SHOPPRO reste séparé.

## Sources confirmées

- Utilisateurs : `users.created_at`, relations `roles`.
- Annonces : table `annonces`, champs `status`, `moderation_status`, `availability_status`, `published_at`, `neighborhood`, `property_type`.
- Visites : `visits` et `visit_status_histories`.
- Avis : `listing_reviews` et `listing_review_reports`.
- Assistance : `support_tickets`.
- Fuseau et dates : horodatages Laravel, conversion explicite des bornes locales vers UTC pour les requêtes.

## Limites métier constatées

- Aucun workflow de vérification immobilière des propriétaires n'est confirmé. Le KYC vendeur ne doit pas être utilisé comme substitut.
- Aucun statut ni workflow de contestation de visite n'est présent dans les neuf statuts canoniques.
- Aucun état de boîte de réception de notifications administratives n'est disponible.
- L'historique de transitions d'annonces n'est pas démontré. Les courbes de stock historique disponible ne doivent donc pas être reconstruites à partir du statut courant.

## Décision

Les métriques dépendant de ces workflows sont signalées comme indisponibles et ne sont pas remplacées par des zéros trompeurs. Les huit compteurs historiques sont conservés et enrichis sans utiliser les agrégats commerciaux SHOPPRO.
