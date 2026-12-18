<?php

namespace Tests\Feature;

use App\Models\Seller\SellerKycDocument;
use App\Models\Seller\SellerKycSubmission;
use App\Models\Seller\SellerProfile;
use App\Models\Catalog\Brand;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(
            ['name' => 'client'],
            ['display_name' => 'Client', 'is_active' => true]
        );
        Role::firstOrCreate(
            ['name' => 'tenant'],
            ['display_name' => 'Locataire', 'is_active' => true]
        );
        Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'Proprietaire', 'is_active' => true]
        );
        $sellerRole = Role::firstOrCreate(
            ['name' => 'seller'],
            ['display_name' => 'Vendeur', 'is_active' => true]
        );
        $sellerRole->forceFill(['is_active' => true])->save();
    }

    public function test_client_registration_still_returns_the_authentication_contract(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Client ShopPro',
            'email' => 'client@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'phone' => '+243900000000',
            'account_type' => 'tenant',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.roles.0.name', 'tenant')
            ->assertJsonStructure(['data' => ['user', 'token', 'refresh_token', 'expires_at']]);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertDatabaseCount('refresh_tokens', 1);
    }

    public function test_seller_registration_creates_the_account_shop_and_role_atomically(): void
    {
        $response = $this->postJson('/api/v1/auth/register/seller', $this->sellerPayload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.roles.0.name', 'seller')
            ->assertJsonPath('data.seller_profile.shop_category', 'phones_accessories')
            ->assertJsonPath('data.seller_profile.seller_type', 'individual')
            ->assertJsonPath('data.seller_profile.kyc_status', SellerProfile::KYC_PENDING)
            ->assertJsonStructure(['data' => ['user', 'seller_profile', 'token', 'refresh_token', 'expires_at']]);

        $this->assertDatabaseHas('seller_profiles', [
            'shop_name' => 'Boutique Test',
            'shop_category' => 'phones_accessories',
            'seller_type' => 'individual',
            'kyc_status' => SellerProfile::KYC_PENDING,
        ]);
        $this->assertNotNull(SellerProfile::firstOrFail()->terms_accepted_at);
        $this->assertNotNull(SellerProfile::firstOrFail()->seller_terms_accepted_at);
        $this->getJson('/api/v1/stores')
            ->assertOk()
            ->assertJsonMissing(['shop_slug' => 'boutique-test']);

        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        Sanctum::actingAs($seller);

        $this->getJson('/api/v1/seller/dashboard')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/seller/products')
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_identity_documents_are_sent_to_the_existing_private_kyc_flow(): void
    {
        Storage::fake('local');
        $payload = $this->sellerPayload();
        $payload['id_type'] = 'cni';
        $payload['id_number'] = 'AB123456';
        $payload['id_document'] = UploadedFile::fake()->image('identity.png');

        $response = $this->post('/api/v1/auth/register/seller', $payload, [
            'Accept' => 'application/json',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.seller_profile.kyc_submission_status', SellerKycSubmission::STATUS_SUBMITTED)
            ->assertDontSee('AB123456');

        $submission = SellerKycSubmission::firstOrFail();
        $document = SellerKycDocument::where('submission_id', $submission->id)->firstOrFail();
        Storage::disk('local')->assertExists($document->document_path);

        $this->assertDatabaseHas('seller_kyc_submissions', [
            'seller_id' => $submission->seller_id,
            'status' => SellerKycSubmission::STATUS_SUBMITTED,
        ]);
    }

    public function test_invalid_seller_category_does_not_create_an_account(): void
    {
        $payload = $this->sellerPayload();
        $payload['shop_category'] = 'product_category_id';

        $this->postJson('/api/v1/auth/register/seller', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shop_category');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('seller_profiles', 0);
    }

    public function test_registration_failure_rolls_back_the_account_and_tokens(): void
    {
        Role::where('name', 'seller')->delete();

        $this->postJson('/api/v1/auth/register/seller', $this->sellerPayload())
            ->assertInternalServerError()
            ->assertJsonPath(
                'message',
                'Erreur lors de la création de la boutique. Veuillez réessayer.'
            )
            ->assertDontSee('ModelNotFoundException');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profiles', 0);
        $this->assertDatabaseCount('seller_profiles', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('refresh_tokens', 0);
    }

    public function test_repeated_registration_does_not_create_duplicate_accounts_or_shops(): void
    {
        $payload = $this->sellerPayload();

        $this->postJson('/api/v1/auth/register/seller', $payload)->assertCreated();
        $this->postJson('/api/v1/auth/register/seller', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('seller_profiles', 1);
    }

    public function test_profile_reports_shipped_order_count_from_order_items(): void
    {
        $seller = User::create([
            'name' => 'Vendeur Test',
            'email' => 'seller@example.com',
            'password' => 'Password123',
            'is_active' => true,
            'account_status' => 'active',
        ]);
        $sellerRole = Role::where('name', 'seller')->firstOrFail();
        $sellerRole->forceFill(['is_active' => true])->save();
        $seller->roles()->attach($sellerRole->id);
        SellerProfile::create([
            'user_id' => $seller->id,
            'shop_name' => 'Boutique Test',
            'shop_slug' => 'boutique-test',
            'kyc_status' => SellerProfile::KYC_PENDING,
        ]);

        $customer = User::create([
            'name' => 'Client Test',
            'email' => 'customer@example.com',
            'password' => 'Password123',
        ]);
        $category = Category::create(['name' => 'Test', 'slug' => 'test']);
        $brand = Brand::create(['name' => 'Test', 'slug' => 'test']);
        $firstProduct = Product::create([
            'name' => 'Product 1',
            'slug' => 'product-1',
            'price' => 100,
            'stock' => 1,
            'sku' => 'SKU-1',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'seller_id' => $seller->id,
        ]);
        $secondProduct = Product::create([
            'name' => 'Product 2',
            'slug' => 'product-2',
            'price' => 100,
            'stock' => 1,
            'sku' => 'SKU-2',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'seller_id' => $seller->id,
        ]);

        $firstOrder = Order::create([
            'order_number' => 'ORDER-1',
            'user_id' => $customer->id,
            'subtotal' => 200,
            'total' => 200,
            'status' => 'shipped',
            'payment_status' => 'paid',
            'currency' => 'FCFA',
        ]);
        $secondOrder = Order::create([
            'order_number' => 'ORDER-2',
            'user_id' => $customer->id,
            'subtotal' => 100,
            'total' => 100,
            'status' => 'shipped',
            'payment_status' => 'paid',
            'currency' => 'FCFA',
        ]);

        foreach ([
            [$firstOrder, $firstProduct, 'shipped'],
            [$firstOrder, $secondProduct, 'shipped'],
            [$secondOrder, $firstProduct, null],
        ] as [$order, $product, $sellerStatus]) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'seller_id' => $seller->id,
                'quantity' => 1,
                'unit_price' => 100,
                'total_price' => 100,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
                'item_status' => 'shipped',
                'seller_status' => $sellerStatus,
            ]);
        }

        Sanctum::actingAs($seller);

        $this->getJson('/api/v1/seller/profile')
            ->assertOk()
            ->assertJsonPath('data.shipped_orders_count', 2);

    }

    /**
     * @return array<string, mixed>
     */
    private function sellerPayload(): array
    {
        return [
            'account_type' => 'seller',
            'name' => 'Vendeur Test',
            'email' => 'seller@example.com',
            'phone' => '+243900000000',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'shop_name' => 'Boutique Test',
            'shop_category' => 'phones_accessories',
            'description' => 'Une boutique de test pour ShopPro.',
            'seller_type' => 'individual',
            'shop_phone' => '+243900000001',
            'shop_email' => 'shop@example.com',
            'country' => 'République démocratique du Congo',
            'city' => 'Goma',
            'address' => 'Centre-ville',
            'accept_terms' => true,
            'accept_seller_terms' => true,
        ];
    }
}
