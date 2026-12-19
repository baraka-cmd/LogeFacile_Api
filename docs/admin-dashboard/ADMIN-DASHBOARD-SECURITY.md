# Sécurité du dashboard

- L'endpoint reste derrière `auth:sanctum`, `user.active` et `admin.panel`.
- Un administrateur principal contourne les affectations individuelles, mais pas le registre des routes : une route administrative non répertoriée reste interdite.
- Les routes de gestion des rôles et permissions sont explicitement réservées à l'administrateur principal.
- Une permission de domaine telle que visites/support, ou une permission de rapports financiers, ne donne pas accès au dashboard général ; seul `admin.dashboard.view` ou le fallback historique `admin.reports.view` l'autorise.
- Les groupes utilisateurs, annonces, visites, avis et support sont calculés uniquement si l'acteur possède la permission correspondante.
- Les métadonnées des indicateurs indisponibles sont elles aussi limitées aux domaines autorisés ; elles ne révèlent pas les modules non accessibles à l'acteur.
- Les permissions `admin.visits.view` et `admin.support.view` sont ajoutées au catalogue et créées par migration idempotente.
- Les paramètres de période, fuseau, durée personnalisée, dates futures et pagination sont validés côté serveur.
- Les activités ne contiennent pas de données personnelles ou de contenu privé.
- Les indicateurs dépendant d'un workflow absent sont explicitement signalés comme indisponibles et non comme des zéros.
- Les liens vers les ressources restent soumis aux autorisations de leurs endpoints et Policies ; la visibilité d'un événement n'accorde pas l'accès à sa cible.
