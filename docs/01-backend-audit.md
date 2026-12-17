# Audit backend - Phase 0

## Etat de reference

- Laravel 13.46 installe depuis les contraintes du lock file.
- PHP minimum declare: ^8.3.
- PHP local verifie: 8.6.0.
- Authentification: Laravel Sanctum avec access tokens et refresh tokens.
- Framework: API Laravel/MVC avec Form Requests, Resources, Policies, middlewares et services.

## Elements a conserver

- `User`, `UserProfile`, `Role`, `Permission`.
- Sanctum, refresh tokens, middleware `user.active`.
- Form Requests, API Resources, Policies et contraintes d'autorisation.
- Gestion des fichiers/images existante.
- Notifications, support, legal et contenu dynamique lorsque les dependances sont compatibles.

## Transformations prioritaires

| SHOPPRO | LogeFacile |
|---|---|
| `client` | `tenant` |
| `seller` | `owner` |
| Produit | Annonce immobiliere |
| Vendeur | Proprietaire |
| Favori de produit | Favori d'annonce |
| Boutiques | Profils de proprietaires |
| Stock commercial | Disponibilite du logement |

## Favoris

Le modele `App\Models\Review\Favorite` est lie a `product_id`. Les routes API favorites sont commentees dans `routes/api.php`. Aucune reponse ne doit afficher les favoris comme operationnel avant la Phase 9.

## Proprietes et autorisations

Les proprietes sont deja gerees par seller scopes et middlewares. Pendant la personnalisation:

- l'identite du proprietaire vient exclusivement de `auth()->user()`;
- aucune operation ne fait confiance a un `owner_id` provenant du mobile;
- les operations de modification/suppression sont protegees par ownership;
- les annonces louees sont exclues des routes publiques par un scope explicite.

## Modules hors examen initial

Commandes, paiements, livraison, livreurs, stocks, retours, remboursements, promotions, ventes, facturation commerciale et paiements aux vendeurs ne doivent pas etre melanges aux nouvelles operations immobilieres.
