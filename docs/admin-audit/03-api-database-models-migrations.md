# Cartographie des modèles, relations et migrations API

**Référence :** `main` — `93b0620c7be8f155ef4ddc69a9df0abeadf89f45`.  
**Inventaire Git :** 112 fichiers de migration PHP présents dans l'arbre de cette référence. Le nombre ne prouve pas qu'ils ont tous été exécutés sur une base réelle.

## 1. Modèles LogeFacile principaux

| Domaine | Modèles | Relations et enjeux |
|---|---|---|
| Comptes | `User`, `UserProfile`, `UserPreference`, `UserNotificationPreference`, `Role`, `Permission` | rôles multiples, permissions, statut de compte, profils owner/tenant |
| Annonces | `Listing`, `AnnonceImage`, `ListingFavorite` | propriétaire, images, visibilité, disponibilité, modération |
| Visites | `Visit`, `VisitStatusHistory` | listing, tenant, owner, proposer, historique des transitions |
| Avis immobilier | `ListingReview`, `ListingReviewImage`, `ListingReviewReport`, `ListingReviewResponse`, `ListingReviewResponseRevision` | avis par annonce, réponse du propriétaire, signalement et révisions |
| Support | `SupportTicket`, `TicketMessage` | auteur, annonce liée, ancienne commande optionnelle, affectation admin, messages |
| Messagerie privée | `Conversation`, `ConversationParticipant`, `Message` | participant locataire/propriétaire, annonce/visite de contexte, idempotence |
| Gouvernance | `AdminLog`, `SecurityEvent`, `Setting`, `SettingHistory` | journal administratif, événements sécurité, historique paramètres |
| Contenu | `Faq`, `FaqCategory`, `LegalDocument`, `LegalDocumentVersion`, `Banner` | publication, audience, versions et acceptations |
| Notifications | `Notification`, `NotificationCampaign`, `NotificationCampaignDelivery` | destinataires, préférences, déduplication, livraison |
| Héritage SHOPPRO | `Product`, `Category`, `Brand`, `Stock`, `Order`, `Payment`, `Promotion`, `SellerProfile`, `SellerKycSubmission`, etc. | dépendances commerciales à isoler et inventorier avant désactivation |

## 2. Migrations immobilières et transversales importantes

- `2026_12_11_160000_create_annonces_table.php` et `2026_12_11_160100_create_annonce_images_table.php`.
- `2026_12_14_120000_add_moderation_to_annonces_table.php`.
- `2026_12_14_140000_add_availability_status_to_annonces_table.php`.
- `2026_12_14_150000_add_public_catalog_indexes_to_annonces_table.php`.
- `2026_12_16_200000_create_visits_table.php`.
- `2026_12_16_210000_create_listing_reviews_tables.php`.
- `2026_12_17_000001_add_owner_created_at_index_to_visits_table.php`.
- `2026_12_17_000001_create_listing_review_reports_and_response_history.php`.
- `2026_12_17_000100_add_active_request_lookup_index_to_visits_table.php`.
- `2026_12_17_120000_add_no_show_details_to_visits_table.php`.
- `2026_12_18_150000_create_property_messaging_tables.php`.
- Migrations de préférences, notification, FAQ, bannières, KYC et gouvernance datées de décembre 2026.

## 3. Structure des visites

La migration de base crée :
- `visits` avec référence unique, `listing_id`, `tenant_id`, `owner_id`, créneau demandé/proposé/confirmé, statut, motifs et dates de cycle de vie ;
- `visit_status_histories` avec action, anciens/nouveaux statuts, acteur, motif et métadonnées JSON ;
- index sur les listes locataire/propriétaire et les rendez-vous.

La migration de messagerie ajoute un contexte optionnel `context_visit_id` à `conversations` et `visit_id` à `messages`. Elle prévoit aussi une clé d'idempotence unique par conversation/expéditeur.

## 4. Structure du support

`SupportTicket` conserve `user_id`, `order_id` optionnel historique, `annonce_id` optionnel, `assigned_to`, priorité, statut, pièces jointes et horodatages de résolution/fermeture. `TicketMessage` conserve le type d'expéditeur et les pièces jointes. Le modèle prévoit les statuts open/pending/resolved/closed/reopened.

**Écart :** la structure support est déjà partiellement adaptée aux annonces, mais aucune route d'inbox admin n'est exposée dans le groupe administratif observé.

## 5. KYC et propriétaires

Les modèles et migrations KYC observés restent nommés `SellerKycSubmission`, `SellerKycDocument`, `SellerProfile`. Le contrôleur KYC administratif utilise `SellerKycService`. Le rôle `owner` LogeFacile ne doit pas être assimilé automatiquement à `seller` sans vérifier les données, relations et migrations de conversion.

## 6. Points de vigilance migration

- Deux migrations partagent le préfixe temporel `2026_12_14_170000` : adaptation des bannières et ajout du support des annonces aux tickets.
- Deux migrations partagent le préfixe `2026_12_17_000001` : index visites et tables de signalements/réponses d'avis.
- Ces noms ne sont pas à eux seuls une preuve d'échec : Laravel ordonne les noms de migration, mais l'ordre effectif et les dépendances doivent être vérifiés sur la base de test et sur une copie du schéma déployé.
- Les migrations `create_faqs_table` et `create_support_tickets_table` de septembre sont en réalité des migrations d'évolution conditionnelles, malgré le préfixe `create` dans leur nom.
- La migration `2026_11_30_000001_reconcile_faq_and_support_schema.php` vérifie la présence de tables/colonnes avant certaines évolutions ; son comportement dépend du schéma réel au moment de l'exécution.
- Les opérations `down()` et les migrations de données doivent être examinées avant tout rollback. Un rollback de code ne restaure pas les données supprimées.

## 7. Ce qui reste non vérifiable à distance

- Contenu réel de `migrations` dans les environnements local, staging et production.
- Versions MySQL/MariaDB et différences de moteur/DDL.
- Colonnes ajoutées manuellement ou dérive du schéma.
- Taille des tables, contraintes réelles et index présents.
- Résultat de `php artisan migrate:status`, `php artisan migrate --pretend` et des tests sur base isolée.

Aucune migration n'a été exécutée pendant cet audit. Ne pas lancer `migrate:fresh`, `db:wipe` ou rollback sur une base utile.
