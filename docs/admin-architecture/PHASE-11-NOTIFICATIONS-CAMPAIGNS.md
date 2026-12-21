# Phase 11 — Notifications et campagnes LogeFacile

## Audit des composants existants

| Composant | État vérifié | Décision |
| --- | --- | --- |
| Notifications événementielles | Notifications persistées dans la table existante, clés de déduplication, préférences par événement, liens vers les ressources. Les services couvrent comptes, annonces, favoris, visites, avis, support et vérification. | Conserver les services métier existants ; l’in-app est le canal vérifié. |
| Inbox administrative | Endpoints et écran admin distincts ; l’accès est limité à l’inbox propre de l’agent. | Conserver ; pas d’accès transversal aux notifications personnelles des utilisateurs. |
| Campagnes | Brouillon, aperçu serveur, approbation distincte pour audience `all`, planification, annulation, snapshots, livraisons par utilisateur, reprises idempotentes, statistiques et audit. | Conserver le workflow et les tables existantes. |
| Diffusion | Le canal `in_app` est configuré. La file asynchrone et la commande planifiée sont présentes ; un driver `sync` est refusé pour envoi, planification et reprise. | N’annoncer ni push, e-mail ni SMS comme opérationnels. |
| Flutter | API et écran de campagne existaient, mais la création omettait le champ `name` obligatoire et la liste utilisait un chargement limité avec filtres locaux. | Corriger le contrat et brancher recherche, audience, statut et pagination sur l’API. |

## Changements appliqués

- Le formulaire Flutter gère le nom interne obligatoire et peut modifier un brouillon.
- La liste de campagnes appelle l’API pour la recherche, l’audience, le statut et les pages suivantes. Les réponses obsolètes ne remplacent pas les filtres les plus récents.
- L’écran permet la prévisualisation serveur, la soumission en révision, l’approbation ou la demande de corrections, l’envoi, la planification, l’annulation, la reprise après échec et la consultation des résultats/destinataires.
- Les actions sont masquées selon les permissions et l’approbation requise ; Laravel garde la validation finale.
- Une campagne planifiée ne fige plus son audience dès la programmation. Le scheduler la fige au lancement effectif, puis le job réévalue l’activité et les préférences avant chaque livraison.
- Les erreurs de validation de l’API des campagnes remontent maintenant leur message utile à l’écran.

## Vérifications

- Backend : `php vendor/bin/phpunit tests/Feature/AdminNotificationManagementTest.php tests/Feature/LogeFacileNotificationTest.php tests/Feature/CustomerNotificationApiTest.php --no-coverage` — 21 tests réussis, 134 assertions.
- Flutter : `flutter test --no-pub test/features/admin/presentation/pages/admin_notification_campaigns_screen_test.dart` — test widget réussi.
- Dart formatter : les trois fichiers Flutter concernés sont formatés. Le formatter affiche ensuite une erreur de télémétrie car son fichier de session dans le profil Windows n’est pas modifiable ; il indique néanmoins `Formatted 3 files (0 changed)` à la dernière passe.
