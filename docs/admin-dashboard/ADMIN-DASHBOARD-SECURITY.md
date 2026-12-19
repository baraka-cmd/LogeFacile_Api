# Sécurité du dashboard

- L'endpoint reste derrière `auth:sanctum`, `user.active` et `admin.panel`.
- Les administrateurs principaux conservent l'accès complet.
- Les groupes utilisateurs, annonces, visites, avis et support sont calculés uniquement si l'acteur possède la permission correspondante.
- Les permissions `admin.visits.view` et `admin.support.view` sont ajoutées au catalogue et créées par migration idempotente.
- Les paramètres de période, fuseau et pagination sont validés côté serveur.
- Les activités ne contiennent pas de données personnelles ou de contenu privé.
- Les indicateurs dépendant d'un workflow absent sont explicitement signalés comme indisponibles.
