# État fonctionnel Locataire / Propriétaire et cadrage de l’espace Administrateur

> **Projet :** LogeFacile  
> **Périmètre :** application Flutter, API Laravel et préparation de l’espace Administrateur  
> **Audit de référence :** branches `release/logefacile-api-complete-2026-12-18` et `release/logefacile-mobile-complete-2026-12-18)  
> **API inspectée :** commit `f1be0984aea8c4ee742783f73b13dbd6bc857073`  
> **Mobile inspecté :** commit `7a503550605c055e1e153898cbc353e95eb5dc73`  
> **Nature du document :** état constaté dans le code et proposition de cadrage. Ce document ne prétend pas que les fonctionnalités ont toutes été testées en exécution.

---

## 1. Objectif de cette documentation

Avant de développer ou de réorganiser l’espace Administrateur, il faut comprendre le fonctionnement réel des deux espaces qui font vivre LogeFacile :

- **Locataire :** recherche un logement, consulte les annonces, enregistre ses favoris, contacte le propriétaire, demande une visite et peut publier un avis après une visite terminée.
- **Propriétaire :** publie et gère ses logements, reçoit les demandes de visite, échange avec le locataire au sujet des créneaux, suit les avis et répond aux évaluations.
- **Administrateur :** doit superviser la plateforme, garantir la qualité des annonces et des comptes, traiter les signalements et les incidents, et disposer d’une vue transversale sur les activités.

L’administrateur ne doit pas être conçu comme une simple copie du tableau de bord vendeur de SHOPPRO. LogeFacile n’est plus une boutique en ligne : son cœur métier est la mise en relation autour d’un logement, de sa disponibilité, des visites, des avis et de la confiance entre utilisateurs.

Cette documentation sépare donc :
1. les fonctions présentes dans le code inspecté ;
2. les échanges qui existent réellement ;
3. les fonctions qui restent à construire ou à confirmer ;
4. les responsabilités attendues de l’administration.

## 2. Périmètre et limites de l’audit

L’audit s’appuie sur les deux branches de livraison publiées le 18 décembre 2026, et non uniquement sur l’ancienne branche `logefacile-phase-1`.

| Dépôt | Branche | Commit inspecté |
|---|---|---|
| API | `release/logefacile-api-complete-2026-12-18` | `f1be0984aea8c4ee742783f73b13dbd6bc857073` |
| Flutter | `release/logefacile-mobile-complete-2026-12-18` | `7a503550605c055e1e153898cbc353e95eb5dc73` |

Les fichiers et arbres GitHub ont été consultés en lecture seule. Aucun code applicatif n’a été modifié dans le cadre de l’audit. Aucun test automatisé n’a été exécuté par cette inspection distante : l’existence d’un test dans le dépôt ne prouve pas à elle seule que le scénario passe actuellement.

---

## 3. Vue générale du fonctionnement métier

Le parcours central de LogeFacile est le suivant :

```text
PROPRIÉTAIRE
   |
   | crée et publie une annonce
   v
CATALOGUE PUBLIC LOGEFACILE
   |
   | recherche, filtre et consulte
   v
LOCATAIRE
   |
   | ajoute éventuellement aux favoris
   | contacte le propriétaire par téléphone / WhatsApp
   | demande une visite dans LogeFacile
   v
DEMANDE DE VISITE
   |
   | le propriétaire accepte, refuse ou propose un autre créneau
   | le locataire confirme ou répond à la proposition
   v
VISITE CONFIRMÉE
   |
   | visite réalisée, annulée, expirée ou déclarée sans présentation
   v
AVIS SUR LE LOGEMENT (si visite terminée)
   |
   | réponse éventuelle du propriétaire
   | signalement éventuel à la plateforme
   v
