<?php

namespace App\Services\Auth;

use Google\Auth\AccessToken;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class GoogleIdTokenVerifier
{
    public function __construct(private readonly ?AccessToken $googleVerifier = null) {}

    /** @return array{sub: string, email: string, email_verified: bool, name?: string, picture?: string, iat?: int} */
    public function verify(string $idToken): array
    {
        $clientId = trim((string) config('services.google.client_id'));
        if ($clientId === '') {
            throw new RuntimeException('Google authentication is not configured.');
        }

        $googleVerifier = $this->googleVerifier ?? new AccessToken;
        try {
            try {
                $payload = $googleVerifier->verify($idToken, [
                    'audience' => $clientId,
                    'issuer' => 'https://accounts.google.com',
                    'throwException' => true,
                ]);
            } catch (\UnexpectedValueException $exception) {
                if ($exception->getMessage() !== 'Issuer does not match') {
                    throw $exception;
                }

                $payload = $googleVerifier->verify($idToken, [
                    'audience' => $clientId,
                    'issuer' => 'accounts.google.com',
                    'throwException' => true,
                ]);
            }
        } catch (GuzzleException $exception) {
            throw new GoogleAuthProviderUnavailableException(previous: $exception);
        } catch (RuntimeException $exception) {
            if (str_starts_with($exception->getMessage(), 'Failed to retrieve verification certificates:')) {
                throw new GoogleAuthProviderUnavailableException(previous: $exception);
            }
            throw $exception;
        }
        if (! is_array($payload)) {
            throw new RuntimeException('Invalid Google ID token.');
        }

        $issuedAt = filter_var($payload['iat'] ?? null, FILTER_VALIDATE_INT);
        if ($issuedAt === false || $issuedAt > now()->addMinute()->timestamp
            || $issuedAt < now()->subMinutes(10)->timestamp) {
            throw new RuntimeException('Google ID token is not recent.');
        }

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $subject = trim((string) ($payload['sub'] ?? ''));
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($subject === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $emailVerified) {
            throw new RuntimeException('Google account claims are incomplete or unverified.');
        }

        return [
            'sub' => $subject,
            'email' => $email,
            'email_verified' => true,
            'name' => trim((string) ($payload['name'] ?? '')),
            'picture' => isset($payload['picture']) ? (string) $payload['picture'] : null,
            'iat' => (int) $issuedAt,
        ];
    }
}

class GoogleAuthProviderUnavailableException extends RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Google verification is temporarily unavailable.', 0, $previous);
    }
}
