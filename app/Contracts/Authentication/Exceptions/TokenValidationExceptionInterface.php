<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Exception for token validation errors
 */
interface TokenValidationExceptionInterface extends AuthenticationExceptionInterface
{
    /**
     * Get token type (access_token, id_token, refresh_token, etc.)
     */
    public function getTokenType(): string;

    /**
     * Get validation error details
     */
    public function getValidationErrors(): array;

    /**
     * Check if token is expired
     */
    public function isTokenExpired(): bool;

    /**
     * Check if token signature is invalid
     */
    public function hasInvalidSignature(): bool;

    /**
     * Get token claims if available
     */
    public function getTokenClaims(): array;
}