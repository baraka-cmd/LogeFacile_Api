<?php

namespace Tests\Unit;

use App\Services\Auth\GoogleIdTokenVerifier;
use Google\Auth\AccessToken;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class GoogleIdTokenVerifierTest extends TestCase
{
    public function test_it_asks_google_auth_to_verify_signature_audience_and_issuer(): void
    {
        config(['services.google.client_id' => 'server-client.apps.googleusercontent.com']);
        $googleVerifier = Mockery::mock(AccessToken::class);
        $googleVerifier->shouldReceive('verify')
            ->once()
            ->with('signed-google-id-token', [
                'audience' => 'server-client.apps.googleusercontent.com',
                'issuer' => 'https://accounts.google.com',
                'throwException' => true,
            ])
            ->andReturn([
                'sub' => 'stable-google-subject',
                'email' => '  PERSON@GMAIL.COM ',
                'email_verified' => true,
                'name' => 'Google Person',
                'iat' => now()->timestamp,
            ]);

        $identity = (new GoogleIdTokenVerifier($googleVerifier))->verify('signed-google-id-token');

        $this->assertSame('stable-google-subject', $identity['sub']);
        $this->assertSame('person@gmail.com', $identity['email']);
        $this->assertTrue($identity['email_verified']);
    }

    public function test_it_accepts_google_legacy_issuer_only_after_signature_and_audience_validation(): void
    {
        config(['services.google.client_id' => 'server-client.apps.googleusercontent.com']);
        $googleVerifier = Mockery::mock(AccessToken::class);
        $googleVerifier->shouldReceive('verify')
            ->once()
            ->with('signed-google-id-token', Mockery::on(fn ($options) => $options['issuer'] === 'https://accounts.google.com'))
            ->andThrow(new \UnexpectedValueException('Issuer does not match'));
        $googleVerifier->shouldReceive('verify')
            ->once()
            ->with('signed-google-id-token', Mockery::on(fn ($options) => $options['issuer'] === 'accounts.google.com'))
            ->andReturn([
                'sub' => 'stable-google-subject',
                'email' => 'person@gmail.com',
                'email_verified' => true,
                'iat' => now()->timestamp,
            ]);

        $identity = (new GoogleIdTokenVerifier($googleVerifier))->verify('signed-google-id-token');

        $this->assertSame('stable-google-subject', $identity['sub']);
    }

    public function test_it_rejects_stale_google_identity_claims(): void
    {
        config(['services.google.client_id' => 'server-client.apps.googleusercontent.com']);
        $googleVerifier = Mockery::mock(AccessToken::class);
        $googleVerifier->shouldReceive('verify')->once()->andReturn([
            'sub' => 'stable-google-subject',
            'email' => 'person@gmail.com',
            'email_verified' => true,
            'iat' => now()->subMinutes(11)->timestamp,
        ]);

        $this->expectException(RuntimeException::class);
        (new GoogleIdTokenVerifier($googleVerifier))->verify('stale-google-id-token');
    }

    public function test_it_fails_closed_when_google_server_client_id_is_missing(): void
    {
        config(['services.google.client_id' => null]);
        $googleVerifier = Mockery::mock(AccessToken::class);
        $googleVerifier->shouldNotReceive('verify');

        $this->expectException(RuntimeException::class);
        (new GoogleIdTokenVerifier($googleVerifier))->verify('signed-google-id-token');
    }
}
