# Contrat API — dashboard général

Endpoint : `GET /api/v1/admin/dashboard`

## Paramètres

- `period`: `7d`, `30d`, `90d`, `12m` ou `custom` (défaut : `30d`).
- `timezone`: identifiant IANA reconnu par PHP (défaut : timezone de l'application).
- `from` et `to`: dates `Y-m-d`, obligatoires pour `custom`; intervalle maximal : 366 jours.
- `activity_page`: entier de 1 à 20.
- `activity_per_page`: entier de 1 à 25.

## Réponse

- `period`: clé, timezone, bornes ISO-8601 et granularité.
- `permissions`: groupes de données effectivement autorisés.
- `statistics`: compteurs historiques globaux.
- `period_statistics`: agrégats de la période.
- `visits`, `reviews`, `support`: agrégats par domaine.
- `charts`: inscriptions, publications d'annonces, visites créées.
- `distributions`: quartiers et types de logements.
- `recent_activity`: événements paginés et cibles typées.
- `unavailable_metrics`: raisons explicites des workflows non disponibles.

Les groupes non autorisés sont omis ou vides ; ils ne sont pas remplacés par des données accessibles uniquement à un autre rôle.
