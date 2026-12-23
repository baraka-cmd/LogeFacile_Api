<?php

namespace App\Models;

use App\Models\OwnerVerification\OwnerVerificationCase;
use App\Models\Support\Notification;
use App\Models\Support\SupportTicket;
use App\Models\User\Role;
use App\Models\User\UserNotificationPreference;
use App\Models\User\UserPreference;
use App\Models\User\UserProfile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Table associée au modèle
     *
     * @var string
     */
    protected $table = 'users';

    /**
     * Attributs assignables en masse
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'email_verified_at',
        'last_login_at',
        'account_status',
        'suspended_at',
        'suspension_ends_at',
        'suspension_reason',
        'banned_at',
        'ban_reason',
        'banned_by',
    ];

    /**
     * Attributs cachés dans les réponses JSON
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Attributs à caster
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'is_active' => 'boolean',
        'suspended_at' => 'datetime',
        'suspension_ends_at' => 'datetime',
        'banned_at' => 'datetime',
    ];

    /**
     * Dates à traiter comme des dates Carbon
     *
     * @var array<string>
     */
    protected $dates = [
        'created_at',
        'updated_at',
        'deleted_at',
        'email_verified_at',
        'last_login_at',
    ];

    // ============================================
    // RELATIONS EXISTANTES
    // ============================================

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_user')
            ->withTimestamps()
            ->withPivot('assigned_at', 'assigned_by');
    }

    public function listingFavorites()
    {
        return $this->hasMany(ListingFavorite::class);
    }

    public function listingReviews()
    {
        return $this->hasMany(ListingReview::class, 'tenant_id');
    }

    public function receivedListingReviews()
    {
        return $this->hasMany(ListingReview::class, 'owner_id');
    }

    public function supportTickets()
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class, 'owner_id');
    }

    public function ownerVerificationCases()
    {
        return $this->hasMany(OwnerVerificationCase::class, 'owner_id');
    }

    public function latestOwnerVerificationCase(): HasOne
    {
        return $this->hasOne(OwnerVerificationCase::class, 'owner_id')->latestOfMany('id');
    }

    public function visitsAsTenant()
    {
        return $this->hasMany(Visit::class, 'tenant_id');
    }

    public function visitsAsOwner()
    {
        return $this->hasMany(Visit::class, 'owner_id');
    }

    public function conversationParticipants()
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function preferences()
    {
        return $this->hasOne(UserPreference::class);
    }

    public function notificationPreferences()
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    // ============================================
    // MÉTHODES DE RÔLE
    // ============================================

    public function hasRole(string|array $roleName): bool
    {
        if (is_array($roleName)) {
            return $this->roles()
                ->where('roles.is_active', true)
                ->whereIn('roles.name', $roleName)
                ->exists();
        }

        return $this->roles()
            ->where('roles.is_active', true)
            ->where('roles.name', $roleName)
            ->exists();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isClient(): bool
    {
        return $this->hasRole('client');
    }

    public function isTenant(): bool
    {
        return $this->hasRole('tenant') || $this->hasRole('client');
    }

    public function isOwner(): bool
    {
        return $this->hasRole('owner');
    }

    public function hasPermission(string $permissionName): bool
    {
        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', function ($query) use ($permissionName) {
                $query->where('permissions.name', $permissionName)
                    ->where('permissions.is_active', true);
            })
            ->exists();
    }

    public function hasAnyPermission(array $permissionNames): bool
    {
        if ($permissionNames === []) {
            return false;
        }

        return $this->roles()
            ->where('roles.is_active', true)
            ->whereHas('permissions', function ($query) use ($permissionNames) {
                $query->whereIn('permissions.name', $permissionNames)
                    ->where('permissions.is_active', true);
            })
            ->exists();
    }

    public function restoreExpiredSuspension(): void
    {
        if (
            $this->account_status === 'suspended'
            && $this->suspension_ends_at
            && $this->suspension_ends_at->isPast()
        ) {
            $this->forceFill([
                'account_status' => 'active',
                'is_active' => true,
                'suspended_at' => null,
                'suspension_ends_at' => null,
                'suspension_reason' => null,
            ])->save();
        }
    }

    public function canAccessApplication(): bool
    {
        $this->restoreExpiredSuspension();

        return (bool) $this->is_active
            && ($this->account_status ?? 'active') === 'active';
    }

    // ============================================
    // ACCESSORS
    // ============================================

    public function getFullNameAttribute(): string
    {
        if ($this->profile && ($this->profile->first_name || $this->profile->last_name)) {
            return trim($this->profile->first_name.' '.$this->profile->last_name);
        }

        return $this->name;
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->profile && $this->profile->avatar) {
            return asset('storage/'.$this->profile->avatar);
        }

        return asset('images/default-avatar.png');
    }

    // ============================================
    // MÉTHODES DE GESTION
    // ============================================

    public function assignRole(string $roleName): void
    {
        $role = Role::where('name', $roleName)->first();

        if ($role) {
            $this->roles()->syncWithoutDetaching([$role->id]);
        }
    }

    public function removeRole(string $roleName): void
    {
        $role = Role::where('name', $roleName)->first();

        if ($role) {
            $this->roles()->detach($role->id);
        }
    }

    public function createAuthToken(string $tokenName = 'auth_token'): string
    {
        return $this->createToken($tokenName)->plainTextToken;
    }

    public function revokeAllTokens(): void
    {
        $this->tokens()->delete();
        RefreshToken::query()
            ->where('user_id', $this->id)
            ->active()
            ->update([
                'is_active' => false,
                'is_revoked' => true,
                'revoked_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
