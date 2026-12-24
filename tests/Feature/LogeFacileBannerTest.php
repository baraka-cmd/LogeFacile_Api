<?php

namespace Tests\Feature;

use App\Models\Marketing\Banner;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogeFacileBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_banner_index_excludes_future_expired_and_inactive_banners(): void
    {
        Banner::create([
            'title' => 'Visible',
            'position' => 'home_top',
            'target_type' => 'internal_route',
            'target_key' => 'listings',
            'is_active' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'image' => 'banners/test.webp',
        ]);
        Banner::create([
            'title' => 'Future',
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => true,
            'start_date' => now()->addDay(),
            'image' => 'banners/test.webp',
        ]);
        Banner::create([
            'title' => 'Inactive',
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => false,
            'image' => 'banners/test.webp',
        ]);

        $this->getJson('/api/v1/banners?position=home')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Visible')
            ->assertJsonPath('data.0.target.type', 'internal_route')
            ->assertJsonPath('data.0.target.key', 'listings');
    }

    public function test_public_banner_index_filters_by_audience_and_keeps_shared_banners(): void
    {
        foreach ([
            ['title' => 'Shared', 'audience' => 'all'],
            ['title' => 'Tenant only', 'audience' => 'tenant'],
            ['title' => 'Owner only', 'audience' => 'owner'],
        ] as $item) {
            Banner::create([
                ...$item,
                'position' => 'home_top',
                'target_type' => 'none',
                'is_active' => true,
                'image' => 'banners/test.webp',
            ]);
        }

        $this->getJson('/api/v1/banners?audience=tenant')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.audience', 'all')
            ->assertJsonPath('data.1.audience', 'tenant');

        $this->getJson('/api/v1/banners?audience=owner')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.audience', 'all')
            ->assertJsonPath('data.1.audience', 'owner');
    }

    public function test_public_banners_are_visible_through_their_end_date(): void
    {
        Banner::create([
            'title' => 'Visible today',
            'position' => 'home_top',
            'audience' => 'tenant',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/today.webp',
            'start_date' => today(),
            'end_date' => today(),
        ]);
        Banner::create([
            'title' => 'Expired yesterday',
            'position' => 'home_top',
            'audience' => 'tenant',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/expired.webp',
            'end_date' => today()->subDay(),
        ]);
        Banner::create([
            'title' => 'Starts tomorrow',
            'position' => 'home_top',
            'audience' => 'tenant',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/future.webp',
            'start_date' => today()->addDay(),
        ]);

        $this->getJson('/api/v1/banners?audience=tenant')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Visible today');
    }

    public function test_admin_can_create_banner_with_secure_destination_and_image(): void
    {
        Storage::fake('public');

        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        $this->post('/api/v1/admin/banners', [
            'title' => 'Trouver un logement',
            'subtitle' => 'Explorez les annonces',
            'position' => 'home_top',
            'target_type' => 'internal_route',
            'target_key' => 'listings',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 500),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.target.type', 'internal_route')
            ->assertJsonPath('data.target.key', 'listings');

        $banner = Banner::firstOrFail();
        Storage::disk('public')->assertExists($banner->image);
    }

    public function test_admin_can_update_banner_fields_without_replacing_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/original.jpg', 'image');

        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        $banner = Banner::create([
            'title' => 'Ancien titre',
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/original.jpg',
        ]);

        $this->post('/api/v1/admin/banners/'.$banner->id, [
            '_method' => 'PUT',
            'title' => 'Nouveau titre',
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => '1',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Nouveau titre');

        $this->assertDatabaseHas('banners', [
            'id' => $banner->id,
            'title' => 'Nouveau titre',
            'image' => 'banners/original.jpg',
        ]);
        Storage::disk('public')->assertExists('banners/original.jpg');
    }

    public function test_external_banner_requires_a_valid_https_url(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        foreach (['http://unsafe.example', 'https:', 'https:///missing-host'] as $url) {
            $this->post('/api/v1/admin/banners', [
                'title' => 'Conseils',
                'position' => 'home_top',
                'target_type' => 'external_url',
                'external_url' => $url,
                'is_active' => '1',
                'image' => UploadedFile::fake()->image('banner.jpg'),
            ], ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('external_url');
        }

        $this->post('/api/v1/admin/banners', [
            'title' => 'Conseils',
            'position' => 'home_top',
            'target_type' => 'external_url',
            'external_url' => 'https://example.org/conseils',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('banner.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.target.external_url', 'https://example.org/conseils');
    }

    public function test_admin_and_public_banner_resources_return_image_urls(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/banner-visible.webp', 'image-content');

        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);

        Banner::create([
            'title' => 'Bannière visible',
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/banner-visible.webp',
        ]);

        $expectedUrl = Storage::disk('public')->url('banners/banner-visible.webp');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/banners')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Bannière visible')
            ->assertJsonPath('data.0.image_url', $expectedUrl)
            ->assertJsonPath('data.0.image', $expectedUrl);

        auth()->forgetGuards();
        $this->getJson('/api/v1/banners?position=home')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Bannière visible')
            ->assertJsonPath('data.0.image_url', $expectedUrl)
            ->assertJsonPath('data.0.image', $expectedUrl);
    }


}
