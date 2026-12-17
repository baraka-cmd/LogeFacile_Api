# Audit mobile - Phase 0

## Etat de reference

- Flutter 3.44.9.
- Dart 3.12.2.
- Provider pour la gestion d'etat.
- Architecture feature-based avec couches Data, Domain et Presentation.
- Navigation basee sur les routes.
- Stockage local, secure storage, cache et connectivite deja presents.
- Dio est le client API actuel.

## Correspondance MVC

| Responsabilite cible | Implementation SHOPPRO |
|---|---|
| Model | Domain Entities et Data Models |
| View | Pages et widgets Presentation |
| Controller | Providers Presentation |
| Data source | Repositories et API/Local sources |

Le fournisseur `Provider` peut servir de controller de presentation si il ne concentre pas les regles metier persistantes.

## Risques constates

- Le package `dio` est utilise comme solution principale.
- `package:http` doit etre ajoute et devient la solution obligatoire pour les nouvelles sources API.
- Les imports/tests utilisent le package `shoppro`.
- Les identites Android, iOS et Web utilisent ShopPro.
- Les favoris mobiles sont structures mais leur serveur n'est pas active dans les routes API.
- Les nombreux providers commerciaux ne doivent pas etre supprimes avant verification des dependances.

## Tests

Le dossier `test/` contient 42 fichiers. L'execution standard est bloquee localement par le Developer Mode Windows necessaire aux symlinks des plugins. Ce probleme doit etre corrige avant la validation finale.
