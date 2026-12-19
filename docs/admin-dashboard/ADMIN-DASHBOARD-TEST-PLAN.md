# Plan de tests — dashboard général

## Tests backend ajoutés

- conservation des huit indicateurs et vérification des compteurs d'annonces, y compris l'attente de modération ;
- distinction entre annonces disponibles, louées, signalées et retirées ;
- agrégats des neuf statuts de visites ;
- avis créés et signalements d'avis ;
- tickets créés et file active selon les états réellement migrés (open, pending, reopened) ;
- séries temporelles et distributions ;
- validation du fuseau, de la durée personnalisée et du rejet des dates futures ;
- filtrage des groupes de données selon les permissions du personnel ;
- protection des routes administratives non répertoriées et compatibilité des versions optimistes de rôles.

## Validations encore nécessaires

- exécution réelle de la suite PHPUnit complète sur le commit final ;
- exécution des migrations sur une base isolée MariaDB/MySQL supportée ;
- vérification des plans d'exécution, nombre de requêtes et temps SQL sur volume représentatif ;
- tests BOLA/IDOR des futures destinations administratives de visites, signalements d'avis et support ;
- tests Flutter de désérialisation, périodes, états, graphiques, pagination et responsive ;
- tests de non-régression des parcours propriétaire et locataire.
