# Validation Phase 4 — état de livraison

## État courant

La fonctionnalité est soumise à validation dans la PR API #33 et la PR Flutter #40. La PR API consolide également les modifications de sécurité Phase 3, car la PR Phase 3 précédente a été fermée sans fusion.

- API : `feat/phase-4-admin-dashboard-rebased` → `logefacile-phase-1`.
- Mobile : `feat/phase-4-admin-dashboard-main` → `logefacile-phase-1`.
- Aucun merge n'est autorisé tant que les deux CI ne sont pas vertes sur leurs derniers SHA et que le contrat croisé n'a pas été vérifié.

## Implémenté

- Service dashboard existant enrichi, sans créer un deuxième dashboard.
- Conservation des huit indicateurs historiques et distinction des états immobiliers.
- Compteur d'annonces en attente de modération fondé sur `moderation_status=pending`.
- Statistiques de visites sur les neuf statuts canoniques.
- Avis créés, signalements d'avis et file active de support.
- Séries pour inscriptions, publications, visites, avis, signalements et tickets créés.
- Distributions des annonces par quartier/type et des visites par statut.
- Périodes personnalisées, fuseau IANA, limite de durée et rejet des dates futures.
- Activité récente paginée, dates ISO-8601, cibles typées et minimisation des données.
- Filtrage des groupes et métadonnées indisponibles selon les permissions.
- Flutter : modèle, repository, Provider, période personnalisée, graphiques, répartitions, activité récente et affichage explicite des indicateurs indisponibles.
- Tests backend et tests Dart de désérialisation/pagination.

## Limites métier explicites

- Vérification des propriétaires : workflow dédié absent.
- Visites contestées : mécanisme de contestation absent.
- Notifications administratives à traiter : boîte de réception absente.
- Stock historique des logements disponibles : transitions historiques non conservées.
- Publication des avis : pas de colonne `published_at`; le graphique mesure les créations d'avis.
- Destinations administratives des détails de visites, signalements d'avis et tickets : non disponibles dans le mobile audité. Ces événements ne sont donc pas rendus cliquables.

Ces limites ne sont pas remplacées par des compteurs artificiels à zéro.

## Contrôles restant obligatoires

- CI complète API sur le dernier SHA, y compris PHPUnit et migration MariaDB 10.4.
- CI complète Flutter sur le dernier SHA, y compris analyse, tests et non-régression.
- Revue des tests de permissions, routes non répertoriées, comptes inactifs et versions optimistes.
- Vérification croisée du contrat JSON API/Dart.
- Vérification complémentaire des plans d'exécution et de la latence sur un volume de production supérieur au jeu synthétique de 100 annonces et 100 visites.
- Tests responsive et de navigation sur appareils ciblés.
- Vérification finale de non-régression des parcours propriétaire et locataire.

La Phase 4 ne sera déclarée terminée qu'après obtention de ces preuves sur les commits finaux.
