<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Contracts\User as SocialiteUser;

interface AuthProviderInterface
{
    /**
     * Redirect to the OAuth provider
     */
    public function redirect(): RedirectResponse;

    /**
     * Handle the OAuth callback and return authenticated user
     */
    public function handleCallback(): array;

    /**
     * Get the provider name
     */
    public function getProviderName(): string;

    /**
     * Validate if session is still valid for this provider
     */
    public function hasValidSession(): bool;

    /**
     * Save provider-specific session data
     */
    public function saveSession(SocialiteUser $socialiteUser, array $additionalData = []): void;

    /**
     * Clear provider-specific session data
     */
    public function clearSession(): void;

    /**
     * Get user data from session
     */
    public function getSessionUser(): ?array;

    /**
     * Check if token is expired (if applicable)
     */
    public function isTokenExpired(): bool;

    /**
     * Create or update local user from provider data
     */
    public function createOrUpdateUser(SocialiteUser $socialiteUser): User;

    /**
     * Get provider-specific logout URL (if applicable)
     */
    public function getLogoutUrl(): ?string;
}