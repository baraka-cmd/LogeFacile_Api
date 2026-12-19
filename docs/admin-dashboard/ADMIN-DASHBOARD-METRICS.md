# Dictionnaire des métriques du dashboard

| Identifiant | Source | Règle |
|---|---|---|
| total_utilisateurs | users | Comptes non supprimés logiquement |
| total_proprietaires | users + roles | Rôles owner et seller (seller conservé pour compatibilité historique) |
| total_locataires | users + roles | Rôles tenant et client (client conservé pour compatibilité historique) |
| total_annonces | annonces | Annonces non supprimées logiquement |
| annonces_publiees | annonces | status=published et moderation_status=normal |
| logements_disponibles | annonces | Annonces publiées normales avec availability_status=available |
| logements_loues | annonces | Annonces publiées normales avec availability_status=rented |
| annonces_retirees | annonces | moderation_status=removed ; distinct des annonces louées ou brouillons |
| annonces_brouillons | annonces | status=draft |
| annonces_en_attente_moderation | annonces | moderation_status=pending |
| annonces_signalees | annonces | moderation_status=flagged ; une annonce n'est comptée qu'une fois |
| inscriptions.total | users | created_at dans la période |
| inscriptions.proprietaires | users + roles | Rôle owner ou seller et created_at dans la période |
| inscriptions.locataires | users + roles | Rôle tenant ou client et created_at dans la période |
| annonces.creees | annonces | created_at dans la période |
| annonces.publiees | annonces | published_at dans la période |
| visites.created | visits | created_at dans la période |
| visites.by_status | visits | Les neuf statuts canoniques, statut courant des visites créées dans la période |
| avis.publies | listing_reviews | status=published et created_at dans la période |
| avis.signalements_ouverts | listing_review_reports | status=open et created_at dans la période |
| support.ouverts | support_tickets | File active selon l'ENUM réellement migré : open, pending, reopened, tous âges |
| support.urgents | support_tickets | priority=urgent et statut dans la file active, tous âges |
| support.crees | support_tickets | created_at dans la période |

## Séries et distributions

- `charts.inscriptions` : comptes créés, ventilés total/propriétaires/locataires.
- `charts.publications_annonces` : événements datés de `published_at`.
- `charts.visites_creees` : demandes créées par date.
- `charts.avis_crees` et `charts.signalements_avis` : créations par date, sans prétendre reconstituer la date de publication d'un avis.
- `charts.tickets_support_crees` : tickets créés par date, distincts de la file de tickets actifs.
- `distributions.quartiers`, `distributions.types_logements` et `distributions.visites_par_statut`.

## Règles et limites

- « Brouillon », « en attente de modération », « signalé » et « retiré » sont des états distincts.
- Les logements loués sont comptés uniquement parmi les annonces publiées et normalement modérées.
- Les tickets actifs ne sont pas limités à la période : le dashboard montre la file actuelle. Le graphique support, lui, montre les tickets créés pendant la période.
- Le schéma MariaDB ne contient pas les états `in_progress` ni `waiting_user` : ils ne sont pas inventés ni comptés.
- Les propriétaires en attente de vérification, visites contestées et notifications administratives en attente restent indisponibles tant que leurs workflows dédiés n'existent pas.
- Le stock historique des logements disponibles n'est pas calculé sans historique des transitions.
- La date de publication des avis n'est pas stockée séparément ; seule la création des avis est tracée.
