# **PLAN GÉNÉRAL DE DÉVELOPPEMENT – LOGEFACILE**

**Projet :** Personnalisation de SHOPPRO pour obtenir une application mobile de gestion et de recherche de logements à louer.

**Objectif :** Transformer progressivement les projets `LogeFacile_API` et `LogeFacile_Mobile` en une application immobilière fonctionnelle, sans reconstruire inutilement les fonctionnalités déjà présentes dans SHOPPRO.

Le développement sera organisé en phases fonctionnelles. Chaque phase représentera un travail précis que nous pourrons développer, tester et valider individuellement avant de passer à la suivante.

L'ordre est volontaire : nous allons d'abord comprendre et sécuriser l'existant, ensuite transformer le backend, puis adapter les fonctionnalités mobiles et enfin réaliser les tests d'intégration.

## **Vue d'ensemble des phases**

1. **Phase 0 – Audit et compréhension de SHOPPRO**

   Comprendre les fonctionnalités réutilisables dans les deux projets.
2. **Phase 1 – Préparation et identité de LogeFacile**

   Préparer les clones, les configurations et l'identité de l'application.
3. **Phase 2 – Authentification et gestion des rôles**

   Adapter les comptes propriétaires et locataires.
4. **Phase 3 – Profils utilisateurs**

   Adapter les profils vendeur et client en profils propriétaire et locataire.
5. **Phase 4 – Gestion des annonces immobilières**

   Permettre aux propriétaires de gérer leurs logements.
6. **Phase 5 – Photos des logements**

   Gérer l'ajout, l'affichage et la modification des photos.
7. **Phase 6 – Catalogue et recherche de logements**

   Afficher les annonces disponibles aux locataires.
8. **Phase 7 – Filtres et recherche avancée**

   Filtrer par quartier, loyer maximum et nombre de chambres.
9. **Phase 8 – Détails d'une annonce**

   Présenter toutes les informations d'un logement.
10. **Phase 9 – Gestion des favoris**

    Permettre aux locataires d'enregistrer leurs logements préférés.
11. **Phase 10 – Contact propriétaire**

    Intégrer les appels téléphoniques et WhatsApp.
12. **Phase 11 – Disponibilité et gestion des logements loués**

    Gérer le passage de disponible à loué.
13. **Phase 12 – Espace propriétaire et tableau de bord**

    Centraliser les actions et les statistiques du propriétaire.
14. **Phase 13 – Espace administrateur (complémentaire)**

    Adapter les fonctions d'administration utiles.
15. **Phase 14 – Finalisation de l'interface mobile**

    Harmoniser les écrans et l'expérience utilisateur.
16. **Phase 15 – Sécurité et validation fonctionnelle**

    Tester les règles métier, les permissions et les échanges API.
17. **Phase 16 – Préparation de la présentation et de la défense**

    Préparer la démonstration et les explications techniques.

# **Détail des phases de développement**

## **PHASE 0 – Audit et compréhension de SHOPPRO**

Préalable obligatoire

Avant de modifier le code, nous devons connaître exactement ce que nous possédons déjà.

**Backend –&#x20;**`LogeFacile_API`

- Examiner les modèles et les relations.
- Examiner les migrations et les tables existantes.
- Examiner les contrôleurs et les services.
- Examiner toutes les routes API.
- Examiner l'authentification et les rôles.
- Examiner les permissions et les politiques.
- Identifier les mécanismes de gestion des images.
- Examiner les favoris et leur implémentation réelle.
- Identifier les fonctionnalités commerciales à retirer.

**Mobile –&#x20;**`LogeFacile_Mobile`

- Examiner les écrans client, vendeur et administrateur.
- Identifier les routes et la navigation.
- Examiner les modèles, repositories et providers.
- Identifier les formulaires existants.
- Examiner les appels réseau et la gestion des tokens.
- Identifier les composants réutilisables.
- Vérifier les packages présents dans `pubspec.yaml`.

**Livrable :** un inventaire précis des fonctionnalités à conserver, adapter, remplacer ou supprimer. Aucun développement métier ne commence avant cette validation.

