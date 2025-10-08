<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for SAML configuration
 */
readonly class SamlConfiguration
{
    public function __construct(
        public string $entityId,
        public string $acsUrl,
        public string $ssoUrl,
        public ?string $sloUrl = null,
        public string $binding = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
        public string $nameIdFormat = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
        public bool $signRequests = true,
        public bool $encryptAssertions = false,
        public ?string $x509Certificate = null,
        public ?string $privateKey = null,
        public array $attributeMapping = [],
        public array $requiredAttributes = [],
        public array $optionalAttributes = [],
        public array $metadata = []
    ) {}

    /**
     * Create from configuration array
     */
    public static function fromArray(array $config): self
    {
        return new self(
            entityId: $config['entity_id'],
            acsUrl: $config['acs_url'],
            ssoUrl: $config['sso_url'],
            sloUrl: $config['slo_url'] ?? null,
            binding: $config['binding'] ?? 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            nameIdFormat: $config['name_id_format'] ?? 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            signRequests: $config['sign_requests'] ?? true,
            encryptAssertions: $config['encrypt_assertions'] ?? false,
            x509Certificate: $config['x509_certificate'] ?? null,
            privateKey: $config['private_key'] ?? null,
            attributeMapping: $config['attribute_mapping'] ?? [],
            requiredAttributes: $config['required_attributes'] ?? [],
            optionalAttributes: $config['optional_attributes'] ?? [],
            metadata: $config['metadata'] ?? []
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'entity_id' => $this->entityId,
            'acs_url' => $this->acsUrl,
            'sso_url' => $this->ssoUrl,
            'slo_url' => $this->sloUrl,
            'binding' => $this->binding,
            'name_id_format' => $this->nameIdFormat,
            'sign_requests' => $this->signRequests,
            'encrypt_assertions' => $this->encryptAssertions,
            'x509_certificate' => $this->x509Certificate,
            'private_key' => $this->privateKey,
            'attribute_mapping' => $this->attributeMapping,
            'required_attributes' => $this->requiredAttributes,
            'optional_attributes' => $this->optionalAttributes,
            'metadata' => $this->metadata
        ];
    }

    /**
     * Check if SAML binding is supported
     */
    public function supportsBinding(string $binding): bool
    {
        $supportedBindings = [
            'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
            'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Artifact'
        ];

        return in_array($binding, $supportedBindings, true);
    }

    /**
     * Check if NameID format is supported
     */
    public function supportsNameIdFormat(string $format): bool
    {
        $supportedFormats = [
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
            'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified'
        ];

        return in_array($format, $supportedFormats, true);
    }

    /**
     * Get mapped attribute name
     */
    public function getMappedAttribute(string $samlAttribute): ?string
    {
        return $this->attributeMapping[$samlAttribute] ?? null;
    }

    /**
     * Check if attribute is required
     */
    public function isRequiredAttribute(string $attribute): bool
    {
        return in_array($attribute, $this->requiredAttributes, true);
    }

    /**
     * Check if signing is enabled
     */
    public function shouldSignRequests(): bool
    {
        return $this->signRequests && $this->privateKey !== null;
    }

    /**
     * Check if encryption is enabled
     */
    public function shouldEncryptAssertions(): bool
    {
        return $this->encryptAssertions && $this->x509Certificate !== null;
    }
}