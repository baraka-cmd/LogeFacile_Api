<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    /**
     * Table associée au modèle
     */
    protected $table = 'refresh_tokens';

    /**
     * Attributs assignables en masse
     */
    protected $fillable = [
        'user_id',
        'token',
        'device_name',
        'device_type',
        'ip_address',
        'user_agent',
        'expires_at',
        'last_used_at',
        'revoked_at',
        'is_revoked',
        'is_active',
        'family_id',
        'replaced_by_id',
        'access_token_id',
    ];

    /**
     * Attributs à caster
     */
    protected $casts = [
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
        'is_revoked' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Relation : Le token appartient à un utilisateur
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function replacement()
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    /**
     * Générer un refresh token unique
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Vérifier si le token est expiré
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Vérifier si le token est valide
     */
    public function isValid(): bool
    {
        return $this->is_active && ! $this->is_revoked && ! $this->isExpired();
    }

    /**
     * Révoquer le token
     */
    public function revoke(): void
    {
        $this->update([
            'is_revoked' => true,
            'is_active' => false,
            'revoked_at' => now(),
        ]);
    }

    /**
     * Mettre à jour la dernière utilisation
     */
    public function markAsUsed(): void
    {
        $this->update([
            'last_used_at' => now(),
            'is_active' => false,
            'is_revoked' => true,
            'revoked_at' => now(),
        ]);
    }

    /**
     * Scope : Tokens actifs
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where('is_revoked', false);
    }

    /**
     * Scope : Tokens non expirés
     */
    public function scopeNotExpired($query)
    {
        return $query->where('expires_at', '>', now());
    }
}
