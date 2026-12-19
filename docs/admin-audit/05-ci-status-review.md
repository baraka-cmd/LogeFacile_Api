# Revue des exécutions GitHub Actions — API

## 1. Exécutions antérieures

- SHA `d6208a4280de92b7bf90c37e5a521833e195f344` sur `logefacile-phase-1` : workflows de régression profil et recherche réussis.
- SHA `0049ef01467973381a0f72d544770aba3a20da3a` sur `main` : workflows qualité Laravel et intégration API réussis.
- SHA de référence `93b0620c7be8f155ef4ddc69a9df0abeadf89f45` : aucune exécution correspondante retrouvée dans les dix runs initialement consultés.

## 2. Exécutions de la PR d'audit

Sur le SHA `276e0c0147b31e3a3eecb794d27ed4b536da86e3` de `audit/admin-phase-0` :
- Laravel quality checks — run 50478269992 : tests PHPUnit réussis et migrations + seeders MariaDB 10.4 réussis.
- LogeFacile owner listings API quality — run 50478269942 : tests de régression annonces propriétaire réussis.

Les runs sont associés à la PR #26 vers main. Ils valident le code de la référence main utilisé par la branche d'audit, qui n'ajoute que de la documentation.

## 3. Limites

- Les workflows verts ne valident pas les branches `feat/admin-navigation-phase-2` ou `feature/admin-access-phase-3`, qui n'ont pas de run retrouvé.
- Les tests généraux ne remplacent pas les tests ciblés d'autorisation/BOLA/IDOR.
- La base CI MariaDB 10.4 est isolée et ne prouve pas l'état de la base locale ou de production.
- Les runs de la PR d'audit doivent être vérifiés à nouveau sur le dernier SHA documentaire après les mises à jour de ce rapport.
