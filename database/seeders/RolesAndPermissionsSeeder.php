<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User\Role;
use App\Models\User\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Seed des rôles et permissions
     */
    public function run(): void
    {
        // 📊 Créer les permissions de base
        $permissions = [
            // Produits
            ['name' => 'create-product', 'display_name' => 'Créer un produit', 'group' => 'products', 'action' => 'create'],
            ['name' => 'read-product', 'display_name' => 'Lire un produit', 'group' => 'products', 'action' => 'read'],
            ['name' => 'update-product', 'display_name' => 'Modifier un produit', 'group' => 'products', 'action' => 'update'],
            ['name' => 'delete-product', 'display_name' => 'Supprimer un produit', 'group' => 'products', 'action' => 'delete'],
            ['name' => 'create-listing', 'display_name' => 'Créer une annonce immobilière', 'group' => 'listings', 'action' => 'create'],
            ['name' => 'read-listing', 'display_name' => 'Lire une annonce immobilière', 'group' => 'listings', 'action' => 'read'],
            ['name' => 'update-listing', 'display_name' => 'Modifier une annonce immobilière', 'group' => 'listings', 'action' => 'update'],
            ['name' => 'delete-listing', 'display_name' => 'Supprimer une annonce immobilière', 'group' => 'listings', 'action' => 'delete'],
            
            // Commandes
            ['name' => 'create-order', 'display_name' => 'Créer une commande', 'group' => 'orders', 'action' => 'create'],
            ['name' => 'read-order', 'display_name' => 'Lire une commande', 'group' => 'orders', 'action' => 'read'],
            ['name' => 'update-order', 'display_name' => 'Modifier une commande', 'group' => 'orders', 'action' => 'update'],
            ['name' => 'delete-order', 'display_name' => 'Supprimer une commande', 'group' => 'orders', 'action' => 'delete'],
            
            // Utilisateurs
            ['name' => 'create-user', 'display_name' => 'Créer un utilisateur', 'group' => 'users', 'action' => 'create'],
            ['name' => 'read-user', 'display_name' => 'Lire un utilisateur', 'group' => 'users', 'action' => 'read'],
            ['name' => 'update-user', 'display_name' => 'Modifier un utilisateur', 'group' => 'users', 'action' => 'update'],
            ['name' => 'delete-user', 'display_name' => 'Supprimer un utilisateur', 'group' => 'users', 'action' => 'delete'],
            
            // Catégories
            ['name' => 'create-category', 'display_name' => 'Créer une catégorie', 'group' => 'categories', 'action' => 'create'],
            ['name' => 'read-category', 'display_name' => 'Lire une catégorie', 'group' => 'categories', 'action' => 'read'],
            ['name' => 'update-category', 'display_name' => 'Modifier une catégorie', 'group' => 'categories', 'action' => 'update'],
            ['name' => 'delete-category', 'display_name' => 'Supprimer une catégorie', 'group' => 'categories', 'action' => 'delete'],
            
            // Paiements
            ['name' => 'create-payment', 'display_name' => 'Créer un paiement', 'group' => 'payments', 'action' => 'create'],
            ['name' => 'read-payment', 'display_name' => 'Lire un paiement', 'group' => 'payments', 'action' => 'read'],
            ['name' => 'update-payment', 'display_name' => 'Modifier un paiement', 'group' => 'payments', 'action' => 'update'],
            
            // Avis
            ['name' => 'moderate-review', 'display_name' => 'Modérer un avis', 'group' => 'reviews', 'action' => 'manage'],
            
            // Paramètres
            ['name' => 'manage-settings', 'display_name' => 'Gérer les paramètres', 'group' => 'settings', 'action' => 'manage'],

            // Administration marketplace
            ['name' => 'admin.sellers.view', 'display_name' => 'Voir les vendeurs', 'group' => 'sellers', 'action' => 'read'],
            ['name' => 'admin.sellers.update', 'display_name' => 'Modifier les boutiques', 'group' => 'sellers', 'action' => 'update'],
            ['name' => 'admin.sellers.suspend', 'display_name' => 'Suspendre une boutique', 'group' => 'sellers', 'action' => 'suspend'],
            ['name' => 'admin.sellers.activate', 'display_name' => 'Activer une boutique', 'group' => 'sellers', 'action' => 'activate'],
            ['name' => 'admin.sellers.feature', 'display_name' => 'Mettre une boutique en avant', 'group' => 'sellers', 'action' => 'feature'],
            ['name' => 'admin.sellers.finance', 'display_name' => 'Consulter les finances vendeur', 'group' => 'sellers', 'action' => 'finance'],
            ['name' => 'admin.sellers.history', 'display_name' => 'Consulter l’historique vendeur', 'group' => 'sellers', 'action' => 'history'],
            ['name' => 'admin.kyc.view', 'display_name' => 'Consulter les dossiers KYC', 'group' => 'kyc', 'action' => 'read'],
            ['name' => 'admin.kyc.review', 'display_name' => 'Examiner les dossiers KYC', 'group' => 'kyc', 'action' => 'review'],
            ['name' => 'admin.kyc.approve', 'display_name' => 'Valider les dossiers KYC', 'group' => 'kyc', 'action' => 'approve'],
            ['name' => 'admin.kyc.reject', 'display_name' => 'Refuser les dossiers KYC', 'group' => 'kyc', 'action' => 'reject'],
            ['name' => 'admin.kyc.view_sensitive', 'display_name' => 'Consulter les données KYC sensibles', 'group' => 'kyc', 'action' => 'view_sensitive'],
            ['name' => 'admin.owners.view', 'display_name' => 'Consulter les propriétaires', 'group' => 'owners', 'action' => 'read'],
            ['name' => 'admin.owners.verification.view', 'display_name' => 'Consulter les dossiers de vérification immobilière', 'group' => 'owner_verification', 'action' => 'read'],
            ['name' => 'admin.owners.verification.history.view', 'display_name' => 'Consulter l’historique des vérifications immobilières', 'group' => 'owner_verification', 'action' => 'history'],
            ['name' => 'admin.owners.verification.assign', 'display_name' => 'Attribuer les dossiers de vérification immobilière', 'group' => 'owner_verification', 'action' => 'assign'],
            ['name' => 'admin.owners.verification.review', 'display_name' => 'Examiner les dossiers de vérification immobilière', 'group' => 'owner_verification', 'action' => 'review'],
            ['name' => 'admin.owners.verification.correct', 'display_name' => 'Demander des corrections de vérification immobilière', 'group' => 'owner_verification', 'action' => 'correct'],
            ['name' => 'admin.owners.verification.approve', 'display_name' => 'Approuver les dossiers de vérification immobilière', 'group' => 'owner_verification', 'action' => 'approve'],
            ['name' => 'admin.owners.verification.reject', 'display_name' => 'Rejeter les dossiers de vérification immobilière', 'group' => 'owner_verification', 'action' => 'reject'],
            ['name' => 'admin.owners.verification.reverify', 'display_name' => 'Demander une nouvelle vérification immobilière', 'group' => 'owner_verification', 'action' => 'reverify'],
            ['name' => 'admin.owners.verification.documents.view', 'display_name' => 'Consulter les justificatifs immobiliers sensibles', 'group' => 'owner_verification', 'action' => 'documents_view'],
            ['name' => 'admin.owners.verification.documents.download', 'display_name' => 'Télécharger les justificatifs immobiliers sensibles', 'group' => 'owner_verification', 'action' => 'documents_download'],
            ['name' => 'admin.users.view', 'display_name' => 'Consulter les utilisateurs', 'group' => 'users', 'action' => 'read'],
            ['name' => 'admin.users.create', 'display_name' => 'Créer des utilisateurs', 'group' => 'users', 'action' => 'create'],
            ['name' => 'admin.users.update', 'display_name' => 'Modifier les utilisateurs', 'group' => 'users', 'action' => 'update'],
            ['name' => 'admin.users.suspend', 'display_name' => 'Suspendre les utilisateurs', 'group' => 'users', 'action' => 'suspend'],
            ['name' => 'admin.users.ban', 'display_name' => 'Bannir les utilisateurs', 'group' => 'users', 'action' => 'ban'],
            ['name' => 'admin.users.restore', 'display_name' => 'Restaurer les utilisateurs', 'group' => 'users', 'action' => 'restore'],
            ['name' => 'admin.users.delete', 'display_name' => 'Supprimer les utilisateurs', 'group' => 'users', 'action' => 'delete'],
            ['name' => 'admin.users.manage_roles', 'display_name' => 'Gérer les rôles utilisateurs', 'group' => 'users', 'action' => 'manage_roles'],
            ['name' => 'admin.users.manage_permissions', 'display_name' => 'Gérer les permissions du personnel', 'group' => 'users', 'action' => 'manage_permissions'],
            ['name' => 'admin.audit.view', 'display_name' => 'Consulter les audits administratifs', 'group' => 'audit', 'action' => 'read'],
            ['name' => 'admin.products.view', 'display_name' => 'Consulter le catalogue produits', 'group' => 'products', 'action' => 'read'],
            ['name' => 'admin.products.manage', 'display_name' => 'Gérer les produits', 'group' => 'products', 'action' => 'manage'],
            ['name' => 'admin.listings.view', 'display_name' => 'Consulter les annonces immobilières', 'group' => 'listings', 'action' => 'read'],
            ['name' => 'admin.listings.manage', 'display_name' => 'Modérer les annonces immobilières', 'group' => 'listings', 'action' => 'manage'],
            ['name' => 'admin.listings.view_details', 'display_name' => 'Consulter les détails administratifs des annonces', 'group' => 'listings', 'action' => 'view_details'],
            ['name' => 'admin.listings.review', 'display_name' => 'Examiner et déclarer les annonces conformes', 'group' => 'listings', 'action' => 'review'],
            ['name' => 'admin.listings.flag', 'display_name' => 'Signaler les annonces pour examen', 'group' => 'listings', 'action' => 'flag'],
            ['name' => 'admin.listings.remove', 'display_name' => 'Retirer les annonces immobilières', 'group' => 'listings', 'action' => 'remove'],
            ['name' => 'admin.listings.reinstate', 'display_name' => 'Rétablir les annonces retirées', 'group' => 'listings', 'action' => 'reinstate'],
            ['name' => 'admin.listings.history.view', 'display_name' => 'Consulter l’historique de modération des annonces', 'group' => 'listings', 'action' => 'history_view'],
            ['name' => 'admin.listings.reports.view', 'display_name' => 'Consulter les signalements d’annonces', 'group' => 'listings', 'action' => 'reports_view'],
            ['name' => 'admin.listings.reports.manage', 'display_name' => 'Traiter les signalements d’annonces', 'group' => 'listings', 'action' => 'reports_manage'],
            ['name' => 'admin.visits.view', 'display_name' => 'Consulter les visites immobilières', 'group' => 'visits', 'action' => 'read'],
            ['name' => 'admin.visits.view_details', 'display_name' => 'Consulter les détails des visites', 'group' => 'visits', 'action' => 'view_details'],
            ['name' => 'admin.visits.view_history', 'display_name' => 'Consulter l’historique des visites', 'group' => 'visits', 'action' => 'view_history'],
            ['name' => 'admin.visits.view_sensitive_details', 'display_name' => 'Consulter les coordonnées liées aux visites', 'group' => 'visits', 'action' => 'view_sensitive_details'],
            ['name' => 'admin.visit_disputes.view', 'display_name' => 'Consulter les contestations de visites', 'group' => 'visit_disputes', 'action' => 'read'],
            ['name' => 'admin.visit_disputes.open', 'display_name' => 'Ouvrir une contestation de visite', 'group' => 'visit_disputes', 'action' => 'open'],
            ['name' => 'admin.visit_disputes.assign', 'display_name' => 'Affecter une contestation de visite', 'group' => 'visit_disputes', 'action' => 'assign'],
            ['name' => 'admin.visit_disputes.request_information', 'display_name' => 'Demander des explications sur une contestation', 'group' => 'visit_disputes', 'action' => 'request_information'],
            ['name' => 'admin.visit_disputes.view_evidence', 'display_name' => 'Consulter les preuves des contestations', 'group' => 'visit_disputes', 'action' => 'view_evidence'],
            ['name' => 'admin.visit_disputes.resolve', 'display_name' => 'Résoudre les contestations de visites', 'group' => 'visit_disputes', 'action' => 'resolve'],
            ['name' => 'admin.visit_disputes.escalate', 'display_name' => 'Escalader les contestations de visites', 'group' => 'visit_disputes', 'action' => 'escalate'],
            ['name' => 'admin.listing_reviews.view', 'display_name' => 'Consulter les avis immobiliers', 'group' => 'listing_reviews', 'action' => 'view'],
            ['name' => 'admin.listing_reviews.view_details', 'display_name' => 'Consulter les détails des avis', 'group' => 'listing_reviews', 'action' => 'view_details'],
            ['name' => 'admin.listing_reviews.view_reports', 'display_name' => 'Consulter les signalements d’avis', 'group' => 'listing_reviews', 'action' => 'view_reports'],
            ['name' => 'admin.listing_reviews.view_history', 'display_name' => 'Consulter l’historique de modération des avis', 'group' => 'listing_reviews', 'action' => 'view_history'],
            ['name' => 'admin.listing_reviews.moderate', 'display_name' => 'Modérer les avis immobiliers', 'group' => 'listing_reviews', 'action' => 'moderate'],
            ['name' => 'admin.listing_reviews.hide', 'display_name' => 'Masquer les avis non conformes', 'group' => 'listing_reviews', 'action' => 'hide'],
            ['name' => 'admin.listing_reviews.restore', 'display_name' => 'Rétablir les avis masqués', 'group' => 'listing_reviews', 'action' => 'restore'],
            ['name' => 'admin.listing_reviews.view_sensitive_data', 'display_name' => 'Consulter les médias sensibles des avis', 'group' => 'listing_reviews', 'action' => 'view_sensitive_data'],
            ['name' => 'admin.notifications.view', 'display_name' => 'Consulter les notifications administratives', 'group' => 'notifications', 'action' => 'view'],
            ['name' => 'admin.notifications.campaigns.view', 'display_name' => 'Consulter les campagnes de notifications', 'group' => 'notifications', 'action' => 'view_campaigns'],
            ['name' => 'admin.notifications.campaigns.manage', 'display_name' => 'Gérer les campagnes de notifications', 'group' => 'notifications', 'action' => 'manage_campaigns'],
            ['name' => 'admin.notifications.campaigns.preview', 'display_name' => 'Prévisualiser les campagnes de notifications', 'group' => 'notifications', 'action' => 'preview_campaigns'],
            ['name' => 'admin.notifications.campaigns.view_recipients', 'display_name' => 'Consulter les destinataires des campagnes', 'group' => 'notifications', 'action' => 'view_recipients'],
            ['name' => 'admin.notifications.manage', 'display_name' => 'Gérer les notifications', 'group' => 'notifications', 'action' => 'manage'],
            ['name' => 'admin.notifications.broadcast', 'display_name' => 'Diffuser des notifications massives', 'group' => 'notifications', 'action' => 'broadcast'],
            ['name' => 'admin.banners.view', 'display_name' => 'Consulter les bannières', 'group' => 'banners', 'action' => 'read'],
            ['name' => 'admin.banners.manage', 'display_name' => 'Gérer les bannières', 'group' => 'banners', 'action' => 'manage'],
            ['name' => 'admin.catalog.view', 'display_name' => 'Consulter catégories et marques', 'group' => 'catalog', 'action' => 'read'],
            ['name' => 'admin.catalog.manage', 'display_name' => 'Gérer catégories et marques', 'group' => 'catalog', 'action' => 'manage'],
            ['name' => 'admin.orders.view', 'display_name' => 'Consulter les commandes marketplace', 'group' => 'orders', 'action' => 'read'],
            ['name' => 'admin.orders.manage', 'display_name' => 'Gérer les commandes marketplace', 'group' => 'orders', 'action' => 'manage'],
            ['name' => 'admin.stocks.view', 'display_name' => 'Consulter les stocks marketplace', 'group' => 'stocks', 'action' => 'read'],
            ['name' => 'admin.stocks.adjust', 'display_name' => 'Ajuster les stocks marketplace', 'group' => 'stocks', 'action' => 'adjust'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name']],
                $permission
            );
        }

        // 📊 Créer les rôles
        $roles = [
            [
                'name' => 'admin',
                'display_name' => 'Administrateur',
                'description' => 'Accès complet à toutes les fonctionnalités',
                'level' => 100,
                'is_system' => true,
            ],
            [
                'name' => 'admin_staff',
                'display_name' => 'Personnel administratif',
                'description' => 'Accès limité aux modules accordés par permission.',
                'level' => 80,
                'is_system' => true,
            ],
            [
                'name' => 'seller',
                'display_name' => 'Vendeur',
                'description' => 'Gère ses propres produits et commandes',
                'level' => 50,
                'is_system' => false,
            ],
            [
                'name' => 'delivery_driver',
                'display_name' => 'Livreur',
                'description' => 'Met à jour les livraisons qui lui sont affectées',
                'level' => 30,
                'is_system' => true,
            ],
            [
                'name' => 'client',
                'display_name' => 'Client',
                'description' => 'Achète des produits',
                'level' => 10,
                'is_system' => true,
            ],
            [
                'name' => 'tenant',
                'display_name' => 'Locataire',
                'description' => 'Recherche des logements et gère ses favoris',
                'level' => 20,
                'is_system' => true,
            ],
            [
                'name' => 'owner',
                'display_name' => 'Propriétaire',
                'description' => 'Publie et gère ses annonces immobilières',
                'level' => 50,
                'is_system' => true,
            ],
        ];

        foreach ($roles as $roleData) {
            $role = Role::updateOrCreate(
                ['name' => $roleData['name']],
                $roleData
            );

            // Attribuer les permissions selon le rôle
            if ($role->name === 'admin') {
                $role->givePermissionTo(Permission::all()->pluck('name')->toArray());
            } elseif ($role->name === 'seller') {
                $role->givePermissionTo([
                    'create-product', 'read-product', 'update-product',
                    'create-order', 'read-order', 'update-order',
                    'read-user',
                    'create-payment', 'read-payment',
                ]);
            } elseif ($role->name === 'client') {
                $role->givePermissionTo([
                    'read-listing',
                ]);
            } elseif ($role->name === 'tenant') {
                $role->givePermissionTo([
                    'read-listing',
                ]);
            } elseif ($role->name === 'owner') {
                $role->givePermissionTo([
                    'create-listing', 'read-listing', 'update-listing', 'delete-listing',
                ]);
            }
        }
    }
}