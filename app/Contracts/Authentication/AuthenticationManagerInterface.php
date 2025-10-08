<?php

namespace App\Contracts\Authentication;

use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Authentication Manager interface for managing multiple authentication providers
 * 
 * This interface defines the contract for managing multiple authentication providers,
 * handling provider discovery, session management, and unified authentication operations.
 */
interface AuthenticationManagerInterface
{
    /**
     * Register an authentication provider
     */
    public function registerProvider(string $name, AuthenticationProviderInterface $provider): void;

    /**
     * Get a registered authentication provider by name
     */
    public function getProvider(string $name): ?AuthenticationProviderInterface;

    /**
     * Get all registered providers
     */
    public function getProviders(): array;

    /**
     * Get available provider names
     */
    public function getAvailableProviders(): array;

    /**
     * Get providers by protocol type
     */
    public function getProvidersByProtocol(string $protocol): array;

    /**
     * Detect authentication provider from request
     */
    public function detectProvider(?AuthenticationRequest $request = null): ?AuthenticationProviderInterface;

    /**
     * Get current active authentication provider
     */
    public function getCurrentProvider(): ?AuthenticationProviderInterface;

    /**
     * Check if any provider has a valid session
     */
    public function hasAnyValidSession(): bool;

    /**
     * Get current session user from active provider
     */
    public function getCurrentSessionUser(): ?UserData;

    /**
     * Get current Laravel user
     */
    public function getCurrentUser(): ?User;

    /**
     * Get logout URL from current provider
     */
    public function getCurrentLogoutUrl(): ?string;

    /**
     * Check if current authentication is expired
     */
    public function isCurrentTokenExpired(): bool;

    /**
     * Clear all provider sessions
     */
    public function clearAllSessions(): void;

    /**
     * Clear session for specific provider
     */
    public function clearProviderSession(string $providerName): void;

    /**
     * Refresh current authentication if supported
     */
    public function refreshCurrentAuthentication(): ?AuthenticationResponse;

    /**
     * Get authentication statistics
     */
    public function getAuthenticationStats(): array;

    /**
     * Get supported authentication protocols
     */
    public function getSupportedProtocols(): array;

    /**
     * Check if a protocol is supported
     */
    public function supportsProtocol(string $protocol): bool;

    /**
     * Get provider configuration for frontend
     */
    public function getProviderConfigurations(): array;

    /**
     * Validate provider configuration
     */
    public function validateProviderConfiguration(string $providerName): array;

    /**
     * Get provider capabilities
     */
    public function getProviderCapabilities(string $providerName): array;

    /**
     * Initialize authentication flow for provider
     */
    public function initiateAuthentication(string $providerName, ?AuthenticationRequest $request = null): RedirectResponse;

    /**
     * Handle authentication callback for provider
     */
    public function handleAuthentication(string $providerName, ?AuthenticationRequest $request = null): AuthenticationResponse;

    /**
     * Perform logout from current provider
     */
    public function logout(): void;

    /**
     * Perform logout from all providers (global logout)
     */
    public function globalLogout(): void;

    /**
     * Get authentication events/logs
     */
    public function getAuthenticationEvents(): array;

    /**
     * Check if provider is ready for production use
     */
    public function isProviderReady(string $providerName): bool;
}