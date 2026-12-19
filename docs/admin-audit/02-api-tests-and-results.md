# Tests et résultats — inventaire initial API

**Exécution :** aucune suite n'a été lancée dans un environnement local ou CI pendant cette étape distante. Les statuts GitHub du commit de référence ne retournent aucun check ; résultat non vérifié.

## Tests repérés dans l'arbre

- `tests/Feature/AdminLogeFacileTest.php` : dashboard immobilier, filtres annonces, modération, masquage public.
- `tests/Feature/AdminGovernanceWorkflowTest.php` : workflow documents légaux, permissions staff, FAQ et audit.
- `tests/Feature/AdminNotificationManagementTest.php` : gestion administrative des notifications.
- `tests/Feature/VisitWorkflowTest.php` : cycle de vie des visites.
- `tests/Feature/SupportTicketApiTest.php` : tickets et messages support.
- `tests/Feature/ListingReviewTest.php` : avis logements et signalements.
- `tests/LegacyShopPro/*` : rapports commerciaux historiques.

## Limites à ne pas masquer

La présence de ces tests ne prouve pas :
- que toutes les routes administratives sont couvertes ;
- que les permissions staff sont attribuables et correctement appliquées ;
- que les identifiants croisés sont refusés ;
- que les effets sur les notifications sont corrects après commit ;
- que les tests passent sur la baseline retenue.

## Exécution à prévoir

Dans une base isolée et explicitement non-production : suite PHPUnit ciblée, suite complète, migrations de test, seeders requis, puis scénarios d'autorisation 401/403/404/422/409 et vérification des écritures. Ne pas exécuter `migrate:fresh` ni `db:wipe` sur une base utile.
