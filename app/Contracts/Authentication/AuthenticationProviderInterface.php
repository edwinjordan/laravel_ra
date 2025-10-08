<?php

namespace App\Contracts\Authentication;

use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Base interface for all authentication providers (OAuth2, OIDC, SAML, etc.)
 * 
 * This contract defines the common functionality that all authentication providers
 * must implement, regardless of the underlying protocol (OAuth2, OIDC, SAML).
 */
interface AuthenticationProviderInterface
{
    /**
     * Get the provider name/identifier
     */
    public function getName(): string;

    /**
     * Get the authentication protocol type (oauth2, oidc, saml, etc.)
     */
    public function getProtocol(): string;

    /**
     * Get provider configuration
     */
    public function getConfiguration(): array;

    /**
     * Check if the provider is properly configured and ready to use
     */
    public function isConfigured(): bool;

    /**
     * Initiate authentication flow - redirect user to provider
     */
    public function redirect(?AuthenticationRequest $request = null): RedirectResponse;

    /**
     * Handle authentication callback/response from provider
     */
    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse;

    /**
     * Validate current authentication state
     */
    public function validateAuthentication(): bool;

    /**
     * Check if user has valid session with this provider
     */
    public function hasValidSession(): bool;

    /**
     * Check if current token/assertion is expired
     */
    public function isTokenExpired(): bool;

    /**
     * Get current session user data
     */
    public function getSessionUser(): ?UserData;

    /**
     * Get or create Laravel User model from provider data
     */
    public function getOrCreateUser(UserData $userData): User;

    /**
     * Refresh authentication token/assertion if supported
     */
    public function refreshAuthentication(): ?AuthenticationResponse;

    /**
     * Get logout URL for provider-specific logout
     */
    public function getLogoutUrl(): ?string;

    /**
     * Perform provider-specific logout
     */
    public function logout(): void;

    /**
     * Clear provider session data
     */
    public function clearSession(): void;

    /**
     * Get provider-specific metadata (OIDC discovery, SAML metadata, etc.)
     */
    public function getMetadata(): array;

    /**
     * Get supported authentication scopes/claims
     */
    public function getSupportedScopes(): array;

    /**
     * Get provider capabilities (SSO, SLO, token refresh, etc.)
     */
    public function getCapabilities(): array;
}