## **PHASE 1 – Préparation et identité de LogeFacile**

Objectif : transformer progressivement l'identité de SHOPPRO en celle de LogeFacile.

### **Backend**

- Vérifier la configuration Laravel.
- Configurer la base de données LogeFacile.
- Vérifier les variables d'environnement.
- Préparer les migrations adaptées.
- Vérifier le fonctionnement de l'API.

### **Mobile**

- Renommer l'application.
- Adapter le nom affiché et l'identité visuelle.
- Préparer les couleurs, le logo et les éléments graphiques.
- Installer et configurer `http`.
- Vérifier le lancement de l'application.

**Résultat attendu :** deux projets indépendants, correctement configurés et prêts à être personnalisés.

## **PHASE 2 – Authentification et gestion des rôles**

Objectif : permettre aux propriétaires et aux locataires d'utiliser la même application avec des espaces adaptés à leurs rôles.

### **Fonctionnalités**

**Inscription**

- Créer un compte.
- Saisir le nom complet.
- Saisir l'adresse e-mail.
- Saisir le numéro de téléphone.
- Définir un mot de passe.
- Choisir son type de compte : propriétaire ou locataire.

**Connexion**

- Se connecter.
- Vérifier les identifiants.
- Générer et gérer le token d'authentification.
- Maintenir la session.
- Se déconnecter.

**Gestion des rôles**

- Rediriger un propriétaire vers son espace.
- Rediriger un locataire vers son espace.
- Interdire les opérations non autorisées.

**Résultat attendu :** chaque utilisateur accède aux fonctionnalités correspondant à son rôle.

## **PHASE 3 – Profils utilisateurs**

Objectif : adapter les profils client et vendeur de SHOPPRO.

### **Profil propriétaire**

- Consulter son profil.
- Modifier son nom.
- Modifier son numéro de téléphone.
- Modifier son adresse e-mail si le système le permet.
- Modifier sa photo de profil si cette fonctionnalité est conservée.

### **Profil locataire**

- Consulter son profil.
- Modifier ses informations personnelles.
- Consulter ses informations de compte.

**Résultat attendu :** les deux types d'utilisateurs disposent de profils personnels correctement associés à leur compte.

## **PHASE 4 – Gestion des annonces immobilières**

Fonctionnalité centrale

Objectif : transformer complètement la gestion des produits de SHOPPRO en gestion des annonces immobilières.

### **Ajouter un logement**

Le propriétaire pourra renseigner :

- Titre du logement.
- Quartier.
- Loyer mensuel.
- Nombre de chambres.
- Description.
- Photo du logement.

### **Consulter ses logements**

- Afficher toutes ses annonces.
- Consulter les détails d'une annonce.
- Voir le statut de chaque logement.

### **Modifier une annonce**

- Modifier le titre.
- Modifier le quartier.
- Modifier le loyer.
- Modifier le nombre de chambres.
- Modifier la description.
- Modifier les photos.

### **Supprimer une annonce**

- Demander confirmation.
- Supprimer uniquement une annonce appartenant au propriétaire connecté.

**Résultat attendu :** le propriétaire peut gérer entièrement ses propres annonces.

## **PHASE 5 – Gestion des photos des logements**

Objectif : réutiliser le mécanisme de gestion des images des produits de SHOPPRO.

### **Fonctionnalités**

- Sélectionner une photo depuis la galerie.
- Envoyer la photo au backend.
- Enregistrer son chemin ou son URL.
- Afficher la photo dans les annonces.
- Modifier une photo.
- Supprimer une ancienne photo si nécessaire.

Nous commencerons avec une photo par annonce, conformément au besoin minimal de l'examen. Une galerie de plusieurs photos pourra être ajoutée si le temps le permet.

**Résultat attendu :** chaque annonce dispose d'une photo correctement enregistrée et affichée.

## **PHASE 6 – Catalogue et recherche des logements**

Objectif : transformer le catalogue des produits de SHOPPRO en catalogue immobilier.

### **Fonctionnalités**

