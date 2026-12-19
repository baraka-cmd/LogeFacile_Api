<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['admin.visits.view', 'Consulter les visites immobilières', 'visits', 'read'],
        ['admin.visits.view_details', 'Consulter les détails des visites', 'visits', 'view_details'],
        ['admin.visits.view_history', 'Consulter l’historique des visites', 'visits', 'view_history'],
        ['admin.visits.view_sensitive_details', 'Consulter les coordonnées liées aux visites', 'visits', 'view_sensitive_details'],
        ['admin.visit_disputes.view', 'Consulter les contestations de visites', 'visit_disputes', 'read'],
        ['admin.visit_disputes.open', 'Ouvrir une contestation de visite', 'visit_disputes', 'open'],
        ['admin.visit_disputes.assign', 'Affecter une contestation de visite', 'visit_disputes', 'assign'],
        ['admin.visit_disputes.request_information', 'Demander des explications sur une contestation', 'visit_disputes', 'request_information'],
        ['admin.visit_disputes.view_evidence', 'Consulter les preuves des contestations', 'visit_disputes', 'view_evidence'],
        ['admin.visit_disputes.resolve', 'Résoudre les contestations de visites', 'visit_disputes', 'resolve'],
        ['admin.visit_disputes.escalate', 'Escalader les contestations de visites', 'visit_disputes', 'escalate'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::PERMISSIONS as [$name, $label, $group, $action]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'display_name' => $label,
                    'description' => null,
                    'group' => $group,
                    'action' => $action,
                    'is_active' => true,
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        $names = array_values(array_filter(
            array_column(self::PERMISSIONS, 0),
            fn (string $name): bool => str_starts_with($name, 'admin.visit_disputes.'),
        ));
        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('name', $names)->delete();
    }
};