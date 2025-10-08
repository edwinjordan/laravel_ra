<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for user data from authentication providers
 */
readonly class UserData
{
    public function __construct(
        public string $id,
        public ?string $email = null,
        public ?string $name = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $nickname = null,
        public ?string $avatar = null,
        public ?string $locale = null,
        public ?string $timezone = null,
        public ?bool $emailVerified = null,
        public ?string $phoneNumber = null,
        public ?bool $phoneNumberVerified = null,
        public array $attributes = [],
        public array $roles = [],
        public array $permissions = [],
        public array $groups = [],
        public ?string $provider = null,
        public ?string $providerUserId = null,
        public array $rawData = []
    ) {}

    /**
     * Create from provider data
     */
    public static function fromArray(array $data, string $provider = null): self
    {
        return new self(
            id: $data['id'] ?? $data['sub'] ?? $data['user_id'] ?? '',
            email: $data['email'] ?? null,
            name: $data['name'] ?? $data['display_name'] ?? $data['full_name'] ?? null,
            firstName: $data['first_name'] ?? $data['given_name'] ?? null,
            lastName: $data['last_name'] ?? $data['family_name'] ?? null,
            nickname: $data['nickname'] ?? $data['preferred_username'] ?? null,
            avatar: $data['avatar'] ?? $data['picture'] ?? $data['photo'] ?? null,
            locale: $data['locale'] ?? null,
            timezone: $data['timezone'] ?? $data['zoneinfo'] ?? null,
            emailVerified: $data['email_verified'] ?? null,
            phoneNumber: $data['phone_number'] ?? null,
            phoneNumberVerified: $data['phone_number_verified'] ?? null,
            attributes: $data['attributes'] ?? [],
            roles: $data['roles'] ?? [],
            permissions: $data['permissions'] ?? [],
            groups: $data['groups'] ?? [],
            provider: $provider,
            providerUserId: $data['id'] ?? $data['sub'] ?? null,
            rawData: $data
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'nickname' => $this->nickname,
            'avatar' => $this->avatar,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'email_verified' => $this->emailVerified,
            'phone_number' => $this->phoneNumber,
            'phone_number_verified' => $this->phoneNumberVerified,
            'attributes' => $this->attributes,
            'roles' => $this->roles,
            'permissions' => $this->permissions,
            'groups' => $this->groups,
            'provider' => $this->provider,
            'provider_user_id' => $this->providerUserId,
            'raw_data' => $this->rawData
        ];
    }

    /**
     * Get full name
     */
    public function getFullName(): ?string
    {
        if ($this->name) {
            return $this->name;
        }

        if ($this->firstName && $this->lastName) {
            return "{$this->firstName} {$this->lastName}";
        }

        return $this->firstName ?? $this->lastName ?? $this->nickname;
    }

    /**
     * Get display name
     */
    public function getDisplayName(): string
    {
        return $this->getFullName() ?? $this->email ?? $this->nickname ?? $this->id;
    }

    /**
     * Check if user has specific attribute
     */
    public function hasAttribute(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    /**
     * Get attribute value
     */
    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * Check if user has specific role
     */
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * Check if user has specific permission
     */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * Check if user belongs to specific group
     */
    public function belongsToGroup(string $group): bool
    {
        return in_array($group, $this->groups, true);
    }

    /**
     * Get unique identifier for Laravel User model
     */
    public function getUniqueIdentifier(): string
    {
        // Use email as primary identifier, fallback to provider ID
        return $this->email ?? "{$this->provider}:{$this->id}";
    }
}