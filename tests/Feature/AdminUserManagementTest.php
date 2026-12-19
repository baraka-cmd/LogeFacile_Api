<?php

namespace Tests\\Feature;

use App\\Models\\User;
use App\\Models\\User\\Role;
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
}
