<?php

namespace App\Models\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Services\Media\MediaStorageService;

class UserProfile extends Model
{
    use SoftDeletes;

    /**
     * Table associée au modèle
     *
     * @var string
     */
    protected $table = 'user_profiles';

    /**
     * Attributs assignables en masse
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'phone',
        'public_phone',
        'contact_phone_visible',
        'avatar',
        'birth_date',
        'gender',
        'country',
        'city',
        'address',
        'language',
        'currency',
        'newsletter_subscribed',
        'sms_notifications',
        'push_notifications',
        'total_orders',
        'total_spent',
        'owner_onboarding_dismissed_at',
    ];

    /**
     * Attributs cachés dans les réponses JSON
     *
     * @var array<int, string>
     */
    protected $hidden = [];

    /**
     * Attributs à caster
     *
     * @var array<string, string>
     */
    protected $casts = [
        'birth_date' => 'date',
        'newsletter_subscribed' => 'boolean',
        'sms_notifications' => 'boolean',
        'push_notifications' => 'boolean',
        'contact_phone_visible' => 'boolean',
        'total_orders' => 'integer',
        'total_spent' => 'float',
        'owner_onboarding_dismissed_at' => 'datetime',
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
        'birth_date',
    ];

    /**
     * Relation : Le profil appartient à un utilisateur
     *
     * @return BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Accesseur : Nom complet
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Accesseur : URL de l'avatar
     */
    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            return app(MediaStorageService::class)->url($this->avatar) ?? asset('images/default-avatar.png');
        }

        return asset('images/default-avatar.png');
    }

    /**
     * Scope : Profils avec newsletter activée
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeNewsletterSubscribed($query)
    {
        return $query->where('newsletter_subscribed', true);
    }

    /**
     * Scope : Profils par ville
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeByCity($query, string $city)
    {
        return $query->where('city', $city);
    }
}
