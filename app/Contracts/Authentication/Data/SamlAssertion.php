<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for SAML assertion data
 */
readonly class SamlAssertion
{
    public function __construct(
        public string $nameId,
        public string $nameIdFormat,
        public ?string $sessionIndex = null,
        public array $attributes = [],
        public array $attributeStatements = [],
        public ?string $issuer = null,
        public ?string $subject = null,
        public ?string $audience = null,
        public ?\DateTimeImmutable $notBefore = null,
        public ?\DateTimeImmutable $notOnOrAfter = null,
        public ?\DateTimeImmutable $authnInstant = null,
        public ?string $authnContextClassRef = null,
        public bool $isValid = false,
        public array $conditions = [],
        public array $rawAssertion = []
    ) {}

    /**
     * Create from SAML assertion data
     */
    public static function fromArray(array $assertion): self
    {
        return new self(
            nameId: $assertion['name_id'],
            nameIdFormat: $assertion['name_id_format'],
            sessionIndex: $assertion['session_index'] ?? null,
            attributes: $assertion['attributes'] ?? [],
            attributeStatements: $assertion['attribute_statements'] ?? [],
            issuer: $assertion['issuer'] ?? null,
            subject: $assertion['subject'] ?? null,
            audience: $assertion['audience'] ?? null,
            notBefore: isset($assertion['not_before']) ? new \DateTimeImmutable($assertion['not_before']) : null,
            notOnOrAfter: isset($assertion['not_on_or_after']) ? new \DateTimeImmutable($assertion['not_on_or_after']) : null,
            authnInstant: isset($assertion['authn_instant']) ? new \DateTimeImmutable($assertion['authn_instant']) : null,
            authnContextClassRef: $assertion['authn_context_class_ref'] ?? null,
            isValid: $assertion['is_valid'] ?? false,
            conditions: $assertion['conditions'] ?? [],
            rawAssertion: $assertion
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'name_id' => $this->nameId,
            'name_id_format' => $this->nameIdFormat,
            'session_index' => $this->sessionIndex,
            'attributes' => $this->attributes,
            'attribute_statements' => $this->attributeStatements,
            'issuer' => $this->issuer,
            'subject' => $this->subject,
            'audience' => $this->audience,
            'not_before' => $this->notBefore?->format(\DateTime::ATOM),
            'not_on_or_after' => $this->notOnOrAfter?->format(\DateTime::ATOM),
            'authn_instant' => $this->authnInstant?->format(\DateTime::ATOM),
            'authn_context_class_ref' => $this->authnContextClassRef,
            'is_valid' => $this->isValid,
            'conditions' => $this->conditions,
            'raw_assertion' => $this->rawAssertion
        ];
    }

    /**
     * Get attribute value
     */
    public function getAttribute(string $name): mixed
    {
        return $this->attributes[$name] ?? null;
    }

    /**
     * Check if assertion has specific attribute
     */
    public function hasAttribute(string $name): bool
    {
        return isset($this->attributes[$name]);
    }

    /**
     * Get all attribute values for a name (SAML can have multiple values)
     */
    public function getAttributeValues(string $name): array
    {
        $value = $this->getAttribute($name);
        
        if (is_array($value)) {
            return $value;
        }
        
        return $value !== null ? [$value] : [];
    }

    /**
     * Check if assertion is currently valid (time-based)
     */
    public function isCurrentlyValid(): bool
    {
        $now = new \DateTimeImmutable();
        
        if ($this->notBefore && $now < $this->notBefore) {
            return false;
        }
        
        if ($this->notOnOrAfter && $now >= $this->notOnOrAfter) {
            return false;
        }
        
        return $this->isValid;
    }

    /**
     * Check if assertion has expired
     */
    public function hasExpired(): bool
    {
        if (!$this->notOnOrAfter) {
            return false;
        }
        
        return new \DateTimeImmutable() >= $this->notOnOrAfter;
    }

    /**
     * Get assertion lifetime in seconds
     */
    public function getLifetimeSeconds(): ?int
    {
        if (!$this->notBefore || !$this->notOnOrAfter) {
            return null;
        }
        
        return $this->notOnOrAfter->getTimestamp() - $this->notBefore->getTimestamp();
    }

    /**
     * Convert to UserData object
     */
    public function toUserData(array $attributeMapping = []): UserData
    {
        $data = [
            'id' => $this->nameId,
            'name' => $this->getAttribute('displayName') ?? 
                     $this->getAttribute('cn') ?? 
                     $this->getAttribute('name'),
            'email' => $this->getAttribute('email') ?? 
                      $this->getAttribute('emailAddress') ?? 
                      $this->getAttribute('mail'),
            'first_name' => $this->getAttribute('givenName') ?? 
                           $this->getAttribute('firstName'),
            'last_name' => $this->getAttribute('sn') ?? 
                          $this->getAttribute('surname') ?? 
                          $this->getAttribute('lastName'),
        ];

        // Apply custom attribute mapping
        foreach ($attributeMapping as $samlAttr => $userDataKey) {
            if ($this->hasAttribute($samlAttr)) {
                $data[$userDataKey] = $this->getAttribute($samlAttr);
            }
        }

        return UserData::fromArray($data, 'saml');
    }
}