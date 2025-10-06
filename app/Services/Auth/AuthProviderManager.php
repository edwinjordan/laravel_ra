<?php

namespace App\Services\Auth;

use App\Contracts\AuthProviderInterface;
use App\Services\Auth\GoogleAuthProvider;
use App\Services\Auth\ZitadelAuthProvider;
use Illuminate\Support\Facades\Log;

class AuthProviderManager
{
    private array $providers = [];

    public function __construct()
    {
        $this->providers = [
            'google' => app(GoogleAuthProvider::class),
            'zitadel' => app(ZitadelAuthProvider::class),
        ];
    }

    /**
     * Get provider instance by name
     */
    public function getProvider(string $provider): AuthProviderInterface
    {
        if (!isset($this->providers[$provider])) {
            throw new \InvalidArgumentException("Provider '{$provider}' not supported");
        }

        return $this->providers[$provider];
    }

    /**
     * Get all available providers
     */
    public function getAvailableProviders(): array
    {
        return array_keys($this->providers);
    }

    /**
     * Get current active provider from session
     */
    public function getCurrentProvider(): ?AuthProviderInterface
    {
        $providerName = session('login_provider');
        
        if (!$providerName || !isset($this->providers[$providerName])) {
            return null;
        }

        return $this->providers[$providerName];
    }

    /**
     * Check if any provider has valid session
     */
    public function hasAnyValidSession(): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->hasValidSession()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clear all provider sessions
     */
    public function clearAllSessions(): void
    {
        foreach ($this->providers as $provider) {
            try {
                $provider->clearSession();
            } catch (\Exception $e) {
                Log::warning("Failed to clear session for provider {$provider->getProviderName()}", [
                    'error' => $e->getMessage()
                ]);
            }
        }

        Log::info('All provider sessions cleared');
    }

    /**
     * Get session data from current provider
     */
    public function getCurrentSessionUser(): ?array
    {
        $currentProvider = $this->getCurrentProvider();
        
        if (!$currentProvider) {
            return null;
        }

        return $currentProvider->getSessionUser();
    }

    /**
     * Check if current provider token is expired
     */
    public function isCurrentTokenExpired(): bool
    {
        $currentProvider = $this->getCurrentProvider();
        
        if (!$currentProvider) {
            return true;
        }

        return $currentProvider->isTokenExpired();
    }

    /**
     * Get logout URL from current provider
     */
    public function getCurrentLogoutUrl(): ?string
    {
        $currentProvider = $this->getCurrentProvider();
        
        if (!$currentProvider) {
            return null;
        }

        return $currentProvider->getLogoutUrl();
    }

    /**
     * Register a new provider
     */
    public function registerProvider(string $name, AuthProviderInterface $provider): void
    {
        $this->providers[$name] = $provider;
    }
}