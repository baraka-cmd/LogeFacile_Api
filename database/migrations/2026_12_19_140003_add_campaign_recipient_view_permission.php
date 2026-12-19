<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    private const MARKER = 'Created by migration 2026_12_19_140003_add_campaign_recipient_view_permission.';

    private const PERMISSIONS = [
        'admin.notifications.view' => ['display_name' => 'Consulter les notifications administratives', 'action' => 'view'],
        'admin.notifications.campaigns.view' => ['display_name' => 'Consulter les campagnes de notifications', 'action' => 'view_campaigns'],
        'admin.notifications.campaigns.manage' => ['display_name' => 'Gérer les campagnes de notifications', 'action' => 'manage_campaigns'],
        'admin.notifications.campaigns.preview' => ['display_name' => 'Prévisualiser les campagnes de notifications', 'action' => 'preview_campaigns'],
        'admin.notifications.campaigns.view_recipients' => ['display_name' => 'Consulter les destinataires des campagnes', 'action' => 'view_recipients'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => $definition) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $name,
                'display_name' => $definition['display_name'],
                'description' => self::MARKER,
                'group' => 'notifications',
                'action' => $definition['action'],
                'is_active' => true,
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')
            ->whereIn('name', array_keys(self::PERMISSIONS))
            ->where('description', self::MARKER)
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
