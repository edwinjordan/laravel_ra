<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for OIDC token response
 */
readonly class OidcTokenResponse
{
    public function __construct(
        public string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        public ?string $refreshToken = null,
        public ?string $idToken = null,
        public ?string $scope = null,
        public array $scopes = [],
        public array $claims = [],
        public ?int $refreshExpiresIn = null,
        public ?string $sessionState = null,
        public array $rawResponse = []
    ) {}

    /**
     * Create from token response
     */
    public static function fromArray(array $response): self
    {
        $scopes = [];
        if (isset($response['scope'])) {
            $scopes = explode(' ', $response['scope']);
        }

        return new self(
            accessToken: $response['access_token'],
            tokenType: $response['token_type'] ?? 'Bearer',
            expiresIn: (int) ($response['expires_in'] ?? 3600),
            refreshToken: $response['refresh_token'] ?? null,
            idToken: $response['id_token'] ?? null,
            scope: $response['scope'] ?? null,
            scopes: $scopes,
            claims: $response['claims'] ?? [],
            refreshExpiresIn: isset($response['refresh_expires_in']) ? (int) $response['refresh_expires_in'] : null,
            sessionState: $response['session_state'] ?? null,
            rawResponse: $response
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken,
            'id_token' => $this->idToken,
            'scope' => $this->scope,
            'scopes' => $this->scopes,
            'claims' => $this->claims,
            'refresh_expires_in' => $this->refreshExpiresIn,
            'session_state' => $this->sessionState,
            'raw_response' => $this->rawResponse
        ];
    }

    /**
     * Get expiration timestamp
     */
    public function getExpirationTimestamp(): int
    {
        return time() + $this->expiresIn;
    }

    /**
     * Check if token is expired
     */
    public function isExpired(): bool
    {
        return $this->getExpirationTimestamp() <= time();
    }

    /**
     * Check if refresh token is available
     */
    public function hasRefreshToken(): bool
    {
        return $this->refreshToken !== null;
    }

    /**
     * Check if ID token is available
     */
    public function hasIdToken(): bool
    {
        return $this->idToken !== null;
    }

    /**
     * Check if specific scope is granted
     */
    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * Get authorization header value
     */
    public function getAuthorizationHeader(): string
    {
        return "{$this->tokenType} {$this->accessToken}";
    }
}