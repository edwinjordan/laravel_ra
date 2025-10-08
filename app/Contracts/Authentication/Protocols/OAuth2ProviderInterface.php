<?php

namespace App\Contracts\Authentication\Protocols;

use App\Contracts\Authentication\AuthenticationProviderInterface;

/**
 * OAuth 2.0 specific authentication provider interface
 * 
 * Extends the base authentication interface with OAuth2-specific functionality
 * including various grant types and token management.
 */
interface OAuth2ProviderInterface extends AuthenticationProviderInterface
{
    /**
     * Get OAuth2 authorization URL
     */
    public function getAuthorizationUrl(array $options = []): string;

    /**
     * Exchange authorization code for access token
     */
    public function getAccessToken(string $authorizationCode): array;

    /**
     * Get resource owner details using access token
     */
    public function getResourceOwner(string $accessToken): array;

    /**
     * Refresh access token using refresh token
     */
    public function refreshToken(string $refreshToken): array;

    /**
     * Revoke access token
     */
    public function revokeToken(string $token): bool;

    /**
     * Get current access token
     */
    public function getCurrentAccessToken(): ?string;

    /**
     * Get current refresh token
     */
    public function getCurrentRefreshToken(): ?string;

    /**
     * Get token type (Bearer, MAC, etc.)
     */
    public function getTokenType(): string;

    /**
     * Get token expiration timestamp
     */
    public function getTokenExpiration(): ?int;

    /**
     * Get granted scopes
     */
    public function getGrantedScopes(): array;

    /**
     * Check if provider supports PKCE
     */
    public function supportsPkce(): bool;

    /**
     * Generate PKCE challenge
     */
    public function generatePkceChallenge(): array;

    /**
     * Get supported grant types
     */
    public function getSupportedGrantTypes(): array;

    /**
     * Get supported response types
     */
    public function getSupportedResponseTypes(): array;
}