- Afficher les logements disponibles.
- Présenter chaque logement sous forme de carte.
- Afficher sa photo.
- Afficher son titre.
- Afficher son quartier.
- Afficher son loyer mensuel.
- Afficher son nombre de chambres.
- Ouvrir les détails d'une annonce.

Le catalogue public ne devra présenter que les logements disponibles.

**Résultat attendu :** le locataire peut découvrir les annonces publiées par les propriétaires.

## **PHASE 7 – Filtres et recherche avancée**

Obligatoire pour l'examen

Objectif : faciliter la recherche de logements selon les critères du locataire.

### **Filtres disponibles**

**1. Quartier**

Le locataire peut rechercher un logement dans un quartier précis.

**2. Loyer maximum**

Le locataire peut indiquer le montant maximal qu'il est prêt à payer chaque mois.

Exemple : afficher uniquement les logements dont le loyer ne dépasse pas 100 dollars.

**3. Nombre de chambres**

Le locataire peut rechercher les logements selon le nombre de chambres souhaité.

### **Fonctionnement**

- Combiner plusieurs filtres.
- Afficher uniquement les annonces correspondantes.
- Permettre de réinitialiser les filtres.
- Afficher un message lorsqu'aucun logement ne correspond.

Les filtres doivent être appliqués par l'API pour garantir des résultats cohérents.

**Résultat attendu :** le locataire trouve rapidement les logements qui correspondent à ses critères.

## **PHASE 8 – Détails d'une annonce immobilière**

Objectif : adapter la page de détails des produits de SHOPPRO.

Lorsqu'un locataire sélectionne un logement, il pourra consulter :

- Les photos.
- Le titre.
- Le quartier.
- Le loyer mensuel.
- Le nombre de chambres.
- La description.
- Le nom du propriétaire.
- Son numéro de téléphone.
- Le statut de disponibilité.

La page comportera également les actions permettant d'ajouter le logement aux favoris et de contacter le propriétaire.

**Résultat attendu :** une page détaillée qui fournit au locataire toutes les informations nécessaires pour prendre contact avec le propriétaire.

## **PHASE 9 – Gestion des favoris**

Objectif : réutiliser et compléter le système de favoris de SHOPPRO.

### **Fonctionnalités**

- Ajouter un logement aux favoris.
- Retirer un logement des favoris.
- Consulter tous ses favoris.
- Identifier visuellement les annonces déjà enregistrées.
- Conserver les favoris après déconnexion et reconnexion.

### **Règles**

- Un locataire ne peut pas ajouter plusieurs fois la même annonce.
- Chaque favori appartient à un locataire.
- Un utilisateur ne peut consulter que ses propres favoris.

**Résultat attendu :** un système de favoris fonctionnel, persistant et sécurisé.

## **PHASE 10 – Contact du propriétaire**

Obligatoire pour l'examen

Objectif : permettre au locataire de contacter directement le propriétaire.

Nous utiliserons `url_launcher` dans Flutter.

### **Appel téléphonique**

- Afficher le numéro du propriétaire.
- Ajouter un bouton « Appeler ».
- Ouvrir l'application téléphonique avec le numéro correspondant.

### **WhatsApp**

- Ajouter un bouton « WhatsApp ».
- Ouvrir une conversation avec le propriétaire.
- Préparer éventuellement un message initial contenant une référence au logement.

Exemple de message :

« Bonjour, je suis intéressé par votre logement publié sur LogeFacile. Est-il toujours disponible ? »

**Résultat attendu :** le locataire peut contacter le propriétaire sans messagerie interne complexe.

## **PHASE 11 – Disponibilité et gestion des logements loués**

Règle métier obligatoire

Objectif : adapter la publication et la disponibilité des produits de SHOPPRO.

### **Fonctionnalités**

- Afficher les logements disponibles.
- Permettre au propriétaire de marquer un logement comme loué.
- Permettre éventuellement de remettre un logement en disponibilité.
- Afficher le statut dans l'espace propriétaire.

### **Règle essentielle**

Lorsqu'un logement passe au statut « Loué » :

