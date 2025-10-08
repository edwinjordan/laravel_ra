<?php

namespace App\Contracts\Authentication\Protocols;

use App\Contracts\Authentication\AuthenticationProviderInterface;
use App\Contracts\Authentication\Data\SamlConfiguration;
use App\Contracts\Authentication\Data\SamlAssertion;

/**
 * SAML 2.0 specific authentication provider interface
 * 
 * Extends the base authentication interface with SAML-specific functionality
 * including metadata exchange, assertions, and Single Sign-On/Sign-Out support.
 */
interface SamlProviderInterface extends AuthenticationProviderInterface
{
    /**
     * Get SAML Service Provider metadata XML
     */
    public function getServiceProviderMetadata(): string;

    /**
     * Get SAML Identity Provider metadata
     */
    public function getIdentityProviderMetadata(): array;

    /**
     * Get SAML configuration
     */
    public function getSamlConfiguration(): SamlConfiguration;

    /**
     * Generate SAML AuthnRequest
     */
    public function generateAuthenticationRequest(array $options = []): string;

    /**
     * Process SAML Response/Assertion
     */
    public function processAssertion(string $samlResponse): SamlAssertion;

    /**
     * Validate SAML Assertion signature and conditions
     */
    public function validateAssertion(SamlAssertion $assertion): bool;

    /**
     * Generate SAML LogoutRequest
     */
    public function generateLogoutRequest(string $nameId, string $sessionIndex = null): string;

    /**
     * Process SAML LogoutResponse
     */
    public function processLogoutResponse(string $samlResponse): bool;

    /**
     * Get SAML binding type (HTTP-POST, HTTP-Redirect, HTTP-Artifact)
     */
    public function getBinding(): string;

    /**
     * Get SSO service URL from IdP metadata
     */
    public function getSsoServiceUrl(): string;

    /**
     * Get SLO service URL from IdP metadata
     */
    public function getSloServiceUrl(): ?string;

    /**
     * Get current SAML session index
     */
    public function getSessionIndex(): ?string;

    /**
     * Get current SAML NameID
     */
    public function getNameId(): ?string;

    /**
     * Get SAML attribute mapping configuration
     */
    public function getAttributeMapping(): array;

    /**
     * Extract user attributes from SAML assertion
     */
    public function extractUserAttributes(SamlAssertion $assertion): array;

    /**
     * Check if SAML encryption is required
     */
    public function requiresEncryption(): bool;

    /**
     * Check if SAML signing is required
     */
    public function requiresSigning(): bool;

    /**
     * Get supported SAML NameID formats
     */
    public function getSupportedNameIdFormats(): array;

    /**
     * Get certificate for SAML signing/encryption
     */
    public function getCertificate(): ?string;

    /**
     * Get private key for SAML signing/decryption
     */
    public function getPrivateKey(): ?string;
}