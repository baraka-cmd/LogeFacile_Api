# Tests API et résultats de validation

**Référence de la PR d'audit :** `audit/admin-phase-0`, SHA `f13932e817103d3516fe5060ec852fd54b71cc46`.  
**Résultat :** workflows API exécutés sur ce SHA et terminés avec succès.

## 1. Résultats CI observés

<badge color="success">Réussis</badge> **Laravel quality checks — run 50478111476**

- Job `test` : succès.
- Étapes : checkout, configuration PHP, installation Composer, préparation de l'environnement, génération de clé, `php artisan test` — toutes terminées avec succès.
- Job `mariadb-migrations` : succès.
- Étapes : MariaDB 10.4, installation Composer, `php artisan migrate:fresh --force` sur la base CI isolée, puis `php artisan db:seed` — toutes terminées avec succès.

<badge color="success">Réussi</badge> **LogeFacile owner listings API quality — run 50478111516**

- Job `owner-listings` : succès.
- Tests de régression annonces propriétaire terminés avec succès.

Liens des exécutions :
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478111476
- https://github.com/baraka-cmd/LogeFacile_Api/actions/runs/50478111516

## 2. Tests repérés dans le dépôt

- `tests/Feature/AdminLogeFacileTest.php`
- `tests/Feature/AdminGovernanceWorkflowTest.php`
- `tests/Feature/AdminNotificationManagementTest.php`
- `tests/Feature/VisitWorkflowTest.php`
- `tests/Feature/SupportTicketApiTest.php`
- `tests/Feature/ListingReviewTest.php`
- `tests/Feature/VisitReminderCommandTest.php`
- Tests profil, recherche, annonces propriétaire et fonctionnalités legacy.

## 3. Ce que la CI prouve et ne prouve pas

Elle prouve que les jobs exécutés par ces workflows ont réussi sur le SHA de la branche d'audit, lequel ne contient que les documents d'audit en plus de la base main.

Elle ne prouve pas à elle seule :
- l'absence de BOLA/IDOR sur toutes les routes ;
- l'assignabilité et le comportement de chaque permission staff ;
- le fonctionnement d'une future inbox support ou d'une supervision admin des visites ;
- la validité des données d'une base locale ou de production ;
- l'intégration des branches concurrentes Phase 2/3 ;
- le bon fonctionnement des appels Flutter réels.

## 4. Scénarios de sécurité restant à exécuter ou compléter

- 401 anonyme ; 403 locataire/propriétaire ; accès et refus admin_staff selon permissions.
- Attribution/refus de chaque permission, y compris les permissions absentes de la liste blanche main.
- IDOR/BOLA sur annonces, utilisateurs, KYC, documents, tickets, avis et visites.
- Contrôle des propriétés sensibles et mass assignment.
- Double soumission, concurrence et idempotence sur transitions et campagnes.
- Historique et journalisation avec acteur, ressource, motif et valeurs modifiées.
- Notification créée uniquement après transition réussie.
- Comportement des routes commerciales lorsque `legacy.commerce_enabled` est false/true.

## 5. Exécution locale encore nécessaire

Le CI utilise son propre environnement isolé. Pour accepter la Phase 0, il reste à exécuter la baseline choisie dans un clone local isolé, comparer la configuration PHP/DB et conserver les résultats. Ne jamais lancer `migrate:fresh` sur une base utile.