1. Le backend enregistre le nouveau statut.
2. Le logement disparaît de la recherche publique.
3. Il disparaît également des résultats filtrés.
4. Le propriétaire conserve l'accès à son annonce.
5. Les favoris ne doivent pas faire réapparaître le logement comme disponible.

**Résultat attendu :** aucun logement déjà loué ne doit être proposé comme logement disponible.

## **PHASE 12 – Espace propriétaire et tableau de bord**

Objectif : adapter le tableau de bord vendeur de SHOPPRO.

### **Informations affichées**

- Nombre total d'annonces.
- Nombre de logements disponibles.
- Nombre de logements loués.
- Dernières annonces publiées.

### **Actions rapides**

- Ajouter un logement.
- Consulter mes annonces.
- Modifier une annonce.
- Consulter les logements disponibles.
- Consulter les logements loués.

**Résultat attendu :** un espace centralisé permettant au propriétaire de suivre et de gérer facilement ses logements.

## **PHASE 13 – Espace administrateur (complémentaire)**

Cette phase n'est pas une priorité du sujet d'examen. Elle sera réalisée uniquement après les fonctionnalités obligatoires.

### **Fonctionnalités envisageables**

- Consulter les utilisateurs.
- Consulter les propriétaires.
- Consulter les locataires.
- Désactiver un compte si nécessaire.
- Consulter les annonces.
- Supprimer une annonce non conforme.
- Consulter les statistiques globales.

Nous conserverons les fonctionnalités utiles de SHOPPRO, mais nous ne développerons pas les modules commerciaux de gestion des commandes et des paiements.

**Résultat attendu :** un espace de supervision simplifié, si le temps et le périmètre de l'examen le permettent.

## **PHASE 14 – Finalisation de l'interface mobile**

Objectif : harmoniser l'ensemble de l'application après l'intégration des fonctionnalités.

### **Travail à réaliser**

- Uniformiser les couleurs et les composants.
- Harmoniser les formulaires.
- Améliorer les cartes des logements.
- Organiser la navigation selon les rôles.
- Ajouter les états de chargement.
- Ajouter les messages de succès et d'erreur.
- Gérer les listes vides.
- Gérer les erreurs de connexion.
- Vérifier l'affichage sur différentes tailles d'écran.

### **Écrans finaux obligatoires**

| N° | Écran                | Utilisateur  |
| -- | -------------------- | ------------ |
| 1  | Connexion            | Tous         |
| 2  | Inscription          | Tous         |
| 3  | Recherche            | Locataire    |
| 4  | Résultats            | Locataire    |
| 5  | Détails du logement  | Locataire    |
| 6  | Favoris              | Locataire    |
| 7  | Mes annonces         | Propriétaire |
| 8  | Formulaire d'annonce | Propriétaire |

**Résultat attendu :** une application cohérente et facile à utiliser.

## **PHASE 15 – Sécurité et validation fonctionnelle**

Objectif : vérifier que toutes les fonctionnalités sont réellement opérationnelles.

### **Tests du compte**

- Inscription propriétaire.
- Inscription locataire.
- Connexion.
- Déconnexion.
- Gestion des sessions.

### **Tests des annonces**

- Ajouter une annonce.
- Modifier une annonce.
- Supprimer une annonce.
- Vérifier les champs obligatoires.
- Vérifier la propriété des annonces.

### **Tests de recherche**

- Recherche par quartier.
- Recherche par loyer maximum.
- Recherche par nombre de chambres.
- Combinaison des filtres.
- Exclusion des logements loués.

### **Tests des favoris**

- Ajouter.
- Retirer.
- Consulter.
- Vérifier l'isolation entre les comptes.

### **Tests de contact**

- Appel téléphonique.
- Ouverture de WhatsApp.

### **Tests de sécurité**

- Empêcher un propriétaire de modifier les annonces d'un autre.
- Empêcher un locataire d'accéder aux fonctions de propriétaire.
- Vérifier les autorisations côté backend.
- Vérifier les validations serveur.
- Vérifier les erreurs API et les réponses JSON.

**Résultat attendu :** une application testée, stable et conforme aux exigences.