SUPERVISION ADMINISTRATIVE
```

Les notifications informent les personnes des événements. Elles ne remplacent ni la demande de visite, ni une conversation privée, ni le support.

---

# PARTIE A — ESPACE LOCATAIRE

## 4. Recherche et découverte des logements

Le locataire peut parcourir le catalogue public des annonces immobilières.

Les possibilités identifiées comprennent notamment :

- consulter les annonces disponibles ;
- rechercher selon une localisation ou un quartier ;
- filtrer selon le loyer minimum et maximum ;
- sélectionner la devise ;
- filtrer selon le nombre de chambres ;
- filtrer selon le type de logement ;
- utiliser les possibilités de tri et de pagination ;
- ouvrir la fiche détaillée d’un logement ;
- consulter le profil public du propriétaire et, selon les données disponibles, ses autres annonces.

Le catalogue public doit présenter uniquement les annonces autorisées à être visibles. Les annonces en brouillon, retirées, supprimées ou dont le logement est loué ne doivent pas être proposées comme logements disponibles.

### 4.1 Détail d’une annonce

La fiche d’un logement présente les informations utiles à la décision :

- titre et type de logement ;
- localisation ;
- loyer mensuel et devise ;
- nombre de chambres ;
- description ;
- photos disponibles ;
- état de disponibilité ;
- informations publiques du propriétaire, lorsque leur visibilité est autorisée ;
- avis associés à ce logement ;
- logements similaires lorsque des résultats pertinents existent.

La ressource API publique protège les coordonnées du propriétaire : le téléphone n’est retourné que si le logement est disponible, si le contact n’est pas masqué sur l’annonce et si le profil autorise l’affichage public du numéro.

## 5. Favoris

Le locataire peut :

- ajouter un logement à ses favoris ;
- consulter sa liste de favoris ;
- retirer un logement ;
- vider sa liste ;
- consulter les informations de disponibilité et utiliser les filtres/tri prévus dans l’interface.

Les favoris constituent une préférence personnelle du locataire. Ils ne représentent ni une réservation, ni une demande de visite, ni une promesse de location.

## 6. Contact du propriétaire : point important sur la messagerie

Il faut distinguer trois mécanismes différents.

### 6.1 Contact direct par téléphone

Dans la fiche du logement, l’action **Appeler** ouvre l’application téléphonique du téléphone avec le numéro public du propriétaire, lorsque ce numéro est disponible.

L’appel se déroule en dehors de LogeFacile. Le contenu de l’appel n’est donc pas enregistré comme une conversation dans la base de données de LogeFacile.

### 6.2 Contact par WhatsApp

L’action **WhatsApp** construit un lien de contact avec le numéro du propriétaire et un texte initial prérempli. Le texte proposé indique notamment que le locataire est intéressé par le logement, rappelle le titre et le quartier, puis demande si le logement est toujours disponible et s’il est possible d’organiser une visite.

Cette action ouvre WhatsApp ou l’application compatible. Elle ne constitue pas une messagerie interne LogeFacile :
- les messages sont échangés dans WhatsApp ;
- le fil de discussion n’est pas enregistré dans les tables de LogeFacile par ce mécanisme ;
- l’administrateur LogeFacile ne dispose pas, par cette fonctionnalité, d’un historique des messages WhatsApp ;
- il ne faut pas présenter ce contact externe comme une conversation administrable depuis le tableau de bord.

### 6.3 Messagerie privée intégrée entre locataire et propriétaire

**Constat de l’inspection des branches de livraison : aucune fonctionnalité complète de conversation privée locataire ↔ propriétaire n’a été identifiée dans le code inspecté.**

La recherche dans l’arborescence API et Flutter n’a pas révélé de module dédié de conversations, de boîtes de réception, de fils de discussion ou de messages privés entre ces deux rôles.

Les modèles et écrans de messages trouvés appartiennent au **support client** et sont détaillés dans la section suivante. Il serait incorrect de les présenter comme une messagerie locataire-propriétaire.

Si le besoin produit est bien d’intégrer une messagerie de type WhatsApp directement dans LogeFacile, cette fonctionnalité doit être spécifiée et développée comme un module métier séparé. Elle ne doit pas être considérée comme déjà terminée.

## 7. Demande et suivi des visites

La visite est le principal processus transactionnel de mise en relation dans LogeFacile.

Le locataire peut :
- demander une visite depuis le détail d’un logement ;
- proposer une date et une heure ;
- ajouter un message à sa demande ;
- consulter ses visites et leur historique ;
- ouvrir le détail d’une visite ;
- confirmer un créneau proposé par le propriétaire ;
- accepter ou refuser une proposition de modification selon le scénario ;
- proposer un autre créneau ;
- annuler une visite lorsque les règles métier l’autorisent.

### 7.1 Cycle de vie constaté

Les statuts du modèle de visite comprennent :

| Statut technique | Signification fonctionnelle |
|---|---|
| `pending` | Demande initiale envoyée, en attente du propriétaire |
| `awaiting_tenant_confirmation` | Le propriétaire a accepté/proposé un créneau et attend la confirmation du locataire |
| `reschedule_pending` | Une proposition de changement de créneau attend la réponse de l’autre participant |
| `confirmed` | Le créneau de visite est confirmé |
| `rejected` | La demande a été refusée |
| `cancelled` | La visite a été annulée |
| `completed` | La visite a été déclarée terminée |
| `no_show` | Une absence a été déclarée |
| `expired` | La demande ou la proposition a dépassé son délai de réponse |

Le fonctionnement inclut des délais d’expiration : le traitement des demandes initiales et des propositions de changement n’est pas illimité. Des commandes planifiées existent pour l’expiration des visites obsolètes et l’envoi de rappels.

### 7.2 Historique des transitions

Le backend conserve un historique des changements d’état avec l’acteur, les raisons et des métadonnées. Cet historique est important pour :
- reconstituer la chronologie d’une visite ;
- comprendre qui a accepté, refusé, annulé ou modifié le créneau ;
- traiter une contestation ;
- éviter qu’une simple valeur de statut actuelle efface le contexte des événements précédents.

### 7.3 Points de vigilance

- Le propriétaire peut déclarer une visite terminée.
- Le propriétaire peut également déclarer un cas de non-présentation.
- Une déclaration de non-présentation ne doit pas être considérée automatiquement comme une vérité incontestable.
- En cas de contestation, l’administration doit pouvoir examiner l’historique, les informations disponibles et les déclarations des participants.
- Lorsque le propriétaire marque un logement comme loué, les visites actives ou futures concernées sont annulées et les locataires impactés sont notifiés.

## 8. Avis sur un logement

Le locataire peut consulter les avis d’un logement et publier un avis lorsqu’il satisfait aux règles d’éligibilité.

Le backend vérifie notamment que :
- l’utilisateur est bien le locataire concerné ;
- la visite liée au logement est terminée ;
- la visite appartient au locataire ;
- le locataire n’a pas déjà publié un avis pour ce même logement, selon la règle métier en place.

L’avis peut contenir :
- une note globale sur 5 ;
- un titre et un commentaire ;
- des évaluations complémentaires, notamment sur l’état du logement, la conformité de l’annonce, la localisation, le comportement du propriétaire et le rapport qualité/prix ;
- des photos liées à l’avis, dans la limite prévue par la validation backend.

Les photos d’un avis ne doivent pas être confondues avec les photos de l’annonce immobilière.

---

# PARTIE B — ESPACE PROPRIÉTAIRE

## 9. Tableau de bord propriétaire

Le tableau de bord propriétaire regroupe les indicateurs utiles à la gestion de ses annonces et de ses relations avec les locataires.

Les éléments identifiés comprennent notamment :
- nombre total de logements ;
- logements disponibles ;
- logements loués ;
- brouillons ;
- annonces à examiner, signalées ou retirées ;
- demandes de visite en attente ;
- visites du jour ;
- visites à venir ;
- nombre d’avis reçus ;
- avis nécessitant une réponse ;
- dernières modifications des annonces ;
- demandes de visite récentes ;
- alertes et éléments de suivi de l’espace propriétaire.

Ces indicateurs doivent être calculés côté backend à partir des données réelles appartenant au propriétaire connecté. Le mobile ne doit pas décider lui-même à quels logements ou visites un propriétaire a accès.

## 10. Création et gestion des annonces

Le formulaire de création est organisé en étapes fonctionnelles :

1. informations générales ;
2. localisation ;
3. caractéristiques ;
4. loyer et conditions ;
5. photo principale ;
6. aperçu et publication.

Les informations métier comprennent notamment :
- titre ;
- type de logement ;
- localisation géographique ;
- quartier ;
- loyer mensuel ;
- devise ;
- nombre de chambres ;
- description ;
- photo(s) disponibles ;
- état de publication et disponibilité.

Le propriétaire peut gérer ses annonces :
- consulter ses logements ;
- créer une annonce ;
- modifier une annonce ;
- prévisualiser le résultat ;
- publier ou dépublier ;
- modifier la disponibilité ;
- modifier le loyer et les informations ;
- gérer les photos selon les capacités exposées par l’API ;
- archiver, supprimer ou restaurer selon les règles du backend.

### 10.1 Publication et visibilité

La publication et la disponibilité sont deux notions différentes :
- **publication** : l’annonce est-elle présentée dans le catalogue public ?
- **disponibilité** : le logement est-il encore disponible à la location ?

Une annonce publiée mais dont le logement est loué ne doit pas être proposée comme un logement disponible. Un brouillon ne doit pas être visible publiquement.

### 10.2 Attention à la galerie de photos

Le code expose des structures et des routes relatives aux photos et à leur ordre. Toutefois, les limites réelles d’ajout et de gestion des photos doivent être vérifiées avec les services, validations, migrations et tests de la branche de livraison avant de promettre une galerie sans restriction. La documentation ne doit pas transformer la présence de routes en preuve que tous les scénarios de galerie fonctionnent parfaitement.

## 11. Gestion des visites reçues

Le propriétaire consulte les demandes de visite qui concernent ses propres annonces.

Il peut notamment :
- consulter la liste et le détail des visites reçues ;
- accepter une demande ;
- refuser une demande avec le contexte prévu ;
- proposer un autre créneau ;
- répondre à une proposition de changement ;
- confirmer ou annuler une visite selon les transitions autorisées ;
- déclarer la visite terminée ;
- déclarer une non-présentation.

Les transitions sont contrôlées côté backend par le service de visite et les règles d’autorisation. Le propriétaire ne doit jamais pouvoir modifier une visite appartenant à un autre propriétaire.

## 12. Avis reçus et réponses du propriétaire

L’espace propriétaire permet de consulter les avis associés à ses logements.

Les fonctions identifiées comprennent :
- résumé des évaluations ;
- consultation des avis ;
- filtrage et recherche ;
- repérage des avis négatifs ou sans réponse ;
- consultation des avis logement par logement ;
- réponse à un avis ;
- modification de la réponse selon les règles prévues ;
- signalement d’un avis à la plateforme.

Les avis doivent rester rattachés à leur annonce. Le propriétaire qui possède plusieurs logements ne doit pas voir les avis de toutes ses annonces fusionnés sans possibilité d’identifier le logement concerné.

Le propriétaire peut signaler un avis, mais il ne doit pas avoir le pouvoir de le supprimer lui-même ou de décider seul de sa modération. La décision de modération appartient à la plateforme.

## 13. Profil, coordonnées et assistance

Le propriétaire dispose d’un espace de profil et de préférences. La visibilité publique de ses coordonnées dépend des règles de confidentialité du profil et de l’annonce.

Le propriétaire peut également contacter le support de LogeFacile en créant un ticket et en échangeant avec l’assistance dans ce ticket.

L’existence d’un ticket de support ne signifie pas que le propriétaire dispose d’une conversation privée intégrée avec chaque locataire intéressé par son logement.

### 13.1 Vérification d’identité du propriétaire

L’audit n’a pas identifié de parcours complet et opérationnel de vérification du propriétaire présenté comme une étape d’onboarding actionnable dans l’espace propriétaire. Des éléments historiques de vérification vendeur/KYC existent dans l’héritage SHOPPRO, mais ils ne doivent pas être réutilisés automatiquement comme système de vérification immobilière sans définir :
- les justificatifs requis ;
- les règles de contrôle ;
- les statuts de vérification ;
- les personnes habilitées à valider ;
- les motifs de rejet ;
- la conservation sécurisée des documents ;
- les recours et la traçabilité.

---

# PARTIE C — LES MESSAGES ET NOTIFICATIONS : NE PAS CONFONDRE

## 14. Le système de messages qui existe réellement : les messages du support

Une messagerie est bien présente dans LogeFacile, mais le périmètre constaté est celui des **messages échangés dans un ticket entre un utilisateur et le support de la plateforme**.

### 14.1 Fonctionnement côté utilisateur

Le mobile contient notamment :
- une liste de tickets ;
- un écran de détail d’un ticket ;
- l’affichage du sujet, de la description, de la catégorie, de la priorité et du statut ;
- l’affichage chronologique des messages ;
- l’identification de l’expéditeur ;
- la date du message ;
- l’indication d’une pièce jointe ;
- un champ de rédaction et un bouton d’envoi ;
- le blocage de l’envoi lorsque le ticket est fermé.

Les fichiers Flutter concernés sont notamment :
- `lib/features/support/presentation/pages/my_tickets_screen.dart`
- `lib/features/support/presentation/pages/ticket_detail_screen.dart`
- `lib/features/support/presentation/providers/support_provider.dart`
- `lib/features/support/data/sources/support_api.dart`
- `lib/features/support/data/models/ticket_message_model.dart`
- `lib/features/support/domain/entities/ticket_message.dart`

### 14.2 Fonctionnement côté backend

Les entités principales sont :
- `SupportTicket` : le dossier de support ;
- `TicketMessage` : un message appartenant à un ticket.

Un ticket contient notamment :
- un numéro de ticket ;
- l’utilisateur qui l’a créé ;
- éventuellement une annonce liée ;
- un sujet et une description ;
- une catégorie ;
- une priorité ;
- un statut ;
- une personne éventuellement assignée ;
- les dates de résolution, fermeture et dernière réponse.

Un message contient notamment :
- l’identifiant du ticket ;
- l’identifiant de l’expéditeur ;
- le texte ;
- une éventuelle pièce jointe ;
- le type d’expéditeur (`user`, `admin` ou `system`) ;
- l’état de lecture et la date de lecture.

Le contrôleur vérifie que le ticket consulté appartient à l’utilisateur connecté. Il récupère les messages dans l’ordre chronologique. L’envoi est refusé si le ticket est fermé.

### 14.3 Catégories et statuts de support

Les catégories métier recensées dans les validations comprennent :
- problème d’annonce ;
- suspicion de fraude ;
- problème avec un propriétaire ;
- problème de compte ;
- problème de favoris ;
- problème de visite ;
- problème technique ;
- autre.

Une suspicion de fraude reçoit une priorité urgente par défaut.

Les statuts de ticket comprennent :
- `open` ;
- `pending` ;
- `in_progress` ;
- `waiting_user` ;
- `resolved` ;
- `closed` ;
- `reopened`.

### 14.4 Limite importante pour l’administration

Dans l’arborescence API de la branche inspectée, les contrôleurs de support identifiés sont les contrôleurs destinés aux tickets et messages utilisateur. Aucun contrôleur d’administration spécialisé dans la gestion des tickets et aucun ensemble de routes admin de support n’a été identifié dans cette inspection.

Le modèle de message prévoit bien `sender_type = admin`, mais cela ne suffit pas à prouver que l’interface et les endpoints administrateur de traitement des tickets sont terminés. Le volet admin du support doit donc être audité et complété séparément.

## 15. Notifications : un autre mécanisme

Les notifications informent le locataire ou le propriétaire des événements importants, par exemple :
- nouvelle demande de visite ;
- acceptation ou refus ;
- proposition de changement de créneau ;
- confirmation ;
- annulation ;
- visite terminée ou déclarée sans présentation ;
- changement de disponibilité d’un logement ;
- événements liés aux avis.

L’utilisateur peut consulter ses notifications, lire ou marquer comme non lues, archiver/restaurer selon les opérations exposées et gérer sa liste.

**Une notification n’est pas une conversation.** Elle est généralement un événement émis par le système. Elle ne permet pas à elle seule au locataire de discuter librement avec le propriétaire.

La présence d’enregistrements de notifications en base ne prouve pas non plus que tous les canaux externes (push, SMS, e-mail) sont configurés et opérationnels. Ces canaux doivent faire l’objet d’un audit distinct.

---

# PARTIE D — CE QUE L’ESPACE ADMINISTRATEUR DOIT DEVENIR

## 16. Principe de conception

L’espace Administrateur doit être le poste de supervision et de gouvernance de LogeFacile.

Il doit répondre à des questions concrètes :
- Combien de locataires et de propriétaires utilisent la plateforme ?
- Quels logements sont publiés, disponibles, loués, en brouillon ou signalés ?
- Quelles annonces nécessitent une modération ?
- Quelles visites sont en attente, confirmées, contestées ou expirées ?
- Quels avis ont été signalés ?
- Quels comptes présentent un risque ou nécessitent une action ?
- Quels tickets de support sont urgents ou sans réponse ?
- Quels événements doivent être audités ?

L’administration doit avoir une vue globale, mais les actions sensibles doivent rester limitées par des permissions et enregistrées dans un journal d’audit.

## 17. Modules administrateur à prévoir

### 17.1 Tableau de bord global

Afficher des indicateurs fiables issus du backend :
- nombre total de comptes ;
- nombre de locataires ;
- nombre de propriétaires ;
- comptes actifs, suspendus ou désactivés ;
- nombre d’annonces ;
- annonces disponibles et louées ;
- annonces en attente de modération ;
- annonces signalées ;
- demandes de visite et répartition par statut ;
- avis publiés et avis signalés ;
- tickets de support ouverts et urgents ;
- évolution de l’activité sur une période.

Les compteurs doivent être cohérents avec les filtres et les rôles réels. Il faut normaliser les anciens rôles hérités (`client`, `seller`) et les rôles LogeFacile (`tenant`, `owner`) afin de ne pas compter deux fois une même population ou d’accorder des droits de commerce par erreur.

### 17.2 Gestion des utilisateurs

L’administrateur doit pouvoir :
- rechercher et filtrer les utilisateurs ;
- consulter un profil et son historique utile ;
- distinguer locataire et propriétaire ;
- consulter l’activité liée au compte ;
- activer ou désactiver un compte ;
- suspendre ou rétablir un compte selon les permissions ;
- traiter les abus et les signalements ;
- consulter les événements d’administration.

Toute modification de rôle, suspension ou désactivation doit être autorisée côté backend, motivée et journalisée. Il ne faut jamais faire confiance au rôle envoyé par le mobile.

### 17.3 Gestion des propriétaires et confiance

Prévoir une vue dédiée des propriétaires :
- identité et coordonnées selon les droits ;
- nombre de logements ;
- annonces publiées ;
- visites reçues ;
- avis associés ;
- signalements ;
- état du compte ;
- statut de vérification, lorsqu’un vrai processus de vérification aura été défini.

Ne pas réactiver aveuglément les écrans KYC vendeur de SHOPPRO. Le processus immobilier doit avoir ses propres critères.

### 17.4 Modération des annonces

Le backend possède déjà un contrôleur d’administration des annonces et des routes de consultation/modération.

L’interface doit permettre de :
- lister les annonces ;
- filtrer par état, disponibilité, propriétaire, localisation et signalement ;
- consulter le détail complet ;
- examiner les photos et informations ;
- modérer avec une décision explicite ;
- enregistrer un motif ;
- conserver l’historique de décision ;
- notifier le propriétaire du résultat lorsque le mécanisme de notification correspondant est prévu.

Les actions doivent distinguer le retrait de publication, la suppression, l’archivage et le changement de disponibilité. Ces notions ne sont pas interchangeables.

### 17.5 Supervision des visites

**C’est un module important à ajouter ou à compléter.**

L’administrateur doit pouvoir :
- rechercher une visite par identifiant, annonce, locataire ou propriétaire ;
- filtrer par statut et période ;
- voir les deux participants et le logement concerné ;
- consulter la date demandée et la date confirmée ;
- visualiser la chronologie complète des transitions ;
- identifier les demandes expirées ;
- examiner les annulations ;
- traiter les contestations concernant une visite terminée ou un `no_show` ;
- consigner une décision administrative sans effacer l’historique initial.

Le backend inspecté expose les opérations locataire et propriétaire sur les visites, mais aucune route/contrôleur d’administration dédié aux visites n’a été identifié. Il faudra donc concevoir le périmètre admin et ses endpoints, plutôt que supposer qu’ils existent déjà.

L’administrateur ne doit pas modifier arbitrairement le statut d’une visite sans motif, permission et trace d’audit.

### 17.6 Modération des avis

Le backend contient déjà une gestion administrative des signalements d’avis :
- liste des signalements ;
- résolution d’un signalement.

L’interface admin doit compléter cette base avec :
- lecture de l’avis ;
- annonce concernée ;
- locataire auteur ;
- réponse du propriétaire ;
- motif du signalement ;
- historique ;
- décision motivée ;
- résultat de modération.

Il faut distinguer le signalement émis par un propriétaire de la décision prise par l’administrateur.

### 17.7 Support et tickets

Le module admin doit être construit autour des tickets et de leurs fils de messages, pas autour d’une fausse messagerie locataire-propriétaire.

Fonctions à prévoir :
- boîte de réception de tous les tickets ;
- filtres par statut, catégorie et priorité ;
- repérage des tickets urgents ;
- affectation à un agent ;
- consultation du profil de l’auteur et de l’annonce liée ;
- lecture chronologique des messages ;
- réponse du support ;
- gestion des pièces jointes de manière sécurisée ;
- marquage lu/non lu ;
- changement de statut ;
- résolution et fermeture ;
- réouverture lorsque cela est autorisé ;
- journal des actions de l’agent.

Le backend possède déjà les modèles et les opérations utilisateur de support, mais l’API admin correspondante n’a pas été identifiée dans la branche auditée. Ce module doit être vérifié et développé sans exposer les tickets d’un utilisateur à un autre.

### 17.8 Notifications et communication plateforme

L’administration peut avoir besoin de :
- consulter les événements de notification ;
- comprendre les échecs de distribution ;
- envoyer des annonces générales ou messages d’information, si cette fonction est prévue ;
- segmenter correctement les audiences locataires et propriétaires ;
- conserver l’historique des campagnes.

Une notification administrative ne doit pas devenir un canal de conversation privée entre deux utilisateurs.

### 17.9 Journal d’audit

Enregistrer au minimum :
- administrateur auteur de l’action ;
- action effectuée ;
- entité concernée ;
- valeur avant/après lorsque pertinent ;
- motif ;
- date et heure ;
- résultat ;
- identifiant de corrélation si disponible.

Les opérations sensibles sont notamment : suspension de compte, changement de rôle, modération d’annonce, décision sur un avis, traitement d’une contestation de visite et intervention sur un ticket.

## 18. Fonctions déjà présentes côté API admin et écarts constatés

Dans les routes et contrôleurs inspectés, les éléments suivants existent déjà côté backend :
- tableau de bord admin ;
- gestion des utilisateurs ;
- gestion/modération des annonces immobilières ;
- traitement des signalements d’avis ;
- plusieurs modules historiques de commerce hérités de SHOPPRO, conditionnés par `legacy.commerce_enabled`.

Les éléments suivants ne doivent pas être considérés comme terminés sur la seule base de cette inspection :
- gestion admin complète des visites ;
- gestion admin complète des tickets de support et réponses aux messages ;
- processus immobilier complet de vérification des propriétaires ;
- messagerie privée locataire-propriétaire ;
- audit complet de livraison push/SMS/e-mail des notifications.

## 19. Architecture fonctionnelle recommandée

### 19.1 Backend Laravel

Conserver une séparation claire :

- **Routes API admin** : exposent les opérations administratives protégées.
- **Middleware** : authentification, compte actif, accès au panneau admin et permission précise.
- **Form Requests** : valident les filtres et données d’action.
- **Policies / permissions** : contrôlent l’accès à chaque ressource et opération.
- **Controllers** : orchestrent les demandes sans porter toute la logique métier.
- **Services** : portent les décisions de modération, transitions, affectations et traitements.
- **Resources** : exposent des réponses JSON stables et minimales.
- **Models** : représentent utilisateurs, annonces, visites, avis, tickets et historiques.
- **Audit log** : trace les actions administratives.

Les routes admin doivent rester séparées des routes publiques et des routes de l’espace locataire/propriétaire.

### 19.2 Flutter

Organiser les écrans par domaines métier, en gardant la séparation data/domain/presentation déjà utilisée dans les fonctionnalités existantes.

Structure cible indicative :

```text
lib/features/admin/
  dashboard/
    data/
    domain/
    presentation/
  users/
    data/
    domain/
    presentation/
  owners/
    data/
    domain/
    presentation/
  listings/
    data/
    domain/
    presentation/
  visits/
    data/
    domain/
    presentation/
  reviews/
    data/
    domain/
    presentation/
  support/
    data/
    domain/
    presentation/
  notifications/
    data/
    domain/
    presentation/
  audit/
    data/
    domain/
    presentation/
