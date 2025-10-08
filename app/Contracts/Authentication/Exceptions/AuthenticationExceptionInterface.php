<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Base interface for all authentication exceptions
 */
interface AuthenticationExceptionInterface extends \Throwable
{
    /**
     * Get the provider name that caused the exception
     */
    public function getProviderName(): ?string;

    /**
     * Get the authentication protocol
     */
    public function getProtocol(): ?string;

    /**
     * Get error code specific to authentication
     */
    public function getErrorCode(): string;

    /**
     * Get user-friendly error message
     */
    public function getUserMessage(): string;

    /**
     * Get additional error context
     */
    public function getErrorContext(): array;

    /**
     * Check if error is recoverable
     */
    public function isRecoverable(): bool;

    /**
     * Get suggested recovery action
     */
    public function getRecoveryAction(): ?string;
}