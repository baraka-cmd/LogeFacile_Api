# Phase 8 — Supervision des visites

## Architecture vérifiée

La supervision réutilise `Visit`, `VisitService` et `VisitStatusHistory`. Les routes admin de consultation sont servies par `AdminVisitController` et `AdminVisitService`; aucune route d’administration ne change directement l’état métier d’une visite. Les contestations sont des dossiers séparés (`VisitDispute`) avec leurs événements, messages et preuves privés.

## Parcours disponibles

- Liste paginée, recherche et filtres backend sur statut, période, participants, annonce, quartier, absence déclarée, contestation et agent affecté.
- Détail de visite avec annonce, participants, créneaux, motifs, historique, contestations et lien vers la fiche admin de l’annonce.
- Cycle de contestation avec ouverture participant/admin, affectation, demandes d’explications et de preuves, réponse append-only, escalade, résolution motivée ou clôture sans suite.
- Téléchargement de preuve soumis à la permission dédiée, au contrôle que la preuve appartient au dossier demandé et à un stockage privé.

## Correctif de cette revue

L’endpoint `/admin/visits/stats` calculait auparavant plusieurs nombres avec des requêtes globales, sans appliquer la période ni les filtres de participants/annonce utilisés par la supervision. Il valide maintenant les mêmes filtres que la liste et calcule les indicateurs dans le périmètre filtré. Le filtre de statut de la table est volontairement exclu du calcul des cartes pour qu’elles gardent une vue d’ensemble pendant le filtrage d’une seule catégorie.

## Permissions et limites

Les permissions `admin.visits.*` et `admin.visit_disputes.*` restent dans le catalogue central. Les coordonnées et vérifications propriétaire sont conditionnelles aux permissions dédiées. La page ne donne pas à l’administration de commandes ordinaires pour accepter, annuler ou terminer une visite.

## Vérification

Suites API exécutées : `AdminVisitSupervisionTest`, `AdminVisitLegacySupervisionTest`, `VisitWorkflowTest` et `VisitReminderCommandTest` — **42 tests réussis, 267 assertions**. `git diff --check` passe dans l’API et le mobile. L’exécution Flutter ciblée n’a pas démarré dans cet environnement : `flutter test test/features/admin/visits/admin_visit_models_test.dart` est restée sans sortie et a été interrompue; ce point reste à revalider dans un environnement Flutter opérationnel.
