<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Exception for OIDC-specific errors
 */
interface OidcExceptionInterface extends AuthenticationExceptionInterface
{
    /**
     * Get OIDC error code
     */
    public function getOidcError(): ?string;

    /**
     * Get OIDC error description
     */
    public function getOidcErrorDescription(): ?string;

    /**
     * Get OIDC error URI for more information
     */
    public function getOidcErrorUri(): ?string;

    /**
     * Get ID token validation errors
     */
    public function getIdTokenErrors(): array;

    /**
     * Check if error is related to discovery endpoint
     */
    public function isDiscoveryError(): bool;

    /**
     * Check if error is related to JWKS
     */
    public function isJwksError(): bool;

    /**
     * Get token endpoint response if available
     */
    public function getTokenResponse(): ?array;
}