```

Les écrans admin doivent utiliser des modèles et services adaptés à LogeFacile. Les anciens écrans de commandes, stocks, livraisons, promotions commerciales et gestion des produits ne doivent pas être simplement renommés en logements ou visites si leur logique métier n’est plus valable.

## 20. Sécurité et règles non négociables

1. Toute permission est vérifiée côté serveur.
2. L’interface Flutter masque les actions non autorisées, mais cette protection visuelle ne remplace jamais le backend.
3. Un locataire ne peut consulter que ses propres visites et tickets.
4. Un propriétaire ne peut consulter que ses annonces, visites reçues et avis associés à ses logements.
5. Un administrateur ne reçoit que les permissions explicitement attribuées.
6. Les pièces jointes de support ne doivent jamais être accessibles par simple connaissance d’un chemin de fichier.
7. Les actions de modération et de suspension doivent être motivées et journalisées.
8. Les identifiants transmis par le mobile ne suffisent jamais à prouver la propriété d’une ressource.
9. Les rôles historiques de SHOPPRO ne doivent pas contourner les rôles LogeFacile.
10. Les données personnelles et coordonnées doivent respecter les règles de visibilité.
11. Les messages de support ne doivent pas être confondus avec des messages privés entre locataire et propriétaire.
12. Les actions administratives sur une visite ne doivent pas supprimer son historique.

---

# PARTIE E — PLAN DE TRAVAIL AVANT ET PENDANT LE DÉVELOPPEMENT ADMIN

## 21. Ordre recommandé

### Phase 0 — Audit admin ciblé
- inventorier tous les écrans Flutter admin existants ;
- inventorier toutes les routes, contrôleurs, services et permissions admin ;
- distinguer les modules LogeFacile des modules SHOPPRO encore conditionnés par `legacy.commerce_enabled` ;
- vérifier les tests existants et les lacunes ;
- cartographier les actions de chaque écran vers son endpoint.

### Phase 1 — Socle de l’administration
- navigation admin ;
- tableau de bord réel ;
- permissions ;
- recherche et filtres ;
- composants communs de liste, détail, statut et confirmation ;
- gestion des erreurs et états vides.

### Phase 2 — Utilisateurs et propriétaires
- comptes locataires ;
- comptes propriétaires ;
- statut et sécurité des comptes ;
- historique et signalements ;
- conception du futur processus de vérification immobilière.

### Phase 3 — Annonces et modération
- annonces ;
- détails ;
- statuts de publication et disponibilité ;
- photos ;
- décisions et motifs ;
- notifications associées.

### Phase 4 — Visites
- liste globale ;
- filtres ;
- détail ;
- chronologie ;
- expirations ;
- contestations ;
- journal des interventions.

### Phase 5 — Avis
- liste globale ;
- signalements ;
- réponses propriétaires ;
- décisions de modération ;
- historique.

### Phase 6 — Support et messages de support
- boîte de réception ;
- affectation ;
- conversation du ticket ;
- pièces jointes ;
- statuts et résolution ;
- suivi des délais de réponse.

### Phase 7 — Notifications et audit
- audiences ;
- historique ;
- état des distributions ;
- journal d’audit consultable.

### Phase 8 — Validation
- tests backend d’autorisations et de règles métier ;
- tests Flutter des parcours admin ;
- vérification des erreurs 401/403/404/422 ;
- vérification de l’isolation entre locataires, propriétaires et administrateurs ;
- vérification de la cohérence des statistiques ;
- tests des scénarios de contestation ;
- revue finale des modules commerciaux hérités.

## 22. Décision à prendre concernant la messagerie locataire-propriétaire

Avant de construire l’administration, il faut prendre une décision produit explicite :

**Option A — Conserver le modèle actuel :**
- contact direct par téléphone ;
- contact externe via WhatsApp ;
- demandes de visite structurées dans LogeFacile ;
- messages internes uniquement dans le support entre utilisateur et plateforme.

Dans cette option, l’administrateur ne peut pas consulter les conversations WhatsApp ni les appels, car ils se déroulent hors de LogeFacile.

**Option B — Ajouter une vraie messagerie intégrée :**
- conversations rattachées à un logement et à ses participants ;
- liste des conversations côté locataire et propriétaire ;
- messages texte ;
- pièces jointes si nécessaires ;
- statut envoyé/lu ;
- horodatage ;
- notifications de nouveaux messages ;
- blocage et signalement ;
- règles de conservation et de suppression ;
- contrôles d’accès stricts ;
- modération ou accès administratif exceptionnel, justifié et audité.

Si l’option B est retenue, il faudra définir les règles d’accès de l’administration. L’administrateur ne doit pas lire librement toutes les conversations privées par défaut. Un accès de modération doit être limité à un signalement ou à une procédure justifiée, avec traçabilité.

Il ne faut pas détourner les tables `support_tickets` et `ticket_messages` pour créer artificiellement une messagerie entre locataire et propriétaire. Le support et la messagerie métier ont des objectifs, des participants et des règles de confidentialité différents.

---

## 23. Références de code consultées

### API Laravel

- `routes/api.php`
- `app/Http/Controllers/Api/Owner/ListingController.php`
- `app/Http/Controllers/Api/Owner/OwnerDashboardController.php`
- `app/Http/Controllers/Api/Listing/PublicListingController.php`
- `app/Http/Controllers/Api/Listing/PublicOwnerController.php`
- `app/Http/Controllers/Api/Visit/VisitController.php`
- `app/Services/VisitService.php`
- `app/Models/Visit.php`
- `app/Models/VisitStatusHistory.php`
- `app/Http/Controllers/Api/Listing/ListingReviewController.php`
- `app/Models/ListingReview.php`
- `app/Http/Resources/Api/Listing/PublicListingResource.php`
- `app/Http/Controllers/Api/Support/SupportTicketController.php`
- `app/Http/Controllers/Api/Support/TicketMessageController.php`
- `app/Models/Support/SupportTicket.php`
- `app/Models/Support/TicketMessage.php`
- `app/Http/Controllers/Api/Admin/AdminDashboardController.php`
- `app/Http/Controllers/Api/Admin/AdminUserController.php`
- `app/Http/Controllers/Api/Admin/AdminListingController.php`
- `app/Http/Controllers/Api/Admin/AdminListingReviewController.php`

### Flutter

- `lib/features/owner_dashboard/`
- `lib/features/listings/presentation/pages/listing_form_screen.dart`
- `lib/features/listings/presentation/pages/my_listings_screen.dart`
- `lib/features/listings/presentation/pages/listing_detail_screen.dart`
- `lib/features/visits/`
- `lib/features/reviews/`
- `lib/features/support/`
- `lib/features/notifications/`
- `lib/features/admin/`

### Liens GitHub des dépôts

- API : https://github.com/baraka-cmd/LogeFacile_Api
- Mobile : https://github.com/baraka-cmd/LogeFacile_Mobile

---

## 24. Conclusion

LogeFacile dispose déjà d’un socle fonctionnel important pour les locataires et les propriétaires : catalogue immobilier, favoris, annonces, visites avec historique, avis par logement, notifications et support avec messages par ticket.

Le point essentiel à ne pas mal interpréter est la messagerie : **les messages intégrés identifiés sont ceux du support utilisateur ↔ plateforme. Le contact locataire ↔ propriétaire passe actuellement par téléphone ou WhatsApp externe, tandis que les visites sont gérées dans LogeFacile. Une messagerie privée intégrée entre ces deux rôles n’a pas été identifiée dans les branches auditées.**

L’administration doit donc être conçue autour des véritables objets métier de LogeFacile : utilisateurs, propriétaires, annonces, visites, avis, tickets de support, notifications et audit. Les modules admin des visites et du support, ainsi qu’une éventuelle messagerie privée, doivent être traités comme des chantiers identifiés et non comme des fonctionnalités déjà acquises.
