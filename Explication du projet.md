Voici un document explicatif complet que tu peux présenter à une personne qui va t'accompagner dans la réalisation du projet, notamment un développeur, un encadreur ou un assistant de programmation.

L'idée fondamentale doit être parfaitement comprise : **nous ne voulons pas développer LogeFacile de zéro. Nous voulons partir de SHOPPRO, une plateforme multivendeur déjà développée, puis la transformer et la personnaliser pour répondre aux besoins précis du projet d'examen.** Nous allons donc conserver les fonctionnalités et les mécanismes qui sont déjà pertinents, adapter ceux qui ont un équivalent dans la location immobilière et supprimer ou désactiver les fonctionnalités commerciales qui ne sont pas nécessaires.

# DOCUMENT DE PRÉSENTATION ET D'ORIENTATION DU PROJET D'EXAMEN

## LOGEFACILE – APPLICATION MOBILE DE MISE EN RELATION ENTRE PROPRIÉTAIRES ET LOCATAIRES

### 1. Présentation générale du projet

Le projet **LogeFacile** consiste à concevoir et à personnaliser une application mobile permettant de faciliter la recherche et la location de logements.

L'application aura pour objectif de mettre en relation les personnes qui disposent de logements à louer avec celles qui recherchent un logement. Elle permettra aux propriétaires de publier leurs annonces immobilières et aux locataires de consulter les logements disponibles, d'effectuer des recherches selon leurs critères et de contacter directement les propriétaires.

Dans le contexte de notre projet, nous souhaitons proposer une solution numérique simple, pratique et accessible, qui facilite la découverte des logements disponibles sans obliger les personnes intéressées à se déplacer systématiquement pour obtenir les premières informations.

L'application sera développée avec :

- **Flutter** pour l'application mobile.
- **PHP avec une architecture MVC** pour l'API backend.
- **JSON** pour l'échange des données entre l'application mobile et le serveur.
- **Le package HTTP de Flutter** pour effectuer les requêtes vers l'API.
- **MySQL ou MariaDB** pour la gestion des données.

### 2. Notre approche de développement : personnaliser un projet existant

Un élément essentiel doit être compris avant de commencer le travail : **nous ne partons pas de zéro.**

Nous disposons déjà d'un projet fonctionnel appelé **SHOPPRO**, composé de deux dépôts indépendants :