## **PHASE 16 – Préparation de la présentation et de la défense**

Objectif : être capable d'expliquer le projet et de démontrer son fonctionnement devant l'enseignant.

### **Préparation technique**

- Présenter l'architecture Flutter MVC.
- Présenter l'architecture MVC de l'API PHP/Laravel.
- Expliquer les échanges JSON.
- Présenter la base de données.
- Expliquer les relations entre les utilisateurs, les annonces et les favoris.
- Expliquer la sécurité et les autorisations.

### **Démonstration pratique**

1. Créer un compte propriétaire.
2. Se connecter en tant que propriétaire.
3. Ajouter un logement.
4. Modifier une annonce.
5. Se déconnecter.
6. Créer un compte locataire.
7. Rechercher le logement.
8. Appliquer les filtres.
9. Consulter les détails.
10. Ajouter le logement aux favoris.
11. Contacter le propriétaire.
12. Revenir au compte propriétaire et marquer le logement comme loué.
13. Vérifier que le logement n'apparaît plus dans la recherche publique.

**Résultat attendu :** une démonstration complète du cycle de fonctionnement de LogeFacile.

# **Organisation de notre travail phase par phase**

Voici la méthode que nous allons respecter pendant toute la réalisation.

**Méthode de progression**

1. **Comprendre**

   Examiner le fonctionnement actuel de SHOPPRO et le besoin de la nouvelle fonctionnalité.
2. **Planifier**

   Définir les fichiers à adapter, les nouvelles fonctionnalités et les règles métier.
3. **Développer**

   Réaliser la partie backend et la partie Flutter nécessaires.
4. **Tester**

   Vérifier le fonctionnement réel et les échanges entre les deux projets.
5. **Valider**

   Vérifier que la phase est terminée avant de commencer la suivante.

## **Tableau de suivi des phases**

Tu peux utiliser ce tableau pour suivre l'avancement du projet.

**Progression LogeFacile**

# **0%**

0 phases validées sur 17

Phase 0 – Audit SHOPPRO

Phase 1 – Préparation et identité

Phase 2 – Authentification et rôles

Phase 3 – Profils utilisateurs

Phase 4 – Gestion des annonces

Phase 5 – Photos des logements

Phase 6 – Catalogue et recherche

Phase 7 – Filtres avancés

Phase 8 – Détails des annonces

Phase 9 – Favoris

Phase 10 – Contact propriétaire

Phase 11 – Disponibilité des logements

Phase 12 – Tableau de bord propriétaire

Phase 13 – Espace administrateur complémentaire

Phase 14 – Finalisation mobile

Phase 15 – Sécurité et tests

Phase 16 – Préparation de la défense

Réinitialiser le suivi

## **Quelques décisions importantes pour éviter de perdre du temps**

1. **Ne pas refaire l'authentification si celle de SHOPPRO fonctionne déjà.** Nous l'adapterons aux rôles propriétaire et locataire.
2. **Ne pas recréer la gestion des images sans examiner celle des produits.** Nous réutiliserons son mécanisme si possible.
3. **Ne pas reconstruire les interfaces de zéro.** Nous adapterons les écrans, composants et navigations existants.
4. **Respecter l'exigence MVC et le package&#x20;**`http`**.** Ce sont des exigences pédagogiques qui devront être visibles dans le code final.
5. **Ne pas développer l'administration avant les fonctionnalités obligatoires.** Le cœur de l'examen est le parcours propriétaire-locataire.
6. **Ne pas supprimer prématurément les modules de SHOPPRO.** Nous les désactiverons seulement après avoir vérifié leurs dépendances et leurs éventuelles réutilisations.

**Notre première tâche sera donc la PHASE 0 : l'audit complet de&#x20;**`LogeFacile_API`**&#x20;et&#x20;**`LogeFacile_Mobile`**.** Nous établirons précisément ce qui existe déjà avant de décider des modifications à apporter. C'est cette méthode qui nous permettra de transformer SHOPPRO intelligemment, sans multiplier les fichiers ni casser les fonctionnalités utiles.