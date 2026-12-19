# Dictionnaire des métriques du dashboard

| Identifiant | Source | Règle |
|---|---|---|
| total_utilisateurs | users | Nombre de comptes non supprimés logiquement |
| total_proprietaires | users + roles | Comptes avec rôle owner ou seller, compatibilité historique |
| total_locataires | users + roles | Comptes avec rôle tenant ou client, compatibilité historique |
| total_annonces | annonces | Nombre d'annonces non supprimées logiquement |
| annonces_publiees | annonces | status=published et moderation_status=normal |
| logements_disponibles | annonces | Annonces publiées normales avec availability_status=available |
| logements_loues | annonces | availability_status=rented |
| annonces_retirees | annonces | moderation_status=removed |
| annonces_brouillons | annonces | status=draft |
| annonces_signalees | annonces | moderation_status=flagged |
| inscriptions.total | users | created_at dans la période demandée |
| inscriptions.proprietaires | users + roles | Rôle owner ou seller et created_at dans la période |
| inscriptions.locataires | users + roles | Rôle tenant ou client et created_at dans la période |
| annonces.creees | annonces | created_at dans la période |
| annonces.publiees | annonces | published_at non nul dans la période |
| visites.created | visits | created_at dans la période |
| visites.by_status | visits | Répartition des neuf statuts canoniques, selon le statut courant |
| avis.publies | listing_reviews | status=published et created_at dans la période |
| avis.signalements_ouverts | listing_review_reports | status=open et created_at dans la période |
| support.ouverts | support_tickets | status parmi open, pending, reopened et création dans la période |
| support.urgents | support_tickets | Ticket actif avec priority=urgent et création dans la période |

## Règles d'interprétation

- Les huit indicateurs historiques restent globaux et conservent leur définition antérieure.
- Les agrégats d'activité et les courbes sont filtrés par la période demandée.
- « Brouillon » n'est pas présenté comme « en attente de validation ».
- « Signalé » est distinct de « retiré ».
- Les annonces publiées ne sont pas assimilées aux seules annonces disponibles.
- Les propriétaires en attente de vérification, visites contestées et notifications administratives en attente sont indisponibles tant que leurs workflows n'existent pas.
