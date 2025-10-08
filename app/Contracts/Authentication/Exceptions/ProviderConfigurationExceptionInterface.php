<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Exception for provider configuration errors
 */
interface ProviderConfigurationExceptionInterface extends AuthenticationExceptionInterface
{
    /**
     * Get missing configuration keys
     */
    public function getMissingConfigurationKeys(): array;

    /**
     * Get invalid configuration values
     */
    public function getInvalidConfigurationValues(): array;

    /**
     * Get configuration validation errors
     */
    public function getConfigurationErrors(): array;
}