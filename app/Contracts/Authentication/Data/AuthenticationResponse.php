<?php

namespace App\Contracts\Authentication\Data;

use App\Models\User;

/**
 * Data Transfer Object for authentication responses
 */
readonly class AuthenticationResponse
{
    public function __construct(
        public bool $success,
        public ?User $user = null,
        public ?UserData $userData = null,
        public ?string $accessToken = null,
        public ?string $refreshToken = null,
        public ?string $idToken = null,
        public ?int $expiresAt = null,
        public array $scopes = [],
        public array $claims = [],
        public ?string $provider = null,
        public ?string $protocol = null,
        public ?string $sessionIndex = null,
        public ?string $state = null,
        public ?string $nonce = null,
        public ?string $message = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public array $metadata = []
    ) {}

    /**
     * Create successful authentication response
     */
    public static function success(
        User $user,
        UserData $userData,
        string $provider,
        string $protocol,
        array $options = []
    ): self {
        return new self(
            success: true,
            user: $user,
            userData: $userData,
            provider: $provider,
            protocol: $protocol,
            accessToken: $options['access_token'] ?? null,
            refreshToken: $options['refresh_token'] ?? null,
            idToken: $options['id_token'] ?? null,
            expiresAt: $options['expires_at'] ?? null,
            scopes: $options['scopes'] ?? [],
            claims: $options['claims'] ?? [],
            sessionIndex: $options['session_index'] ?? null,
            state: $options['state'] ?? null,
            nonce: $options['nonce'] ?? null,
            message: $options['message'] ?? null,
            metadata: $options['metadata'] ?? []
        );
    }

    /**
     * Create failed authentication response
     */
    public static function failure(
        string $errorCode,
        string $errorMessage,
        ?string $provider = null,
        ?string $protocol = null,
        array $metadata = []
    ): self {
        return new self(
            success: false,
            provider: $provider,
            protocol: $protocol,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            metadata: $metadata
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'user_id' => $this->user?->id,
            'user_data' => $this->userData?->toArray(),
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'id_token' => $this->idToken,
            'expires_at' => $this->expiresAt,
            'scopes' => $this->scopes,
            'claims' => $this->claims,
            'provider' => $this->provider,
            'protocol' => $this->protocol,
            'session_index' => $this->sessionIndex,
            'state' => $this->state,
            'nonce' => $this->nonce,
            'message' => $this->message,
            'error_code' => $this->errorCode,
            'error_message' => $this->errorMessage,
            'metadata' => $this->metadata
        ];
    }

    /**
     * Check if response has valid tokens
     */
    public function hasValidTokens(): bool
    {
        return $this->success && 
               ($this->accessToken !== null || $this->idToken !== null) &&
               ($this->expiresAt === null || $this->expiresAt > time());
    }

    /**
     * Check if tokens are expired
     */
    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= time();
    }

    /**
     * Get success message
     */
    public function getSuccessMessage(): string
    {
        return $this->message ?? "Authentication successful via {$this->provider}";
    }

    /**
     * Get error details
     */
    public function getErrorDetails(): array
    {
        return [
            'code' => $this->errorCode,
            'message' => $this->errorMessage,
            'provider' => $this->provider,
            'protocol' => $this->protocol
        ];
    }
}