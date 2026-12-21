# Phase 10 — Centre de support LogeFacile

## Audit de l’existant

| Domaine | État | Décision |
| --- | --- | --- |
| Tickets et messages | `SupportTicket` et `TicketMessage` servent aux parcours utilisateur et admin ; aucun modèle parallèle admin. | Conserver. |
| Modèle métier | Catégories LogeFacile, `annonce_id` et `visit_id` optionnels existent. `order_id` est un héritage nullable conservé pour les anciennes lignes. | Conserver les données historiques sans les réutiliser pour les nouveaux tickets. |
| API admin | Inbox paginée avec filtres serveur, détail, affectation, priorité, statuts, réponses, statistiques et agents. | Conserver et compléter les droits de transition. |
| Confidentialité | Policy, données personnelles masquées, pièces jointes sur disque privé et téléchargement autorisé/audité. | Conserver. Pas de notes internes introduites. |
| Workflow | Transitions validées sous verrou transactionnel ; réouverture motivée ; historique dans l’audit ; notifications après écriture. | Conserver. |
| Flutter | API authentifiée, providers, inbox avec recherche/filtres/pages, détail, messages et actions. | Conserver ; les actions visibles suivent les permissions. |

## Correction Phase 10

Les changements de statut dépendaient jusque-là de `admin.support.manage` uniquement. Le middleware, la Policy et le service vérifient maintenant, selon l’action, `admin.support.change_status`, `admin.support.resolve`, `admin.support.close` ou `admin.support.reopen`. L’ancien droit `admin.support.manage` continue d’autoriser toutes ces actions pour compatibilité. Les permissions sont déclarées au catalogue central, et Flutter filtre les transitions accessibles tout en laissant Laravel refaire chaque contrôle. Une nouvelle affectation notifie l’agent choisi même si le statut était déjà en cours ; l’API des agents ne renvoie plus leur adresse e-mail.

## Vérification exécutée

- Backend : `php vendor/bin/phpunit tests/Feature/AdminSupportInboxTest.php tests/Feature/SupportTicketApiTest.php --no-coverage` — 23 tests réussis, 80 assertions.
- Le test ajouté confirme qu’un agent ayant seulement `change_status` peut faire avancer un ticket, mais ne peut pas le résoudre.
- Le test Flutter `test/features/admin/presentation/pages/admin_support_screens_test.dart` a été lancé avec et sans résolution de paquets, mais Flutter n’a rendu aucune sortie ; le processus a été interrompu. La vérification Flutter reste à confirmer.
