# Phase 7 — Gestion et modération des annonces immobilières

## Contrat métier implémenté

Les quatre dimensions sont conservées séparément :

- status : publication (draft, published) ;
- availability_status : disponibilité (available, rented) ;
- moderation_status : pending, normal (état historique), compliant, flagged, under_review, removed, reinstated ;
- deleted_at : archivage/suppression logique géré par le cycle de vie existant.

Les nouvelles annonces sont créées en pending. La publication propriétaire exige une vérification propriétaire approuvée et un statut de modération compliant ou reinstated.

Les annonces historiques en normal restent identifiables comme legacy_unreviewed. Aucune migration ne les transforme silencieusement en compliant. Elles conservent temporairement leur visibilité actuelle pour éviter de masquer massivement les annonces déjà publiées ; elles doivent être examinées avant toute nouvelle publication après dépublication.

Les états pending, flagged, under_review et removed ne sont pas visibles dans le catalogue public. compliant et reinstated peuvent être visibles uniquement si la publication, la disponibilité et l'état du propriétaire le permettent.

## Routes

### Consultation administrative

- GET /api/v1/admin/annonces
- GET /api/v1/admin/annonces/stats
- GET /api/v1/admin/annonces/{listing}
- GET /api/v1/admin/annonces/{listing}/history
- GET /api/v1/admin/annonces/{listing}/reports

Filtres validés : recherche, publication, disponibilité, modération, propriétaire, quartier, type, statut de signalement, période, tri autorisé, devise requise pour le tri des loyers et pagination plafonnée à 50 éléments.

### Décision de modération

PATCH /api/v1/admin/annonces/{listing}/moderation

Actions autorisées :

- mark_compliant
- flag
- start_review
- remove avec removal_scope=temporary|permanent
- reinstate

Chaque action exige un reason_code et un motif détaillé. Les transitions sont contrôlées dans le service, dans une transaction et sous verrouillage de la ligne. Les anciennes valeurs moderation_status=normal|flagged|removed restent temporairement traduites en actions explicites pour compatibilité.

### Signalements immobiliers

- POST /api/v1/me/annonces/{listing}/reports
- GET /api/v1/admin/listing-reports
- GET /api/v1/admin/listing-reports/{report}
- POST /api/v1/admin/listing-reports/{report}/assign
- POST /api/v1/admin/listing-reports/{report}/resolve
- POST /api/v1/admin/listing-reports/{report}/dismiss

Un signalement ne modifie jamais automatiquement le statut de modération. Un même utilisateur ne peut pas multiplier les signalements ouverts pour la même annonce. Les signalements peuvent être traités séparément ou associés à une décision par report_ids.

## Traçabilité et sécurité

- listing_moderation_events conserve acteur, action, anciens/nouveaux états, motif et métadonnées.
- listing_reports conserve déclarant, catégorie, description, affectation et résolution.
- Les permissions de consultation, examen, signalement, retrait, rétablissement, historique et signalements sont séparées.
- Le middleware exige le rôle admin_staff pour les agents non-administrateurs ; les Policies revalident l'action.
- Les propriétaires ne peuvent pas soumettre les champs de modération ni publier directement une annonce.
- Les justificatifs d'identité ne sont jamais exposés par la Resource d'annonce.

## Politique des visites

Le contrôleur administratif ne modifie pas les visites. AdminListingService délègue à VisitService :

- tout retrait administratif annule les demandes en attente et les propositions non confirmées ;
- une dépublication ou un archivage volontaire par le propriétaire annule les demandes en attente via VisitService, mais conserve les visites confirmées ;
- le passage à rented conserve le comportement existant qui annule les visites futures selon la politique VisitService ;
- un retrait temporaire conserve les visites confirmées ;
- un retrait définitif annule aussi les visites confirmées futures ;
- l'historique et les notifications des participants sont conservés ;
- les visites terminées ne sont jamais supprimées.

Le passage du logement à rented continue d'utiliser le flux propriétaire existant de ListingService.

## Limite de compatibilité à surveiller

La valeur historique normal n'est pas considérée comme une preuve de contrôle humain. Elle est exposée dans les statistiques et les filtres comme ancien état à examiner. Sa visibilité actuelle est maintenue provisoirement afin de ne pas provoquer un retrait massif implicite des annonces existantes. La politique de migration de production devra être validée avant de convertir ces enregistrements en pending.


## Cycle de vie et historique propriétaire

Le cycle de vie existant repose sur SoftDeletes : une annonce avec deleted_at est archivée, reste consultable par l'administration et conserve ses signalements et événements. La liste administrative inclut les annonces actives et archivées ; lifecycle_status permet de les séparer. Une annonce archivée peut être consultée et son historique lu, mais elle ne peut pas recevoir une décision de modération tant qu'elle n'a pas été restaurée. La suppression physique n'est pas un état métier conservé et reste bloquée par les références de signalement/historique lorsqu'elles existent.

Les opérations propriétaire de publication, dépublication, disponibilité, modification du contenu, modification des photos, archivage et restauration sont également inscrites dans listing_moderation_events. Une modification du contenu ou des photos d'une annonce historiquement conforme, rétablie ou encore en état legacy normal la remet en pending afin d'exiger un nouvel examen avant qu'elle puisse être republiée ou rester visible. Les changements ne modifient jamais les champs administratifs transmis par le client.
