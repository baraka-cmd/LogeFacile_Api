<?php

namespace Tests\Feature;

use App\Models\Admin\AdminLog;
use App\Models\Support\SupportTicket;
use App\Models\Support\TicketMessage;
use App\Models\User;
use App\Models\User\Permission;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSupportInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $tenant;
    private SupportTicket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $baseRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            ['display_name' => 'Personnel administratif', 'is_active' => true, 'level' => 80, 'is_system' => true],
        );
        $agentRole = Role::firstOrCreate(
            ['name' => 'admin_custom_support_agent'],
            ['display_name' => 'Agent support', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $permissionIds = Permission::query()
            ->whereIn('name', ['admin.support.view', 'admin.support.reply', 'admin.support.manage', 'admin.support.assign', 'admin.support.change_priority'])
            ->pluck('id');
        $agentRole->permissions()->sync($permissionIds);

        $this->staff = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $this->staff->roles()->attach([$baseRole->id, $agentRole->id]);

        $tenantRole = Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire', 'is_active' => true],
        );
        $this->tenant = User::factory()->create(['is_active' => true]);
        $this->tenant->roles()->attach($tenantRole);

        $this->ticket = SupportTicket::create([
            'user_id' => $this->tenant->id,
            'subject' => 'Problème pendant une visite',
            'description' => 'Le propriétaire ne s’est pas présenté au rendez-vous.',
            'category' => 'visit_problem',
            'status' => 'open',
            'priority' => 'urgent',
        ]);

        Storage::fake('local');
    }

    public function test_support_agent_can_filter_urgent_tickets_and_open_private_conversation(): void
    {
        TicketMessage::create([
            'ticket_id' => $this->ticket->id,
            'user_id' => $this->tenant->id,
            'message' => 'Je signale un problème de visite.',
            'sender_type' => 'user',
            'is_read' => false,
        ]);

        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/support/tickets?urgent_only=1')
            ->assertOk()
            ->assertJsonPath('data.0.ticket_number', $this->ticket->ticket_number)
            ->assertJsonPath('data.0.unread_user_messages_count', 1)
            ->assertJsonPath('data.0.priority', 'urgent');

        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertOk()
            ->assertJsonPath('data.messages.0.sender_type', 'user')
            ->assertJsonPath('data.messages.0.is_read', true);

        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $this->ticket->id,
            'sender_type' => 'user',
            'is_read' => true,
        ]);
    }

    public function test_support_agent_can_reply_and_requester_reply_reopens_the_work_queue(): void
    {
        Sanctum::actingAs($this->staff);

        $response = $this->postJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/messages', [
            'message' => 'Nous avons bien reçu votre signalement et nous allons vérifier.',
        ])->assertCreated()
            ->assertJsonPath('data.sender_type', 'admin');

        $this->assertDatabaseHas('support_tickets', [
            'id' => $this->ticket->id,
            'status' => 'waiting_user',
        ]);

        Sanctum::actingAs($this->tenant);
        $this->postJson('/api/v1/support/tickets/'.$this->ticket->id.'/messages', [
            'message' => 'Merci, voici une précision sur le rendez-vous.',
        ])->assertCreated();

        $this->assertDatabaseHas('support_tickets', [
            'id' => $this->ticket->id,
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseHas('ticket_messages', [
            'id' => $response->json('data.id'),
            'sender_type' => 'admin',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'target_type' => 'support_ticket',
            'target_id' => $this->ticket->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->staff->id,
            'target_type' => 'support_ticket',
            'target_id' => $this->ticket->id,
        ]);
    }

    public function test_support_agent_can_resolve_and_reopen_ticket_with_audit_log(): void
    {
        Sanctum::actingAs($this->staff);

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'resolved',
            'note' => 'Le dossier a été traité.',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'reopened',
            'note' => 'Le demandeur a apporté de nouveaux éléments.',
        ])->assertOk()->assertJsonPath('data.status', 'reopened');

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $this->staff->id,
            'action' => 'change_support_ticket_status',
            'module' => 'support',
            'target_type' => SupportTicket::class,
            'target_id' => $this->ticket->id,
        ]);
    }

    public function test_closed_ticket_cannot_be_resolved_without_reopening_first(): void
    {
        $this->ticket->update(['status' => 'closed']);
        Sanctum::actingAs($this->staff);

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'resolved',
        ])->assertStatus(409);
    }

    public function test_support_attachment_is_available_only_through_admin_permission(): void
    {
        $path = 'support/tickets/private-proof.jpg';
        Storage::disk('local')->put($path, 'private attachment');
        $this->ticket->update(['attachment' => $path]);

        Sanctum::actingAs($this->staff);
        $this->get('/api/v1/admin/support/tickets/'.$this->ticket->id.'/attachment')
            ->assertOk();

        $ordinary = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($ordinary);
        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertForbidden();
    }

    public function test_permission_without_admin_staff_role_does_not_open_support_inbox(): void
    {
        $agentRole = Role::query()->where('name', 'admin_custom_support_agent')->firstOrFail();
        $ordinary = User::factory()->create(['is_active' => true]);
        $ordinary->roles()->attach($agentRole);
        Sanctum::actingAs($ordinary);

        $this->getJson('/api/v1/admin/support/tickets')->assertForbidden();
    }

    public function test_agent_can_assign_ticket_and_change_priority(): void
    {
        $baseRole = Role::query()->where('name', 'admin_staff')->firstOrFail();
        $agentRole = Role::query()->where('name', 'admin_custom_support_agent')->firstOrFail();
        $secondAgent = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $secondAgent->roles()->attach([$baseRole->id, $agentRole->id]);

        Sanctum::actingAs($this->staff);

        $this->postJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/assign', [
            'assigned_to' => $secondAgent->id,
        ])->assertOk()
            ->assertJsonPath('data.assigned_agent.id', $secondAgent->id)
            ->assertJsonPath('data.status', 'in_progress');

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/priority', [
            'priority' => 'high',
            'reason' => 'Le rendez-vous doit être vérifié rapidement.',
        ])->assertOk()->assertJsonPath('data.priority', 'high');

        $this->assertDatabaseHas('support_tickets', [
            'id' => $this->ticket->id,
            'assigned_to' => $secondAgent->id,
            'priority' => 'high',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'target_type' => 'support_ticket',
            'target_id' => $this->ticket->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $secondAgent->id,
            'target_type' => 'support_ticket',
            'target_id' => $this->ticket->id,
        ]);
        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $this->staff->id,
            'action' => 'assign_support_ticket',
            'module' => 'support',
        ]);
    }

    public function test_urgent_filter_includes_urgent_tickets_even_when_closed(): void
    {
        $closedUrgent = SupportTicket::create([
            'user_id' => $this->tenant->id,
            'subject' => 'Signalement urgent clôturé',
            'description' => 'Un dossier urgent déjà traité.',
            'category' => 'fraud_suspicion',
            'status' => 'closed',
            'priority' => 'urgent',
        ]);

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/admin/support/tickets?urgent_only=1')
            ->assertOk()
            ->assertJsonFragment(['id' => $closedUrgent->id]);
    }

    public function test_sensitive_requester_contact_is_not_exposed_without_specific_permission(): void
    {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertOk()
            ->assertJsonPath('data.user.email', null)
            ->assertJsonPath('data.user.phone', null);
    }

    public function test_reopening_requires_a_reason_and_status_transitions_are_checked(): void
    {
        $this->ticket->update(['status' => 'closed']);
        Sanctum::actingAs($this->staff);

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'reopened',
        ])->assertUnprocessable();

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'reopened',
            'note' => 'Le demandeur apporte de nouvelles preuves.',
        ])->assertOk()->assertJsonPath('data.status', 'reopened');
    }

    public function test_agent_without_reply_permission_cannot_send_a_support_message(): void
    {
        $baseRole = Role::query()->where('name', 'admin_staff')->firstOrFail();
        $readerRole = Role::firstOrCreate(
            ['name' => 'admin_support_reader'],
            ['display_name' => 'Lecteur support', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $readerRole->permissions()->sync(
            Permission::query()->where('name', 'admin.support.view')->pluck('id'),
        );
        $reader = User::factory()->create(['is_active' => true]);
        $reader->roles()->attach([$baseRole->id, $readerRole->id]);

        Sanctum::actingAs($reader);
        $this->postJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/messages', [
            'message' => 'Cette réponse ne doit pas être autorisée.',
        ])->assertForbidden();
    }

    public function test_assignment_rejects_an_ordinary_user_even_when_the_id_exists(): void
    {
        $ordinary = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/assign', [
            'assigned_to' => $ordinary->id,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('support_tickets', [
            'id' => $this->ticket->id,
            'assigned_to' => $ordinary->id,
        ]);
    }

    public function test_fraud_ticket_cannot_be_downgraded_from_urgent_priority(): void
    {
        $fraudTicket = SupportTicket::create([
            'user_id' => $this->tenant->id,
            'subject' => 'Signalement de fraude',
            'description' => 'Une annonce semble frauduleuse.',
            'category' => 'fraud_suspicion',
            'status' => 'open',
            'priority' => 'urgent',
        ]);

        Sanctum::actingAs($this->staff);
        $this->patchJson('/api/v1/admin/support/tickets/'.$fraudTicket->id.'/priority', [
            'priority' => 'high',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('support_tickets', [
            'id' => $fraudTicket->id,
            'priority' => 'urgent',
        ]);
    }

    public function test_ticket_history_is_returned_from_audited_actions(): void
    {
        Sanctum::actingAs($this->staff);
        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'in_progress',
        ])->assertOk();

        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertOk()
            ->assertJsonFragment(['action' => 'change_support_ticket_status']);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->tenant->id,
            'target_type' => 'support_ticket',
            'target_id' => $this->ticket->id,
        ]);
    }

    public function test_sensitive_contact_requires_the_dedicated_permission_and_is_audited(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.support.view_sensitive_data'],
            [
                'display_name' => 'Consulter les coordonnées sensibles des demandeurs',
                'group' => 'support',
                'action' => 'view_sensitive',
                'is_active' => true,
                'is_system' => true,
            ],
        );
        $agentRole = Role::query()->where('name', 'admin_custom_support_agent')->firstOrFail();
        $agentRole->permissions()->syncWithoutDetaching([$permission->id]);

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertOk()
            ->assertJsonPath('data.user.email', $this->tenant->email);

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $this->staff->id,
            'action' => 'view_sensitive_support_ticket_data',
            'target_type' => SupportTicket::class,
            'target_id' => $this->ticket->id,
        ]);
    }

    public function test_private_attachments_require_permission_and_downloads_are_audited(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('support/private-proof.png', 'private-proof');
        $this->ticket->update(['attachment' => 'support/private-proof.png']);

        $baseRole = Role::query()->where('name', 'admin_staff')->firstOrFail();
        $readerRole = Role::firstOrCreate(
            ['name' => 'admin_support_attachment_reader'],
            ['display_name' => 'Lecteur support sans pièces jointes', 'is_active' => true, 'level' => 80, 'is_system' => false],
        );
        $readerRole->permissions()->sync(
            Permission::query()->where('name', 'admin.support.view')->pluck('id'),
        );
        $reader = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $reader->roles()->attach([$baseRole->id, $readerRole->id]);

        Sanctum::actingAs($reader);
        $this->get('/api/v1/admin/support/tickets/'.$this->ticket->id.'/attachment')
            ->assertForbidden();

        $attachmentPermission = Permission::query()->where('name', 'admin.support.view_attachments')->firstOrFail();
        $readerRole->permissions()->syncWithoutDetaching([$attachmentPermission->id]);

        $this->get('/api/v1/admin/support/tickets/'.$this->ticket->id.'/attachment')
            ->assertOk();

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $reader->id,
            'action' => 'view_support_ticket_attachment',
            'target_type' => SupportTicket::class,
            'target_id' => $this->ticket->id,
        ]);
    }

    public function test_sensitive_contact_fields_are_hidden_without_the_dedicated_permission(): void
    {
        Sanctum::actingAs($this->staff);

        $this->getJson('/api/v1/admin/support/tickets/'.$this->ticket->id)
            ->assertOk()
            ->assertJsonPath('data.user.email', null)
            ->assertJsonPath('data.user.phone', null);
    }

    public function test_administrative_closure_requires_a_resolved_ticket(): void
    {
        Sanctum::actingAs($this->staff);

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'closed',
        ])->assertStatus(409);

        $this->ticket->update(['status' => 'pending']);
        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'closed',
        ])->assertStatus(409);

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'resolved',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'closed',
        ])->assertOk();

        $this->assertDatabaseHas('support_tickets', [
            'id' => $this->ticket->id,
            'status' => 'closed',
        ]);
    }

    public function test_status_permissions_are_scoped_to_each_transition(): void
    {
        $permissionNames = ['admin.support.view', 'admin.support.change_status'];
        foreach ($permissionNames as $name) {
            Permission::firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => $name,
                    'group' => 'support',
                    'action' => 'test',
                    'is_active' => true,
                    'is_system' => true,
                ],
            );
        }
        $role = Role::firstOrCreate(
            ['name' => 'admin_support_status_limited'],
            ['display_name' => 'Agent statut limité', 'is_active' => true, 'level' => 80],
        );
        $role->permissions()->sync(Permission::query()->whereIn('name', $permissionNames)->pluck('id'));
        $limitedAgent = User::factory()->create(['is_active' => true, 'account_status' => 'active']);
        $baseRole = Role::query()->where('name', 'admin_staff')->firstOrFail();
        $limitedAgent->roles()->attach([$baseRole->id, $role->id]);

        Sanctum::actingAs($limitedAgent);
        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'in_progress',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/support/tickets/'.$this->ticket->id.'/status', [
            'status' => 'resolved',
        ])->assertForbidden();

        $this->assertDatabaseHas('support_tickets', [
            'id' => $this->ticket->id,
            'status' => 'in_progress',
        ]);
    }
}
