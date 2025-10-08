<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Exception for SAML-specific errors
 */
interface SamlExceptionInterface extends AuthenticationExceptionInterface
{
    /**
     * Get SAML status code
     */
    public function getSamlStatusCode(): ?string;

    /**
     * Get SAML status message
     */
    public function getSamlStatusMessage(): ?string;

    /**
     * Get assertion validation errors
     */
    public function getAssertionErrors(): array;

    /**
     * Check if error is related to signature validation
     */
    public function isSignatureError(): bool;

    /**
     * Check if error is related to assertion conditions
     */
    public function isConditionError(): bool;

    /**
     * Get SAML response XML if available
     */
    public function getSamlResponse(): ?string;
}