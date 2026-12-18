<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\User\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Auth\Notifications\VerifyEmail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogeFacileAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['tenant', 'owner'] as $roleName) {
            Role::create([
                'name' => $roleName,
                'display_name' => $roleName === 'tenant' ? 'Locataire' : 'Propriétaire',
                'is_active' => true,
                'is_system' => true,
            ]);
        }
    }

    public function test_tenant_can_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Jean Locataire',
            'email' => 'JEAN@example.com',
            'phone' => '+243900000001',
            'password' => 'MotDePasse9!',
            'password_confirmation' => 'MotDePasse9!',
            'account_type' => 'tenant',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.roles.0.name', 'tenant');

        $this->assertDatabaseHas('users', ['email' => 'jean@example.com']);
        $this->assertDatabaseHas('role_user', [
            'user_id' => User::where('email', 'jean@example.com')->value('id'),
            'role_id' => Role::where('name', 'tenant')->value('id'),
        ]);
    }

    public function test_owner_can_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Marie Proprietaire',
            'email' => 'marie@example.com',
            'password' => 'MotDePasse9!',
            'password_confirmation' => 'MotDePasse9!',
            'account_type' => 'owner',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.roles.0.name', 'owner');
    }

    public function test_public_registration_rejects_invalid_account_type(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Administrateur',
            'email' => 'admin-logefacile@example.com',
            'password' => 'MotDePasse9!',
            'password_confirmation' => 'MotDePasse9!',
            'account_type' => 'admin',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type']);

        $this->assertDatabaseMissing('users', ['email' => 'admin-logefacile@example.com']);
    }

    public function test_authenticated_user_can_update_only_his_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'current@example.com',
        ]);
        $user->profile()->create(['phone' => '+243900000000']);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/profile', [
            'name' => 'Jean Modifie',
            'phone' => '+243900000002',
            'first_name' => 'Jean',
            'last_name' => 'Modifie',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Jean Modifie')
            ->assertJsonPath('data.profile.phone', '+243900000002');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Jean Modifie',
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'phone' => '+243900000002',
            'first_name' => 'Jean',
            'last_name' => 'Modifie',
        ]);
    }

    public function test_registration_rejects_invalid_phone_format(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Jean Locataire',
            'email' => 'phone@example.com',
            'phone' => 'not-a-phone',
            'password' => 'MotDePasse9!',
            'password_confirmation' => 'MotDePasse9!',
            'account_type' => 'tenant',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_profile_update_does_not_change_email(): void
    {
        $user = User::factory()->create([
            'email' => 'original@example.com',
        ]);
        $user->profile()->create();

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/profile', [
            'email' => 'changed@example.com',
            'name' => 'Nom modifié',
        ])
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'original@example.com',
            'name' => 'Nom modifié',
        ]);
    }

    public function test_avatar_upload_rejects_invalid_file_and_accepts_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $user->profile()->create();
        Sanctum::actingAs($user);

        $this->post('/api/v1/auth/upload-avatar', [
            'avatar' => UploadedFile::fake()->create(
                'not-an-image.txt',
                10,
                'text/plain',
            ),
        ])
            ->assertUnprocessable();

        $this->post('/api/v1/auth/upload-avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg', 800, 600),
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertNotNull($user->profile->avatar);
        Storage::disk('public')->assertExists($user->profile->avatar);
    }
    public function test_profile_update_can_clear_optional_fields_and_store_false_visibility(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'phone' => '+243900000001',
            'public_phone' => '+243900000002',
            'contact_phone_visible' => true,
            'city' => 'Goma',
            'address' => 'Himbi',
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/profile', [
            'phone' => null,
            'public_phone' => null,
            'contact_phone_visible' => false,
            'city' => null,
            'address' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.profile.phone', null)
            ->assertJsonPath('data.profile.public_phone', null)
            ->assertJsonPath('data.profile.contact_phone_visible', false)
            ->assertJsonPath('data.profile.city', null)
            ->assertJsonPath('data.profile.address', null);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'phone' => null,
            'public_phone' => null,
            'contact_phone_visible' => false,
            'city' => null,
            'address' => null,
        ]);
    }

    public function test_email_verification_requires_a_valid_temporary_signed_url(): void
    {
        $user = User::factory()->create([
            'email' => 'verification@example.com',
            'email_verified_at' => null,
        ]);

        $unsignedUrl = "/api/v1/auth/verify-email/{$user->id}/"
            .sha1($user->getEmailForVerification());

        $this->getJson($unsignedUrl)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);

        $signedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(15),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ],
        );

        $this->getJson($signedUrl)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_verification_resend_uses_the_authenticated_account(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertUnauthorized();

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('success', true);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

}
