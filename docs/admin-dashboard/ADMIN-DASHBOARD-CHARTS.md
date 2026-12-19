# Graphiques immobiliers

## Séries implémentées

- Inscriptions : total, propriétaires (owner/seller), locataires (tenant/client), regroupés par jour ou mois.
- Publications : regroupées à partir de `published_at`, jamais du statut courant.
- Visites créées : regroupées à partir de `visits.created_at`.
- Avis créés et signalements d'avis créés : regroupés à partir de leurs dates de création.
- Tickets de support créés : regroupés à partir de `support_tickets.created_at`.
- Répartition des annonces publiées et normalement modérées par quartier et type de logement.
- Les quartiers sont regroupés après suppression des espaces périphériques et normalisation de la casse ; les synonymes géographiques ne sont pas fusionnés sans référentiel canonique.
- Les types de logement sont restitués avec des libellés français à partir des valeurs du référentiel existant.
- Répartition des visites créées pendant la période par chacun des neuf statuts canoniques.

## Limites historiques

Aucun graphique de stock historique des logements disponibles n'est calculé, car un historique complet des transitions d'annonces n'est pas démontré. La date de publication permet de compter les publications réelles, pas de reconstituer l'état historique de chaque annonce.

Le modèle ListingReview ne possède pas de date `published_at` : le graphique affiche les créations d'avis, et non une prétendue chronologie de publication.

Les requêtes de séries ne chargent que la colonne de date et parcourent les résultats avec un curseur pour éviter de matérialiser l'ensemble des modèles.
