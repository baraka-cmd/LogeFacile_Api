# Activité récente

Les événements sont agrégés depuis les créations de comptes, créations d'annonces, publications datées d'annonces, transitions de visites, signalements d'avis et créations de tickets de support.

Chaque entrée expose uniquement un identifiant d'événement, un type, un libellé générique, une date ISO-8601 et une cible typée. Aucun email, téléphone, contenu de ticket, motif privé, document KYC ou message n'est exposé dans le flux.

La pagination est bornée (20 pages maximum, 25 éléments par page). Les événements sont triés du plus récent au plus ancien, avec un identifiant stable comme second critère afin d'éviter les doublons entre pages lorsque plusieurs événements ont le même horodatage.

Limites assumées :
- l'historique des rôles ne permet pas de qualifier avec certitude chaque création de compte comme « nouveau propriétaire » ;
- aucun mécanisme de contestation des visites ni workflow de vérification des propriétaires n'est disponible ;
- les écrans administratifs de détail des visites, signalements d'avis et tickets ne sont pas présents dans la navigation auditée ; ces cibles ne sont donc pas rendues cliquables dans Flutter ;
- les événements de création et de publication d'une même annonce sont deux événements distincts.
