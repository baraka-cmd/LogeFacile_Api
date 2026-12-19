# Phase 5 — Plan de validation

## Backend

| Domaine | Vérification |
|---|---|
| Recherche | nom, email, téléphone, ID exact |
| Filtres | profil métier, statut, intervention |
| Pagination | page, per_page, has_more |
| Tri | liste blanche, rejet de colonnes arbitraires |
| Fiche | identité commune, activité par profil |
| Activité détaillée | visites, avis, favoris, support, pagination |
| Création | profil owner/tenant uniquement, lien de définition du mot de passe |
| Modification | liste blanche, email non vérifié après changement |
| Statuts | transitions explicites, motif de suspension/bannissement |
| Sessions | révocation des tokens lors des restrictions |
| Rôles | pas d’escalade vers admin/admin_staff |
| Dernier administrateur | verrouillage transactionnel et refus de retirer le seul administrateur opérationnel |
| Confidentialité | view_contact, view_sensitive, view_activity, audit.view |
| Audit | acteur, cible, action et avant/après filtrés |

Commande ciblée : `php artisan test --filter=AdminUserManagementTest`.

## Flutter

| Domaine | Vérification |
|---|---|
| Recherche | debounce, résultats serveur, réponses obsolètes ignorées |
| Filtres | profil, statut, intervention |
| Pagination | métadonnées serveur et chargement suivant |
| Fiche | propriétaire/locataire et compteurs immobiliers |
| Activité | sections dépliables, pagination, erreurs et retry |
| Permissions | contact, activité et actions selon l’acteur |
| Création | aucun mot de passe administrateur, confirmation d’envoi réelle |
| Suspension | motif obligatoire, durée ou sans échéance |
| Non-régression | navigation et affichage sur écran compact |

Commandes : `flutter analyze` et `flutter test test/features/admin/presentation/pages/admin_users_screen_test.dart`.

## État

Les tests sont ajoutés ou adaptés dans la branche de phase. Les sept workflows backend (qualité Laravel, qualité review, intégration complète, recherche API, annonces propriétaires, régression profil et catalogue public) sont tous verts sur le commit validé.
