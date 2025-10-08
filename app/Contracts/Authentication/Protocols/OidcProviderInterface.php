<?php

namespace App\Contracts\Authentication\Protocols;

use App\Contracts\Authentication\AuthenticationProviderInterface;
use App\Contracts\Authentication\Data\OidcConfiguration;
use App\Contracts\Authentication\Data\OidcTokenResponse;

/**
 * OpenID Connect (OIDC) specific authentication provider interface
 * 
 * Extends the base authentication interface with OIDC-specific functionality
 * including discovery endpoint, ID tokens, and userinfo endpoint support.
 */
interface OidcProviderInterface extends AuthenticationProviderInterface
{
    /**
     * Get OIDC discovery document from well-known endpoint
     */
    public function getDiscoveryDocument(): array;

    /**
     * Get OIDC configuration with all endpoints
     */
    public function getOidcConfiguration(): OidcConfiguration;

    /**
     * Exchange authorization code for tokens (access, ID, refresh)
     */
    public function exchangeCodeForTokens(string $authorizationCode, string $codeVerifier = null): OidcTokenResponse;

    /**
     * Validate ID token signature and claims
     */
    public function validateIdToken(string $idToken): array;

    /**
     * Get user info from OIDC userinfo endpoint
     */
    public function getUserInfo(string $accessToken): array;

    /**
     * Generate PKCE challenge for authorization code flow
     */
    public function generatePkceChallenge(): array;

    /**
     * Get current ID token
     */
    public function getIdToken(): ?string;

    /**
     * Get current access token
     */
    public function getAccessToken(): ?string;

    /**
     * Get current refresh token
     */
    public function getRefreshToken(): ?string;

    /**
     * Refresh access token using refresh token
     */
    public function refreshAccessToken(): ?OidcTokenResponse;

    /**
     * Validate token at introspection endpoint
     */
    public function introspectToken(string $token): array;

    /**
     * Revoke token at revocation endpoint
     */
    public function revokeToken(string $token, string $tokenTypeHint = 'access_token'): bool;

    /**
     * Get supported response types (code, token, id_token, etc.)
     */
    public function getSupportedResponseTypes(): array;

    /**
     * Get supported grant types
     */
    public function getSupportedGrantTypes(): array;

    /**
     * Get supported signing algorithms for ID tokens
     */
    public function getSupportedSigningAlgorithms(): array;

    /**
     * Check if PKCE is required by this provider
     */
    public function requiresPkce(): bool;
}