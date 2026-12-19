# Graphiques immobiliers

## Séries implémentées

- Inscriptions : total, propriétaires (owner/seller), locataires (tenant/client), regroupés par jour ou mois.
- Publications : regroupées à partir de `published_at`, jamais du statut courant.
- Visites créées : regroupées à partir de `visits.created_at`.
- Répartition actuelle des annonces publiées et non retirées par quartier et type de logement.

## Limites historiques

Aucun graphique de stock historique des logements disponibles n'est calculé, car un historique complet des transitions d'annonces n'est pas démontré. La date de publication permet de compter les publications réelles, pas de reconstituer l'état historique de chaque annonce.

Les requêtes de séries ne chargent que la colonne de date et parcourent les résultats avec un curseur pour éviter de matérialiser l'ensemble des modèles.
