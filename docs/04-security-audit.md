# Audit securite - Phase 0

## Protections existentes

- Sanctum pour l'authentification.
- Refresh tokens avec consommation et rotation.
- Middleware `user.active`.
- Middleware de role.
- Policies et middleware d'ownership pour certaines resources.
- Form Requests et API Resources.

## Risques a traiter

1. Un utilisateur peut modifier une ressource d'un autre utilisateur via son identifiant si l'ownership n'est pas enforce cote serveur.
2. Le role mobile ne doit jamais etre considere comme source d'autorisation.
3. Les routes publiques doivent filtrer les logements loues.
4. Les prix, chambres et champs obligatoires doivent etre valides cote serveur.
5. Les fichiers envoyes doivent avoir des types, tailles et noms controles.
6. Les favoris doivent etre associes a l'utilisateur authentifie.
7. Les refresh tokens doivent etre revoques en cas de risque.

## Regles cibles

- L'identite de l'auteur vient toujours de l'utilisateur authentifie.
- Les proprietaires peuvent gerer uniquement leurs annonces.
- Les locataires ne peuvent pas appeler les operations proprietaire.
- Les statuts loues sont filtrees dans toutes les recherches publiques.
- Les erreurs API sont normalisees en JSON.
