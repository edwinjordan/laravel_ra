<?php

namespace App\Contracts\Authentication;

/**
 * Factory interface for creating authentication providers
 */
interface AuthenticationProviderFactoryInterface
{
    /**
     * Create authentication provider instance
     */
    public function create(string $providerName, array $configuration): AuthenticationProviderInterface;

    /**
     * Check if provider type is supported
     */
    public function supports(string $providerType): bool;

    /**
     * Get supported provider types
     */
    public function getSupportedTypes(): array;

    /**
     * Validate provider configuration
     */
    public function validateConfiguration(string $providerType, array $configuration): array;

    /**
     * Get default configuration template for provider type
     */
    public function getConfigurationTemplate(string $providerType): array;

    /**
     * Get required configuration keys for provider type
     */
    public function getRequiredConfigurationKeys(string $providerType): array;
}

/**
 * Registry interface for authentication providers
 */
interface AuthenticationProviderRegistryInterface
{
    /**
     * Register provider factory
     */
    public function registerFactory(string $providerType, AuthenticationProviderFactoryInterface $factory): void;

    /**
     * Get provider factory
     */
    public function getFactory(string $providerType): ?AuthenticationProviderFactoryInterface;

    /**
     * Get all registered factories
     */
    public function getFactories(): array;

    /**
     * Register provider instance
     */
    public function registerProvider(string $name, AuthenticationProviderInterface $provider): void;

    /**
     * Get provider instance
     */
    public function getProvider(string $name): ?AuthenticationProviderInterface;

    /**
     * Get all registered providers
     */
    public function getProviders(): array;

    /**
     * Create provider from configuration
     */
    public function createProvider(string $name, string $type, array $configuration): AuthenticationProviderInterface;

    /**
     * Check if provider is registered
     */
    public function hasProvider(string $name): bool;

    /**
     * Remove provider
     */
    public function removeProvider(string $name): void;

    /**
     * Get providers by type/protocol
     */
    public function getProvidersByType(string $type): array;

    /**
     * Get provider configurations for export
     */
    public function exportConfigurations(): array;

    /**
     * Import provider configurations
     */
    public function importConfigurations(array $configurations): void;
}