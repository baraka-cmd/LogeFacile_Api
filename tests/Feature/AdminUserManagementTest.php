<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Role;
use App\Models\User\Permission;
use App\Models\Support\SupportTicket;
use App\Models\User\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_search_matches_name_email_phone_and_exact_identifier(): void
    {
        $admin = $this->createUser('admin');
        $this->attachRole($admin, 'admin');
        Sanctum::actingAs($admin);

        $owner = $this->createUser('owner');
        $this->attachRole($owner, 'owner');
        UserProfile::create([
            'user_id' => $owner->id,
            'first_name' => 'Jean',
            'last_name' => 'Kambale',
            'phone' => '+243990001111',
        ]);

        $tenant = $this->createUser('tenant');
        $this->attachRole($tenant, 'tenant');
        UserProfile::create([
            'user_id' => $tenant->id,
            'first_name' => 'Marie',
            'last_name' => 'Bahati',
            'phone' => '+243 990 002222',
        ]);

        $this->getJson('/api/v1/admin/users?search=Jean&profile_type=owner')
            ->assertOk()
            ->assertJsonPath('data.0.id', $owner->id)
            ->assertJsonPath('data.0.profile_type', 'owner');

        $this->getJson('/api/v1/admin/users?search=%2B243990002222&profile_type=tenant')
            ->assertOk()
            ->assertJsonPath('data.0.id', $tenant->id)
            ->assertJsonPath('data.0.profile_type', 'tenant');

        $this->getJson('/api/v1/admin/users?search='.$tenant->id.'&profile_type=tenant&status=active')
            ->assertOk()
            ->assertJsonPath('data.0.id', $tenant->id);

        $this->getJson('/api/v1/admin/users?search='.$tenant->id.'&profile_type=owner')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_user_listing_rejects_unknown_filters_and_sort_columns(): void
    {
        $admin = $this->createUser('admin');
        $this->attachRole($admin, 'admin');
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/users?profile_type=administrator')
            ->assertUnprocessable();

        $this->getJson('/api/v1/admin/users?sort_by=password')
            ->assertUnprocessable();

        $this->getJson('/api/v1/admin/users?per_page=500')
            ->assertUnprocessable();
    }

    private function createUser(string $prefix): User
    {
        return User::create([
            'name' => 'Test '.$prefix,
            'email' => uniqid($prefix.'-', true).'@logefacile.test',
            'password' => 'Password-test-123!',
            'is_active' => true,
            'account_status' => 'active',
        ]);
    }

    private function attachRole(User $user, string $name): void
    {
        $role = Role::firstOrCreate(
            ['name' => $name],
            [
                'display_name' => ucfirst($name),
                'level' => $name === 'admin' ? 100 : 20,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
    public function test_staff_with_profile_role_permission_replaces_only_the_business_profile(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'admin.users.manage_roles'],
            [
                'display_name' => 'Gérer les profils métier',
                'group' => 'users',
                'action' => 'manage_roles',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole->permissions()->syncWithoutDetaching([$permission->id]);

        $staff = $this->createUser('staff');
        $staff->roles()->syncWithoutDetaching([$staffRole->id]);
        Sanctum::actingAs($staff);

        $this->attachRole($this->createUser('tenant-role-seed'), 'tenant');
        $owner = $this->createUser('role-target');
        $this->attachRole($owner, 'owner');

        $this->putJson('/api/v1/admin/users/'.$owner->id.'/role', [
            'role' => 'tenant',
        ])->assertOk()
            ->assertJsonPath('data.profile_type', 'tenant');

        $this->assertDatabaseMissing('role_user', [
            'user_id' => $owner->id,
            'role_id' => Role::where('name', 'owner')->value('id'),
        ]);
        $this->assertDatabaseHas('role_user', [
            'user_id' => $owner->id,
            'role_id' => Role::where('name', 'tenant')->value('id'),
        ]);

        $this->putJson('/api/v1/admin/users/'.$owner->id.'/role', [
            'role' => 'admin',
        ])->assertUnprocessable();
    }

    public function test_suspend_and_restore_status_actions_are_audited_and_revoke_sessions(): void
    {
        $admin = $this->createUser('status-admin');
        $this->attachRole($admin, 'admin');
        Sanctum::actingAs($admin);

        $tenant = $this->createUser('status-tenant');
        $this->attachRole($tenant, 'tenant');
        $tenant->createToken('mobile-session');

        $this->postJson('/api/v1/admin/users/'.$tenant->id.'/suspend', [
            'reason' => 'Vérification administrative requise',
            'duration_days' => 7,
        ])->assertOk()
            ->assertJsonPath('data.account_status', 'suspended');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $tenant->id,
            'tokenable_type' => User::class,
        ]);
        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $admin->id,
            'action' => 'suspend_user',
            'target_id' => (string) $tenant->id,
            'is_successful' => true,
        ]);

        $this->postJson('/api/v1/admin/users/'.$tenant->id.'/unsuspend')
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');

        $this->assertDatabaseHas('admin_logs', [
            'user_id' => $admin->id,
            'action' => 'unsuspend_user',
            'target_id' => (string) $tenant->id,
            'is_successful' => true,
        ]);
    }

    public function test_account_creation_sends_a_password_setup_link_and_never_accepts_admin_roles(): void
    {
        Notification::fake();

        $admin = $this->createUser('creator');
        $this->attachRole($admin, 'admin');
        $this->attachRole($this->createUser('owner-role-seed'), 'owner');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/admin/users', [
            'name' => 'Nouveau Propriétaire',
            'email' => 'nouveau-proprietaire@logefacile.test',
            'role' => 'owner',
            'phone' => '+243990003333',
            'city' => 'Goma',
        ])->assertCreated()
            ->assertJsonPath('data.profile_type', 'owner')
            ->assertJsonPath('credential_setup', 'reset_link_sent');

        $created = User::where('email', 'nouveau-proprietaire@logefacile.test')->firstOrFail();
        $this->assertFalse(Hash::check('Password-test-123!', $created->password));
        $this->assertDatabaseHas('role_user', [
            'user_id' => $created->id,
            'role_id' => Role::where('name', 'owner')->value('id'),
        ]);
        Notification::assertSentTo($created, \Illuminate\Auth\Notifications\ResetPassword::class);

        $this->postJson('/api/v1/admin/users', [
            'name' => 'Administrateur interdit',
            'email' => 'admin-interdit@logefacile.test',
            'role' => 'admin',
        ])->assertUnprocessable();
    }

    public function test_generic_profile_update_cannot_change_status_role_or_password(): void
    {
        $admin = $this->createUser('profile-editor');
        $this->attachRole($admin, 'admin');
        Sanctum::actingAs($admin);

        $tenant = $this->createUser('protected-profile');
        $this->attachRole($tenant, 'tenant');
        $originalPassword = $tenant->password;

        $this->putJson('/api/v1/admin/users/'.$tenant->id, [
            'name' => 'Nom modifié',
            'account_status' => 'banned',
            'is_active' => false,
            'role' => 'admin',
            'password' => 'Injected-password-123!',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Nom modifié')
            ->assertJsonPath('data.account_status', 'active')
            ->assertJsonPath('data.profile_type', 'tenant');

        $tenant->refresh();
        $this->assertSame($originalPassword, $tenant->password);
        $this->assertTrue($tenant->is_active);
        $this->assertTrue($tenant->hasRole('tenant'));
        $this->assertFalse($tenant->hasRole('admin'));
    }

    public function test_account_history_is_only_returned_to_audit_authorized_administrator(): void
    {
        $admin = $this->createUser('history-admin');
        $this->attachRole($admin, 'admin');
        $tenant = $this->createUser('history-tenant');
        $this->attachRole($tenant, 'tenant');

        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/admin/users/'.$tenant->id, [
            'name' => 'Tenant historisé',
        ])->assertOk();

        $this->getJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk()
            ->assertJsonPath('data.activity.admin_history.0.action', 'update_user');

        $viewPermission = Permission::firstOrCreate(
            ['name' => 'admin.users.view'],
            [
                'display_name' => 'Consulter les comptes',
                'group' => 'users',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole->permissions()->sync([$viewPermission->id]);
        $staff = $this->createUser('history-reader');
        $staff->roles()->syncWithoutDetaching([$staffRole->id]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk()
            ->assertJsonMissingPath('data.activity.admin_history');
    }

    public function test_contact_fields_are_hidden_until_the_actor_has_contact_permission(): void
    {
        $view = Permission::firstOrCreate(
            ['name' => 'admin.users.view'],
            [
                'display_name' => 'Consulter les utilisateurs',
                'group' => 'users',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $contact = Permission::firstOrCreate(
            ['name' => 'admin.users.view_contact'],
            [
                'display_name' => 'Consulter les coordonnées',
                'group' => 'users',
                'action' => 'view_contact',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole->permissions()->sync([$view->id]);

        $staff = $this->createUser('contact-reader');
        $staff->roles()->syncWithoutDetaching([$staffRole->id]);
        $tenant = $this->createUser('contact-target');
        $this->attachRole($tenant, 'tenant');
        UserProfile::create([
            'user_id' => $tenant->id,
            'phone' => '+243990009999',
        ]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', null);

        $staffRole->permissions()->syncWithoutDetaching([$contact->id]);
        $this->getJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk()
            ->assertJsonPath('data.email', $tenant->email)
            ->assertJsonPath('data.phone', '+243990009999');
    }

    public function test_user_activity_is_permission_gated_and_server_paginated(): void
    {
        $view = Permission::firstOrCreate(
            ['name' => 'admin.users.view'],
            [
                'display_name' => 'Consulter les utilisateurs',
                'group' => 'users',
                'action' => 'read',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $activity = Permission::firstOrCreate(
            ['name' => 'admin.users.view_activity'],
            [
                'display_name' => 'Consulter l’activité métier',
                'group' => 'users',
                'action' => 'view_activity',
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole = Role::firstOrCreate(
            ['name' => 'admin_staff'],
            [
                'display_name' => 'Personnel administratif',
                'level' => 80,
                'is_active' => true,
                'is_system' => true,
            ]
        );
        $staffRole->permissions()->sync([$view->id]);

        $staff = $this->createUser('activity-reader');
        $staff->roles()->syncWithoutDetaching([$staffRole->id]);
        $tenant = $this->createUser('activity-tenant');
        $this->attachRole($tenant, 'tenant');

        SupportTicket::create([
            'user_id' => $tenant->id,
            'subject' => 'Première demande',
            'description' => 'Demande de support de test.',
            'category' => 'other',
            'priority' => 'medium',
            'status' => 'open',
        ]);
        SupportTicket::create([
            'user_id' => $tenant->id,
            'subject' => 'Deuxième demande',
            'description' => 'Autre demande de support de test.',
            'category' => 'other',
            'priority' => 'low',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/admin/users/'.$tenant->id.'/activity?section=support')
            ->assertForbidden();

        $staffRole->permissions()->syncWithoutDetaching([$activity->id]);
        $this->getJson('/api/v1/admin/users/'.$tenant->id.'/activity?section=support&per_page=1&page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.has_more', true);

        $this->getJson('/api/v1/admin/users/'.$tenant->id.'/activity?section=support&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.current_page', 2);

        $this->getJson('/api/v1/admin/users/'.$tenant->id.'/activity?section=orders')
            ->assertUnprocessable();
    }

    public function test_last_operational_admin_guard_refuses_to_remove_the_only_remaining_admin(): void
    {
        $firstAdmin = $this->createUser('last-admin-a');
        $secondAdmin = $this->createUser('last-admin-b');
        $this->attachRole($firstAdmin, 'admin');
        $this->attachRole($secondAdmin, 'admin');

        $secondAdmin->forceFill([
            'is_active' => false,
            'account_status' => 'deactivated',
        ])->save();

        $controller = app(\App\Http\Controllers\Api\Admin\AdminUserController::class);
        $reflection = new \ReflectionClass($controller);
        $lockAdmins = $reflection->getMethod('lockOperationalAdmins');
        $assertRemaining = $reflection->getMethod('assertAdminRemainsOperational');
        $lockAdmins->setAccessible(true);
        $assertRemaining->setAccessible(true);

        try {
            DB::transaction(function () use ($controller, $lockAdmins, $assertRemaining, $firstAdmin): void {
                $operationalIds = $lockAdmins->invoke($controller);
                $this->assertSame([$firstAdmin->id], $operationalIds->all());
                $assertRemaining->invoke($controller, $firstAdmin, $operationalIds);
            });
            $this->fail('La dernière désactivation administrative aurait dû être refusée.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertTrue($firstAdmin->fresh()->is_active);
        $this->assertFalse($secondAdmin->fresh()->is_active);
    }



    public function test_expired_timed_suspension_is_restored_by_the_server_side_status_check(): void
    {
        $tenant = $this->createUser('expired-suspension');
        $this->attachRole($tenant, 'tenant');
        $tenant->forceFill([
            'is_active' => false,
            'account_status' => 'suspended',
            'suspension_reason' => 'Suspension temporaire de test.',
            'suspension_ends_at' => now()->subMinute(),
        ])->save();

        $tenant->refresh()->restoreExpiredSuspension();

        $this->assertTrue($tenant->fresh()->is_active);
        $this->assertSame('active', $tenant->fresh()->account_status);
        $this->assertNull($tenant->fresh()->suspension_ends_at);
        $this->assertNull($tenant->fresh()->suspension_reason);
    }

    public function test_ban_and_unban_are_distinct_from_suspension(): void
    {
        $admin = $this->createUser('ban-admin');
        $this->attachRole($admin, 'admin');
        $tenant = $this->createUser('ban-target');
        $this->attachRole($tenant, 'tenant');
        $tenant->createToken('ban-test-token');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/users/'.$tenant->id.'/ban', [
            'reason' => 'Décision administrative de test.',
        ])->assertOk()
            ->assertJsonPath('data.account_status', 'banned');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $tenant->id,
            'name' => 'ban-test-token',
        ]);

        $this->postJson('/api/v1/admin/users/'.$tenant->id.'/unban')
            ->assertOk()
            ->assertJsonPath('data.account_status', 'active');
    }

    public function test_soft_deleted_account_is_restored_as_deactivated_not_reactivated(): void
    {
        $admin = $this->createUser('restore-admin');
        $this->attachRole($admin, 'admin');
        $tenant = $this->createUser('restore-target');
        $this->attachRole($tenant, 'tenant');

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $tenant->id]);
        $this->getJson('/api/v1/admin/users?status=deleted')
            ->assertOk()
            ->assertJsonPath('data.0.id', $tenant->id)
            ->assertJsonPath('data.0.account_status', 'deleted');
        $this->getJson('/api/v1/admin/users/'.$tenant->id)
            ->assertOk()
            ->assertJsonPath('data.account_status', 'deleted');

        $this->postJson('/api/v1/admin/users/'.$tenant->id.'/restore')
            ->assertOk()
            ->assertJsonPath('data.account_status', 'deactivated');

        $restored = User::query()->findOrFail($tenant->id);
        $this->assertFalse($restored->is_active);
        $this->assertSame('deactivated', $restored->account_status);
    }

}