- Backend/API : [https://github.com/baraka-cmd/shoppro_api](https://github.com/baraka-cmd/shoppro_api)
- Application mobile Flutter : [https://github.com/baraka-cmd/shoppro_mobile](https://github.com/baraka-cmd/shoppro_mobile)

SHOPPRO est une plateforme multivendeur qui possède déjà plusieurs fonctionnalités et mécanismes proches de ceux dont nous avons besoin pour LogeFacile.

Elle comporte notamment trois espaces principaux :

1. L'espace client.
2. L'espace vendeur.
3. L'espace administrateur.

Chaque espace possède ses propres interfaces, ses fonctionnalités, ses actions et ses autorisations.

Notre objectif est donc de **cloner les deux dépôts SHOPPRO dans de nouveaux dossiers indépendants**, puis de travailler sur ces copies pour les transformer progressivement en LogeFacile.

Nous ne devons pas modifier les dépôts originaux SHOPPRO. Ils doivent rester intacts afin de conserver une version de référence fonctionnelle.

Cette approche nous permettra de gagner du temps, de réutiliser des fonctionnalités déjà développées et de consacrer nos efforts à la transformation du fonctionnement commercial en un système de gestion et de location de logements.

### 3. Comprendre la transformation de SHOPPRO en LogeFacile

SHOPPRO et LogeFacile appartiennent à des domaines différents, mais leurs mécanismes fondamentaux sont assez proches.

Dans SHOPPRO, un vendeur publie des produits que les clients peuvent découvrir, consulter et sélectionner.

Dans LogeFacile, un propriétaire publie des logements que les locataires peuvent découvrir, consulter et sélectionner comme favoris avant de contacter le propriétaire.

La différence principale ne concerne donc pas nécessairement toute l'architecture technique. Elle concerne surtout les informations manipulées, les règles métier, les interfaces et les actions proposées aux utilisateurs.

Voici les correspondances principales :

| Dans SHOPPRO            | Dans LogeFacile                       |
| ----------------------- | ------------------------------------- |
| Produit                 | Logement ou annonce immobilière       |
| Vendeur                 | Propriétaire                          |
| Client                  | Locataire                             |
| Prix du produit         | Loyer mensuel                         |
| Description du produit  | Description du logement               |
| Images du produit       | Photos du logement                    |
| Catalogue des produits  | Liste des logements                   |
| Recherche de produits   | Recherche de logements                |
| Catégories et filtres   | Quartier, loyer et nombre de chambres |
| Favoris produits        | Favoris logements                     |
| Boutique du vendeur     | Profil du propriétaire                |
| Gestion des produits    | Gestion des annonces                  |
| Produit publié          | Logement disponible                   |
| Produit indisponible    | Logement loué                         |
| Tableau de bord vendeur | Tableau de bord propriétaire          |

Cette correspondance constitue la base de notre travail de personnalisation.

Il ne s'agit pas de remplacer aveuglément tous les éléments du projet. Il faut examiner chaque fonctionnalité existante et déterminer si elle peut être conservée telle quelle, adaptée ou supprimée.

### 4. Les différents espaces et les actions à conserver ou à adapter

#### 4.1. Espace client : transformation en espace locataire

Dans SHOPPRO, le client dispose d'un espace lui permettant de découvrir les produits, de rechercher des articles, de consulter les détails, de gérer ses favoris et d'accéder à son profil.

Dans LogeFacile, cet espace deviendra celui du locataire.

Les principales actions seront les suivantes :

**A. Création de compte et connexion**

Le locataire pourra :

- Créer un compte.
- Se connecter avec ses identifiants.
- Accéder à son espace personnel.
- Modifier les informations de son profil.
- Se déconnecter.

Les mécanismes d'authentification existants seront étudiés et réutilisés autant que possible.

**B. Recherche de logements**

Le locataire pourra consulter les annonces publiées par les propriétaires.

Il devra pouvoir :

- Voir la liste des logements disponibles.
- Rechercher un logement selon son quartier.
- Définir un loyer mensuel maximum.
- Filtrer les logements selon le nombre de chambres.
- Consulter les résultats correspondant à ses critères.
- Actualiser ou modifier sa recherche.

Les filtres devront fonctionner réellement au niveau du backend et pas uniquement sur les logements déjà chargés dans l'interface mobile.

**C. Consultation des détails d'un logement**

Lorsqu'un locataire sélectionne une annonce, il pourra consulter :

- Le titre du logement.
- Le quartier dans lequel il se trouve.
- Le montant du loyer mensuel.
- Le nombre de chambres.
- La description détaillée.
- La ou les photos du logement.
- Les informations permettant de contacter le propriétaire.

**D. Gestion des favoris**

Le locataire pourra :

- Ajouter un logement à ses favoris.
- Retirer un logement de ses favoris.
- Consulter la liste de ses logements favoris.
- Retrouver facilement les annonces qui l'intéressent.

Les favoris devront être enregistrés dans la base de données et associés au compte du locataire.

**E. Contacter le propriétaire**

Sur la page de détails d'un logement, deux boutons seront disponibles :

- Appeler le propriétaire.
- Contacter le propriétaire sur WhatsApp.

Pour cela, nous utiliserons le package Flutter `url_launcher`.

Le bouton d'appel ouvrira l'application téléphonique avec le numéro du propriétaire. Le bouton WhatsApp ouvrira une conversation avec ce dernier lorsque WhatsApp est disponible.

Il n'est pas nécessaire de créer une messagerie interne pour satisfaire cette fonctionnalité.

#### 4.2. Espace vendeur : transformation en espace propriétaire

Dans SHOPPRO, le vendeur dispose d'un espace de gestion de sa boutique et de ses produits.

Dans LogeFacile, cet espace sera transformé en espace propriétaire.

Le principe reste similaire : un vendeur gère ses produits, tandis qu'un propriétaire gère ses logements.

Les actions attendues seront les suivantes :

**A. Tableau de bord du propriétaire**

Le propriétaire pourra consulter un tableau de bord présentant les informations essentielles de son activité :

- Nombre total de logements publiés.
- Nombre de logements disponibles.
- Nombre de logements déjà loués.
- Éventuellement, les dernières annonces ajoutées.

Les statistiques commerciales de SHOPPRO ne seront pas toutes conservées. Seules les informations pertinentes pour la location seront adaptées.

**B. Gestion des annonces immobilières**

Le propriétaire pourra :

- Consulter ses propres annonces.
- Ajouter un nouveau logement.
- Consulter les détails d'une de ses annonces.
- Modifier une annonce existante.
- Supprimer une annonce.
- Ajouter ou modifier une photo.
- Modifier les informations du logement.

Chaque annonce devra contenir au minimum :

1. Un titre.
2. Un quartier.
3. Un montant de loyer mensuel.
4. Un nombre de chambres.
5. Une description.
6. Une photo.
7. Un statut de disponibilité.

**C. Gestion de la disponibilité**

Cette fonctionnalité est particulièrement importante.

Un propriétaire devra pouvoir indiquer qu'un logement est disponible ou qu'il a déjà été loué.

Lorsqu'il marque un logement comme loué :

- Son statut doit être modifié dans la base de données.
- L'annonce ne doit plus apparaître dans les résultats publics de recherche.
- Le locataire ne doit plus pouvoir le considérer comme un logement disponible.
- Le propriétaire doit toujours pouvoir retrouver cette annonce dans son espace personnel.

Cette règle doit être appliquée par le backend pour éviter qu'un logement déjà loué continue à apparaître simplement parce que l'application mobile n'a pas actualisé ses données.

#### 4.3. Espace administrateur : conservation et adaptation de l'existant

SHOPPRO possède également un espace administrateur permettant de superviser la plateforme.

Même si le sujet de l'examen ne demande pas explicitement de développer un espace administrateur, il est important de ne pas détruire inutilement les fonctionnalités existantes.

Nous allons donc examiner cet espace et conserver les éléments qui peuvent être utiles à LogeFacile.

Les fonctionnalités éventuellement réutilisables comprennent :

- Consultation des utilisateurs.
- Gestion des comptes.
- Consultation des propriétaires.
- Supervision des annonces.
- Activation ou désactivation de certains comptes.
- Consultation des statistiques générales.
- Gestion des signalements, si ce mécanisme existe et peut être adapté.

Les fonctions liées aux commandes, paiements, livraisons, remboursements et transactions commerciales ne sont pas nécessaires dans le périmètre initial de l'examen.

L'espace administrateur restera donc secondaire par rapport aux deux espaces obligatoires : propriétaire et locataire.

### 5. Les fonctionnalités de SHOPPRO à réutiliser techniquement

Notre travail ne consiste pas uniquement à changer les noms des éléments dans les interfaces.

Nous devons également examiner le code existant pour identifier les mécanismes qui peuvent être réutilisés.

#### Dans le backend Laravel/PHP

Nous étudierons notamment :

- Le système d'authentification.
- La gestion des utilisateurs et des rôles.
- Les contrôleurs API.
- Les modèles et relations de base de données.
- Les migrations.
- Les validations des données.
- Les autorisations et contrôles d'accès.
- La gestion des images.
- Les réponses JSON.
- La pagination.
- La recherche et les filtres.
- Les mécanismes de gestion des favoris, à vérifier et à compléter si nécessaire.

Laravel est déjà un framework PHP qui repose sur une architecture MVC. Il peut donc répondre à l'exigence de développement d'une API PHP MVC, sous réserve de rendre cette organisation claire dans le projet final.

#### Dans l'application Flutter

Nous examinerons et réutiliserons, lorsque cela est pertinent :

- Les écrans de connexion et d'inscription.
- La navigation entre les espaces.
- Les composants d'interface.
- Les formulaires.
- Les listes et les cartes.
- Les pages de détails.
- Les modèles de données.
- La gestion des sessions.
- Le stockage sécurisé des informations de connexion.
- Les mécanismes de chargement et de gestion des erreurs.
- La sélection et l'envoi des photos.

Cependant, une exigence de l'examen doit être respectée : l'utilisation du package `http` pour les communications avec l'API.

SHOPPRO utilise actuellement Dio. Nous devrons donc intégrer `http` et faire en sorte que les appels réseau de LogeFacile utilisent effectivement ce package, plutôt que de conserver Dio comme solution principale de communication.

De plus, l'application finale devra présenter une organisation MVC compréhensible :

- **Models** : représentation des données et objets manipulés.
- **Views** : écrans et composants visibles.
- **Controllers** : gestion des actions, des événements et de la logique de présentation.

L'architecture actuelle de SHOPPRO étant plus élaborée et organisée par fonctionnalités, nous devrons l'adapter proprement pour que la structure MVC soit clairement identifiable et conforme aux attentes de l'enseignant.

### 6. Les fonctionnalités commerciales à retirer du périmètre LogeFacile

SHOPPRO est une plateforme de commerce électronique. Il possède donc plusieurs fonctionnalités qui n'ont pas de raison d'être dans notre application de location immobilière.

Nous ne devons pas les conserver simplement parce qu'elles existent.

Les éléments suivants seront étudiés pour être supprimés, désactivés ou rendus inaccessibles dans la version LogeFacile :

- Panier d'achat.
- Commandes.
- Paiements.
- Livraison.
- Gestion des livreurs.
- Gestion des stocks commerciaux.
- Gestion des retours.
- Paiements aux vendeurs.
- Promotions commerciales.
- Gestion des ventes.
- Suivi des expéditions.

L'objectif est de simplifier le projet sans casser les mécanismes techniques qui restent utiles.

### 7. Organisation de la base de données

La base de données devra être adaptée au nouveau domaine.

Nous proposons de commencer avec trois entités métier principales.

**A. Table `users`**

Elle contiendra les informations des utilisateurs :

- Identifiant.
- Nom.
- Adresse e-mail.
- Numéro de téléphone.
- Mot de passe sécurisé.
- Rôle : propriétaire ou locataire.
- Informations de compte nécessaires.

Un administrateur pourra éventuellement être conservé comme rôle supplémentaire si nous maintenons l'espace d'administration.

**B. Table `annonces`**

Elle représentera les logements publiés :

- Identifiant.
- Identifiant du propriétaire.
- Titre.
- Quartier.
- Loyer mensuel.
- Nombre de chambres.
- Description.
- Photo.
- Statut : disponible ou loué.
- Date de création et de modification.

Chaque annonce devra être liée à son propriétaire.

**C. Table `favoris`**

Elle permettra d'enregistrer les logements préférés des locataires :

- Identifiant.
- Identifiant du locataire.
- Identifiant de l'annonce.
- Date d'ajout.

Une contrainte d'unicité devra empêcher un même locataire d'ajouter plusieurs fois la même annonce.

Cette proposition constitue le modèle métier minimal. Les tables techniques déjà présentes dans SHOPPRO, notamment celles nécessaires à l'authentification, pourront être conservées si elles restent utiles.

### 8. Les principales routes API à prévoir

L'application Flutter communiquera avec le backend au moyen d'une API REST renvoyant des données JSON.

Voici une proposition des principales opérations :

| Fonctionnalité                   | Méthode | Route indicative                                           |
| -------------------------------- | ------- | ---------------------------------------------------------- |
| Lister les logements disponibles | GET     | `/api/v1/annonces`                                         |
| Consulter un logement            | GET     | `/api/v1/annonces/{id}`                                    |
| Rechercher et filtrer            | GET     | `/api/v1/annonces?quartier=...&loyer_max=...&chambres=...` |
| Consulter ses annonces           | GET     | `/api/v1/proprietaire/annonces`                            |
| Ajouter une annonce              | POST    | `/api/v1/proprietaire/annonces`                            |
| Modifier une annonce             | PUT     | `/api/v1/proprietaire/annonces/{id}`                       |
| Supprimer une annonce            | DELETE  | `/api/v1/proprietaire/annonces/{id}`                       |
| Modifier la disponibilité        | PATCH   | `/api/v1/proprietaire/annonces/{id}/statut`                |
| Consulter ses favoris            | GET     | `/api/v1/favoris`                                          |
| Ajouter un favori                | POST    | `/api/v1/favoris/{annonceId}`                              |
| Retirer un favori                | DELETE  | `/api/v1/favoris/{annonceId}`                              |

Ces routes sont indicatives. Avant de les créer, nous devons examiner les routes déjà présentes dans SHOPPRO et réutiliser celles dont la structure est adaptée.

### 9. Les règles de sécurité et de fonctionnement

La personnalisation ne doit pas affaiblir la sécurité du projet existant.

Les règles suivantes devront être respectées :

- Un propriétaire ne peut modifier ou supprimer que ses propres annonces.
- Un locataire ne peut pas publier ou modifier les annonces d'un autre utilisateur.
- Les annonces louées ne doivent pas apparaître dans la recherche publique.
- Le montant du loyer doit être strictement positif.
- Le nombre de chambres doit être un entier positif.
- Les champs obligatoires doivent être validés côté serveur.
- Un utilisateur doit être authentifié pour accéder aux opérations privées.
- Les favoris doivent appartenir au locataire connecté.
- Le rôle de l'utilisateur doit être vérifié par le backend et ne jamais être accepté aveuglément depuis l'application mobile.

Les autorisations doivent être appliquées dans l'API, même si l'interface Flutter masque déjà certaines actions.

### 10. Les écrans obligatoires de l'application

Le sujet de l'examen prévoit les écrans suivants :

**Écrans d'authentification**

1. Connexion.
2. Inscription.

**Espace locataire**\
3\. Recherche de logements.\
4\. Résultats de recherche.\
5\. Détails d'un logement.\
6\. Favoris.

**Espace propriétaire**\
7\. Mes annonces.\
8\. Formulaire d'ajout ou de modification d'une annonce.

Nous pouvons ajouter des écrans secondaires comme le profil utilisateur ou le tableau de bord propriétaire en réutilisant les interfaces existantes de SHOPPRO, à condition de ne pas perdre de vue les fonctionnalités obligatoires.

### 11. Méthodologie de travail à suivre

Nous allons travailler progressivement afin de limiter les erreurs et de préserver les fonctionnalités utiles.

**Étape 1 : audit des deux dépôts**

Avant toute modification, examiner les structures du backend et de l'application mobile.

Identifier les modèles, contrôleurs, migrations, routes, écrans, fournisseurs d'état, services, composants et fonctionnalités déjà disponibles.

Produire un inventaire précis de ce qui peut être conservé, adapté ou supprimé.

**Étape 2 : clonage indépendant**

Cloner les deux dépôts SHOPPRO dans de nouveaux dossiers consacrés à LogeFacile.

Ne pas modifier les dépôts originaux.

**Étape 3 : transformation du backend**

Adapter les rôles, les modèles, les migrations, les contrôleurs, les routes et les validations au domaine de la location immobilière.

Mettre en place la gestion des annonces, des propriétaires, des locataires, des favoris et de la disponibilité.

**Étape 4 : transformation de l'application Flutter**

Adapter les écrans et les interfaces existants.

Remplacer progressivement le vocabulaire commercial par celui de la location immobilière.

Mettre en place l'organisation MVC attendue et utiliser `http` pour les communications avec l'API.

**Étape 5 : intégration des fonctionnalités**

Connecter les écrans Flutter aux opérations du backend.

Tester les inscriptions, connexions, recherches, filtres, favoris, ajouts, modifications, suppressions et changements de disponibilité.

Intégrer les appels téléphoniques et WhatsApp avec `url_launcher`.

**Étape 6 : tests et validation**

Vérifier que chaque fonctionnalité obligatoire fonctionne réellement.

Tester les autorisations, les données enregistrées, les réponses JSON et les échanges entre le mobile et le serveur.

Vérifier que les logements loués disparaissent effectivement des résultats publics.

Enfin, vérifier que le projet respecte les technologies et l'architecture demandées par l'enseignant.

### 12. Résultat final attendu

À la fin du travail, nous devons disposer d'une application mobile appelée **LogeFacile**, issue de la personnalisation de SHOPPRO, mais dont les fonctionnalités visibles et le fonctionnement métier correspondent entièrement à la location immobilière.

Un propriétaire pourra créer son compte, publier ses logements, gérer ses annonces, modifier les informations et indiquer lorsqu'un logement est loué.

Un locataire pourra créer son compte, rechercher des logements selon le quartier, le loyer et le nombre de chambres, consulter les détails, enregistrer ses favoris et contacter directement le propriétaire par appel ou WhatsApp.

Le backend assurera la gestion des données, des utilisateurs, des annonces, des favoris, des autorisations et des règles métier.

L'application mobile communiquera avec ce backend à travers une API REST JSON.

**Le principe directeur de ce projet est donc le suivant : réutiliser intelligemment l'existant, transformer les fonctionnalités commerciales en fonctionnalités immobilières et respecter strictement les exigences pédagogiques du projet d'examen.**

Nous ne cherchons ni à reconstruire SHOPPRO intégralement, ni à simplement changer son nom. Nous voulons réaliser une véritable transformation fonctionnelle et technique afin d'obtenir une application immobilière cohérente, opérationnelle, sécurisée et conforme au sujet LogeFacile.

### **Une précision importante pour la personne qui réalisera le travail**

Je recommande d'ajouter cette consigne à la fin du document si tu comptes le transmettre à un développeur ou à une IA de programmation :

**Consigne impérative avant toute modification du code :**

Commencer par effectuer un audit approfondi, en lecture seule, des deux dépôts SHOPPRO_API et SHOPPRO_MOBILE. Ne commencer aucune modification avant d'avoir compris leur architecture, leurs fonctionnalités existantes, leurs relations et leurs dépendances.

Ne pas supposer qu'une fonctionnalité est absente simplement parce qu'elle n'est pas immédiatement visible. Examiner les routes, contrôleurs, modèles, migrations, services, écrans, providers et appels API.

Pour chaque fonctionnalité existante, préciser si elle doit être :

- Conservée sans modification ;
- Adaptée au domaine immobilier ;
- Remplacée par une fonctionnalité plus appropriée ;
- Supprimée ou désactivée parce qu'elle est inutile.

Ne pas reconstruire un système déjà fonctionnel sans justification. Ne pas introduire de doublons de modèles, de contrôleurs, de services ou de mécanismes d'authentification.

Préserver les deux dépôts SHOPPRO originaux. Effectuer le travail sur des clones indépendants.

Ne déclarer aucune fonctionnalité terminée sans avoir examiné son implémentation et effectué les tests nécessaires.

La priorité est de produire une transformation propre, cohérente, sécurisée et conforme au sujet d'examen, en maximisant la réutilisation de l'existant.

**Mon conseil :** transmets les deux parties ensemble. Le document explique ce qu'est LogeFacile et ce qu'il faut construire ; la consigne complémentaire empêche le développeur de partir directement dans une reconstruction inutile de SHOPPRO.