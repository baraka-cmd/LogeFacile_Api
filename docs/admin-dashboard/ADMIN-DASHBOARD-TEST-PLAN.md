# Plan de tests — dashboard général

## Tests backend ajoutés

- conservation des huit indicateurs et vérification des nouveaux compteurs d'annonces ;
- agrégats visites, avis signalés et tickets urgents ;
- présence des séries et distributions immobilières ;
- validation du fuseau et de la période personnalisée ;
- filtrage des groupes de données selon les permissions du personnel.

## Validations encore nécessaires

- exécution réelle de la suite PHPUnit sur la branche de livraison ;
- exécution des migrations sur une base isolée MariaDB/MySQL supportée ;
- vérification des plans d'exécution et temps SQL sur volume représentatif ;
- tests BOLA/IDOR des futures destinations administratives de visites et support ;
- tests Flutter de désérialisation, périodes, états, graphiques, pagination et responsive.
