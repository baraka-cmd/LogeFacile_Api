<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserRoleStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_statistics_include_logefacile_owners_and_tenants_without_losing_admin_counts(): void
    {
        $this->attachUserToRole('admin');
        $this->attachUserToRole('owner');
        $this->attachUserToRole('owner');
        $this->attachUserToRole('tenant');
        $this->attachUserToRole('tenant');
        $this->attachUserToRole('tenant');

        $response = app(AdminUserController::class)->statsByRole();
        $statistics = $response->getData(true)['data'];

        $this->assertSame(1, $statistics['admin']);
        $this->assertSame(2, $statistics['owner']);
        $this->assertSame(3, $statistics['tenant']);
        $this->assertSame(0, $statistics['seller']);
        $this->assertSame(0, $statistics['client']);
    }

    private function attachUserToRole(string $roleName): void
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            [
                'display_name' => ucfirst($roleName),
                'is_active' => true,
                'is_system' => true,
            ],
        );

        $user = User::factory()->create();
        $user->roles()->attach($role);
    }
}
