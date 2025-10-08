<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for authentication requests
 */
readonly class AuthenticationRequest
{
    public function __construct(
        public ?string $provider = null,
        public ?string $protocol = null,
        public ?string $redirectUrl = null,
        public array $scopes = [],
        public array $parameters = [],
        public array $headers = [],
        public ?string $state = null,
        public ?string $nonce = null,
        public bool $rememberMe = false,
        public array $metadata = []
    ) {}

    /**
     * Create from request data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            provider: $data['provider'] ?? null,
            protocol: $data['protocol'] ?? null,
            redirectUrl: $data['redirect_url'] ?? null,
            scopes: $data['scopes'] ?? [],
            parameters: $data['parameters'] ?? [],
            headers: $data['headers'] ?? [],
            state: $data['state'] ?? null,
            nonce: $data['nonce'] ?? null,
            rememberMe: $data['remember_me'] ?? false,
            metadata: $data['metadata'] ?? []
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'protocol' => $this->protocol,
            'redirect_url' => $this->redirectUrl,
            'scopes' => $this->scopes,
            'parameters' => $this->parameters,
            'headers' => $this->headers,
            'state' => $this->state,
            'nonce' => $this->nonce,
            'remember_me' => $this->rememberMe,
            'metadata' => $this->metadata
        ];
    }

    /**
     * Check if request has specific parameter
     */
    public function hasParameter(string $key): bool
    {
        return isset($this->parameters[$key]);
    }

    /**
     * Get parameter value
     */
    public function getParameter(string $key, mixed $default = null): mixed
    {
        return $this->parameters[$key] ?? $default;
    }

    /**
     * Check if request has specific scope
     */
    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}