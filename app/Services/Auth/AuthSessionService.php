<?php

namespace App\Services\Auth;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/** Issues and revokes the single LogeFacile Sanctum/refresh-token session. */
class AuthSessionService
{
    /** @return array{token: string, refreshToken: RefreshToken} */
    public function issue(
        User $user,
        Request $request,
        bool $remember = true,
        ?string $familyId = null,
    ): array {
        if (! $remember) {
            $user->tokens()->delete();
            RefreshToken::query()->where('user_id', $user->id)->active()->get()->each->revoke();
        }

        $accessToken = $user->createToken('auth_token');
        $refreshToken = RefreshToken::create([
            'user_id' => $user->id,
            'token' => RefreshToken::generateToken(),
            'device_name' => $request->input('device_name', 'unknown'),
            'device_type' => $request->input('device_type', 'mobile'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'expires_at' => now()->addDays(30),
            'is_active' => true,
            'family_id' => $familyId ?? (string) Str::uuid(),
            'access_token_id' => $accessToken->accessToken->getKey(),
        ]);

        return [
            'token' => $accessToken->plainTextToken,
            'refreshToken' => $refreshToken,
        ];
    }

    public function revokeFamily(string $familyId): void
    {
        $tokens = RefreshToken::query()->where('family_id', $familyId)->get();
        $accessTokenIds = $tokens->pluck('access_token_id')->filter()->unique()->all();

        if ($accessTokenIds !== []) {
            PersonalAccessToken::query()->whereKey($accessTokenIds)->delete();
        }

        RefreshToken::query()
            ->where('family_id', $familyId)
            ->active()
            ->update([
                'is_active' => false,
                'is_revoked' => true,
                'revoked_at' => now(),
            ]);
    }
}
