<?php

namespace Tests\Feature;

use App\Models\Marketing\Banner;
use Database\Seeders\BannersSeeder;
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

    public function test_banner_seeder_deactivates_known_commercial_demo_campaigns(): void
    {
        $banner = Banner::create([
            'title' => "Soldes d'été",
            'position' => 'home_top',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/legacy-sale.webp',
        ]);

        (new BannersSeeder)->run();

        $this->assertDatabaseHas('banners', [
            'id' => $banner->id,
            'is_active' => false,
        ]);
    }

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

    public function test_public_banner_api_hides_legacy_commercial_targets_and_positions(): void
    {
        Banner::create([
            'title' => 'Commercial product banner',
            'position' => 'home_top',
            'target_type' => 'product',
            'target_id' => 42,
            'is_active' => true,
            'image' => 'banners/legacy-product.webp',
        ]);
        Banner::create([
            'title' => 'Commercial product page banner',
            'position' => 'product_page',
            'target_type' => 'none',
            'is_active' => true,
            'image' => 'banners/legacy-position.webp',
        ]);
        Banner::create([
            'title' => 'LogeFacile information',
            'position' => 'home_top',
            'target_type' => 'internal_route',
            'target_key' => 'listings',
            'is_active' => true,
            'image' => 'banners/logefacile.webp',
        ]);

        $this->getJson('/api/v1/banners')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'LogeFacile information');
    }

    public function test_public_banner_audience_is_resolved_from_the_authenticated_account_not_query_input(): void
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

        // An anonymous caller cannot reveal owner-only banners by changing a query parameter.
        $this->getJson('/api/v1/banners?audience=owner')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.audience', 'all');

        $ownerRole = Role::firstOrCreate([
            'name' => 'owner',
        ], [
            'display_name' => 'Propriétaire',
            'level' => 20,
            'is_active' => true,
            'is_system' => true,
        ]);
        $owner = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $owner->roles()->attach($ownerRole);
        $ownerToken = $owner->createToken('banner-audience-test')->plainTextToken;
        auth()->forgetGuards();

        // The requested audience is deliberately tenant; server identity remains authoritative.
        $this->withToken($ownerToken)->getJson('/api/v1/banners?audience=tenant')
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

        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], [
            'display_name' => 'Locataire',
            'level' => 10,
            'is_active' => true,
            'is_system' => true,
        ]);
        $tenant = User::factory()->create([
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $tenant->roles()->attach($tenantRole);
        Sanctum::actingAs($tenant);

        $this->getJson('/api/v1/banners?audience=tenant')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Visible today');
    }

    public function test_admin_banner_index_filters_audience_and_status_with_pagination(): void
    {
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'Administrateur',
            'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        Sanctum::actingAs($admin);

        foreach ([
            ['title' => 'Owner active one', 'audience' => 'owner', 'is_active' => true],
            ['title' => 'Owner active two', 'audience' => 'owner', 'is_active' => true],
            ['title' => 'Owner inactive', 'audience' => 'owner', 'is_active' => false],
            ['title' => 'Owner scheduled', 'audience' => 'owner', 'is_active' => true, 'start_date' => today()->addDay()],
            ['title' => 'Owner expired', 'audience' => 'owner', 'is_active' => true, 'end_date' => today()->subDay()],
            ['title' => 'Tenant active', 'audience' => 'tenant', 'is_active' => true],
        ] as $item) {
            Banner::create([
                ...$item,
                'position' => 'home_top',
                'target_type' => 'none',
                'image' => 'banners/'.str($item['title'])->slug().'.webp',
            ]);
        }

        $this->getJson('/api/v1/admin/banners?audience=owner&status=active&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('data.0.audience', 'owner')
            ->assertJsonPath('data.0.is_active', true);

        $this->getJson('/api/v1/admin/banners?audience=owner&status=scheduled')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Owner scheduled');

        $this->getJson('/api/v1/admin/banners?audience=owner&status=expired')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Owner expired');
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
            'alt_text' => 'Bannière présentant les annonces de logements disponibles',
            'position' => 'home_top',
            'target_type' => 'internal_route',
            'target_key' => 'listings',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 500),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.target.type', 'internal_route')
            ->assertJsonPath('data.target.key', 'listings')
            ->assertJsonPath('data.alt_text', 'Bannière présentant les annonces de logements disponibles');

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
            'alt_text' => 'Information de prévention destinée aux utilisateurs de LogeFacile',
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
            'alt_text' => 'Information de prévention destinée aux utilisateurs de LogeFacile',
            'position' => 'home_top',
            'target_type' => 'external_url',
            'external_url' => 'https://example.org/conseils',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('banner.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.target.external_url', 'https://example.org/conseils');
    }
}
