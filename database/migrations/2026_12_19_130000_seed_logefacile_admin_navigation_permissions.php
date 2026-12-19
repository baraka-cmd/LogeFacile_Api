<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['admin.dashboard.view', 'Consulter le tableau de bord LogeFacile', 'dashboard', 'read'],
        ['admin.owners.view', 'Consulter les propriétaires', 'owners', 'read'],
        ['admin.visits.view', 'Consulter les visites', 'visits', 'read'],
        ['admin.reviews.view', 'Consulter les avis immobiliers et signalements', 'reviews', 'read'],
        ['admin.reviews.moderate', 'Traiter les signalements d’avis immobiliers', 'reviews', 'moderate'],
        ['admin.support.view', 'Consulter la boîte de réception du support', 'support', 'read'],
        ['admin.support.reply', 'Répondre aux tickets de support', 'support', 'reply'],
        ['admin.support.manage', 'Gérer le statut des tickets de support', 'support', 'manage'],
        ['admin.notifications.view', 'Consulter les notifications', 'notifications', 'read'],
        ['admin.notifications.campaigns.view', 'Consulter les campagnes de notification', 'notifications', 'campaigns_read'],
        ['admin.notifications.campaigns.manage', 'Gérer les campagnes de notification', 'notifications', 'campaigns_manage'],
        ['admin.content.view', 'Consulter les contenus de la plateforme', 'content', 'read'],
        ['admin.listings.moderate', 'Modérer les annonces immobilières', 'listings', 'moderate'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::PERMISSIONS as [$name, $displayName, $group, $action]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'display_name' => $displayName,
                    'description' => null,
                    'group' => $group,
                    'action' => $action,
                    'is_active' => true,
                    'is_system' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        $names = array_column(self::PERMISSIONS, 0);
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('name', $names)->delete();
    }
};
