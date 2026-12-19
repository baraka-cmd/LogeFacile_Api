<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'admin.notifications.campaigns.view_recipients'],
            [
                'display_name' => 'Consulter les destinataires des campagnes',
                'description' => 'Accéder aux informations limitées des destinataires d’une campagne.',
                'group' => 'notifications',
                'action' => 'view_recipients',
                'is_active' => true,
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        $id = DB::table('permissions')
            ->where('name', 'admin.notifications.campaigns.view_recipients')
            ->value('id');
        if ($id) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
