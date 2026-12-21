# Phase 12 — Gestion des contenus LogeFacile

## Audit et décisions

| Composant | État constaté | Décision |
| --- | --- | --- |
| FAQ et catégories | Contrôleurs admin/public, catégories ordonnées, publication, audience et résolution serveur du rôle déjà présents. | Conserver. L’écran Flutter admin filtre maintenant côté API et charge les pages successives. |
| Documents légaux | Document logique et versions séparées, révision, approbation, publication, planification, historique et acceptation explicite présents. | Compléter les types immobiliers et verrouiller la publication transactionnelle. |
| Bannières | Le contrôleur existant gère audience, position, dates, ordre, image, liens contrôlés et filtrage public. | Conserver ; aucune seconde implémentation introduite. |
| Flutter | Écrans admin et parcours publics consomment les endpoints de contenu existants. | Compléter le filtre FAQ et le choix des types légaux immobiliers. |

## Changements

- Les FAQ admin transmettent la recherche, la catégorie, l’audience, le statut et la page au backend. Le serveur reste l’autorité pour les résultats et les contenus publics.
- La migration FAQ convertit seulement les audiences historiques `client` → `tenant` et `seller` → `owner`, selon la correspondance déjà utilisée par l’API. Toute autre valeur reste inchangée et n’est pas exposée par le résolveur public.
- Les documents légaux acceptent `listing_publication_rules`, `visit_rules`, `review_rules`, `moderation_policy` et `owner_verification_policy`, en conservant les types historiques.
- La colonne de type des documents devient extensible. Une migration convertit également la colonne existante et celle des versions lorsqu’elle existe.
- Publication immédiate et planification relisent et verrouillent le document et la version approuvée dans une transaction ; l’ancienne version reste historisée.
- Les intitulés Flutter et les libellés API reflètent ces catégories. Le contenu juridique doit être rédigé et validé par les responsables compétents avant publication.

## Vérifications

`php vendor/bin/phpunit tests/Feature/AdminGovernanceWorkflowTest.php tests/Feature/LogeFacilePreferencesAndFaqTest.php tests/Feature/LogeFacileBannerTest.php --no-coverage`

Résultat : 23 tests réussis, 193 assertions. La première exécution a révélé une contrainte SQL enum incompatible avec les nouveaux types ; le schéma et la migration ont été corrigés avant la seconde exécution.

Le formatage Dart a été tenté mais la commande `dart format` n’a produit aucune sortie et a dû être interrompue. Les tests Flutter n’ont pas été exécutés dans cette vérification.
