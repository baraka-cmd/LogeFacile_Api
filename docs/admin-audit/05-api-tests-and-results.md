# Tests API et résultats de validation

**Référence du code observé :** `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**Statut d'exécution :** aucun test PHPUnit n'a été lancé dans un environnement local contrôlé au cours de cet audit distant.

## 1. Suites repérées

- `tests/Feature/AdminLogeFacileTest.php`
- `tests/Feature/AdminGovernanceWorkflowTest.php`
- `tests/Feature/AdminNotificationManagementTest.php`
- `tests/Feature/VisitWorkflowTest.php`
- `tests/Feature/SupportTicketApiTest.php`
- `tests/Feature/ListingReviewTest.php`
- `tests/Feature/VisitReminderCommandTest.php`
- Tests profil, recherche, annonces propriétaire et fonctionnalités legacy.

La présence d'un fichier de test n'indique ni son exécution ni sa réussite sur le SHA courant.

## 2. Résultats CI retrouvés

- SHA API `d6208a4280de92b7bf90c37e5a521833e195f344` sur `logefacile-phase-1` : workflows de régression profil et recherche terminés avec succès.
- SHA `0049ef01467973381a0f72d544770aba3a20da3a` sur `main` : workflows qualité Laravel et intégration API terminés avec succès.
- SHA actuel de `main` `93b0620c7be8f155ef4ddc69a9df0abeadf89f45` : aucun workflow push retrouvé par la requête exacte de ce SHA.
- Les statuts CI verts des anciens SHA ne valident pas le SHA courant.

## 3. Scénarios indispensables non démontrés

- Accès anonyme (401), locataire/propriétaire (403), personnel autorisé et personnel sans permission.
- Attribution/refus de chaque permission, y compris celles absentes de la liste blanche.
- IDOR/BOLA sur annonces, utilisateurs, KYC, documents, tickets, avis et visites.
- Contrôle des propriétés sensibles et mass assignment.
- Double soumission, concurrence et idempotence sur transitions et campagnes.
- Historique et journalisation avec acteur, ressource, motif et valeurs modifiées.
- Notification créée uniquement après une transition réussie.
- Pagination et filtres exacts des endpoints administratifs.
- Comportement des routes commerciales lorsque `legacy.commerce_enabled` est false/true.

## 4. Plan d'exécution local requis

Sur un clone propre et une base dédiée non-production :
1. Relever `php -v`, `composer --version`, le moteur et la version DB.
2. Vérifier `php artisan migrate:status` et les variables d'environnement de test.
3. Préparer une base vide dédiée aux tests, jamais une base de données utilisateur.
4. Lancer les tests ciblés admin, gouvernance, visites, avis et support.
5. Lancer ensuite `php artisan test` complet.
6. Conserver commandes, sorties, durée, SHA et éventuels tests ignorés.
7. Rejouer les tests de permissions avec utilisateurs admin, admin_staff, owner et tenant.

Aucune commande de test ou migration n'est revendiquée comme exécutée ici.
