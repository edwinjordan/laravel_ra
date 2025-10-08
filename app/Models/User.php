<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'auth_provider',
        'auth_protocol',
        'google_id',
        'github_id',
        'microsoft_id',
        'azure_object_id',
        'zitadel_user_id',
        'auth0_user_id',
        'okta_user_id',
        'keycloak_user_id',
        'saml_name_id',
        'saml_session_index',
        'provider_metadata',
        'avatar_url',
        'first_authenticated_at',
        'last_authenticated_at',
        'last_auth_provider',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'id_token',
        'is_linked_account',
        'primary_user_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'access_token',
        'refresh_token',
        'id_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'provider_metadata' => 'array',
            'first_authenticated_at' => 'datetime',
            'last_authenticated_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'is_linked_account' => 'boolean',
        ];
    }

    // ==================== AUTHENTICATION PROVIDER METHODS ====================

    /**
     * Get the provider ID for a specific authentication provider
     */
    public function getProviderIdAttribute(): ?string
    {
        return match ($this->auth_provider) {
            'google' => $this->google_id,
            'github' => $this->github_id,
            'microsoft' => $this->microsoft_id,
            'azure' => $this->azure_object_id,
            'zitadel' => $this->zitadel_user_id,
            'auth0' => $this->auth0_user_id,
            'okta' => $this->okta_user_id,
            'keycloak' => $this->keycloak_user_id,
            default => $this->saml_name_id,
        };
    }

    /**
     * Check if the user has a valid authentication token
     */
    public function hasValidToken(): bool
    {
        if (!$this->access_token) {
            return false;
        }

        if ($this->token_expires_at && $this->token_expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * Check if the user's token is expired
     */
    public function isTokenExpired(): bool
    {
        return $this->token_expires_at && $this->token_expires_at->isPast();
    }

    /**
     * Update authentication information
     */
    public function updateAuthenticationInfo(
        string $provider,
        string $protocol,
        string $providerId,
        ?string $accessToken = null,
        ?string $refreshToken = null,
        ?\DateTimeInterface $expiresAt = null,
        ?string $idToken = null,
        ?array $metadata = null
    ): void {
        $this->update([
            'auth_provider' => $provider,
            'auth_protocol' => $protocol,
            'last_auth_provider' => $provider,
            'last_authenticated_at' => now(),
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_expires_at' => $expiresAt,
            'id_token' => $idToken,
            'provider_metadata' => $metadata ? array_merge($this->provider_metadata ?? [], $metadata) : $this->provider_metadata,
            $this->getProviderFieldName($provider) => $providerId,
        ]);

        // Set first authentication timestamp if not set
        if (!$this->first_authenticated_at) {
            $this->update(['first_authenticated_at' => now()]);
        }
    }

    /**
     * Get the database field name for a specific provider
     */
    private function getProviderFieldName(string $provider): string
    {
        return match ($provider) {
            'google' => 'google_id',
            'github' => 'github_id',
            'microsoft' => 'microsoft_id',
            'azure' => 'azure_object_id',
            'zitadel' => 'zitadel_user_id',
            'auth0' => 'auth0_user_id',
            'okta' => 'okta_user_id',
            'keycloak' => 'keycloak_user_id',
            default => 'saml_name_id',
        };
    }

    // ==================== ACCOUNT LINKING ====================

    /**
     * Get the primary user if this is a linked account
     */
    public function primaryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_user_id');
    }

    /**
     * Get all linked accounts for this user
     */
    public function linkedAccounts(): HasMany
    {
        return $this->hasMany(User::class, 'primary_user_id');
    }

    /**
     * Link this account to a primary user
     */
    public function linkToPrimaryUser(User $primaryUser): void
    {
        $this->update([
            'primary_user_id' => $primaryUser->id,
            'is_linked_account' => true,
        ]);
    }

    /**
     * Unlink this account from its primary user
     */
    public function unlinkFromPrimaryUser(): void
    {
        $this->update([
            'primary_user_id' => null,
            'is_linked_account' => false,
        ]);
    }

    /**
     * Get the effective user (primary user if linked, otherwise self)
     */
    public function getEffectiveUser(): User
    {
        return $this->is_linked_account && $this->primaryUser ? $this->primaryUser : $this;
    }

    // ==================== QUERY SCOPES ====================

    /**
     * Scope to find users by provider and provider ID
     */
    public function scopeByProvider($query, string $provider, string $providerId)
    {
        $field = $this->getProviderFieldName($provider);
        return $query->where($field, $providerId);
    }

    /**
     * Scope to find users with valid tokens
     */
    public function scopeWithValidTokens($query)
    {
        return $query->whereNotNull('access_token')
            ->where(function ($q) {
                $q->whereNull('token_expires_at')
                  ->orWhere('token_expires_at', '>', now());
            });
    }

    /**
     * Scope to find users by authentication protocol
     */
    public function scopeByProtocol($query, string $protocol)
    {
        return $query->where('auth_protocol', $protocol);
    }
}
