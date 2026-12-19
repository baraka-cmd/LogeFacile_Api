# Contrat API — dashboard général

Endpoint : `GET /api/v1/admin/dashboard`

## Paramètres

- `period`: `7d`, `30d`, `90d`, `12m` ou `custom` (défaut : `30d`).
- `timezone`: identifiant IANA reconnu par PHP (défaut : timezone de l'application).
- `from` et `to`: dates `Y-m-d`, obligatoires pour `custom`; durée maximale de 366 jours, date de fin non future.
- `activity_page`: entier de 1 à 20.
- `activity_per_page`: entier de 1 à 25.

## Réponse

- `period`: clé, timezone, bornes ISO-8601 et granularité.
- `permissions`: groupes de données effectivement autorisés.
- `statistics`: compteurs historiques et compteurs immobiliers additionnels.
- `period_statistics`: créations d'utilisateurs, annonces, visites, avis, signalements et tickets.
- `visits`, `reviews`, `support`: agrégats par domaine.
- `charts`: inscriptions, publications d'annonces, visites créées, avis créés, signalements d'avis et tickets créés.
- `distributions`: quartiers, types de logements et visites par statut.
- `recent_activity`: événements paginés, dates et cibles typées.
- `unavailable_metrics`: raisons explicites des workflows ou historiques absents.

Les groupes non autorisés sont omis ou vides ; ils ne sont pas remplacés par des données accessibles uniquement à un autre rôle. Les champs non disponibles ne doivent jamais être interprétés comme une valeur réelle égale à zéro.
