<?php

namespace Tests\\Feature;

use App\\Models\\User;
use App\\Models\\User\\Role;
use App\\Models\\User\\Permission;
use App\\Models\\User\\UserProfile;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Laravel\\Sanctum\\Sanctum;
use Tests\\TestCase;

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
            'phone' => '+243990002222',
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

}
