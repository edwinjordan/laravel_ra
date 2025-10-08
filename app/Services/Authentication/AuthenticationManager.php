<?php

namespace App\Services\Authentication;

use App\Contracts\Authentication\AuthenticationManagerInterface;
use App\Contracts\Authentication\AuthenticationProviderInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Concrete implementation of AuthenticationManagerInterface
 * 
 * This class manages multiple authentication providers and provides
 * a unified interface for authentication operations.
 */
class AuthenticationManager implements AuthenticationManagerInterface
{
    private array $providers = [];
    private array $events = [];
    private array $stats = [
        'total_logins' => 0,
        'failed_logins' => 0,
        'active_sessions' => 0,
        'providers_used' => [],
    ];

    public function registerProvider(string $name, AuthenticationProviderInterface $provider): void
    {
        $this->providers[$name] = $provider;
        
        Log::info('Authentication provider registered', [
            'name' => $name,
            'protocol' => $provider->getProtocol(),
            'configured' => $provider->isConfigured()
        ]);

        $this->recordEvent('provider_registered', [
            'provider' => $name,
            'protocol' => $provider->getProtocol()
        ]);
    }

    public function getProvider(string $name): ?AuthenticationProviderInterface
    {
        return $this->providers[$name] ?? null;
    }

    public function getProviders(): array
    {
        return $this->providers;
    }

    public function getAvailableProviders(): array
    {
        return array_keys($this->providers);
    }

    public function getProvidersByProtocol(string $protocol): array
    {
        return array_filter($this->providers, function ($provider) use ($protocol) {
            return $provider->getProtocol() === $protocol;
        });
    }

    public function detectProvider(?AuthenticationRequest $request = null): ?AuthenticationProviderInterface
    {
        if (!$request) {
            return $this->getCurrentProvider();
        }

        // Try to detect from request parameters
        if ($request->provider) {
            return $this->getProvider($request->provider);
        }

        // Try to detect from current session
        $sessionProvider = session('auth_provider');
        if ($sessionProvider) {
            return $this->getProvider($sessionProvider);
        }

        return null;
    }

    public function getCurrentProvider(): ?AuthenticationProviderInterface
    {
        $providerName = session('auth_provider');
        return $providerName ? $this->getProvider($providerName) : null;
    }

    public function hasAnyValidSession(): bool
    {
        foreach ($this->providers as $provider) {
            if ($provider->hasValidSession() && !$provider->isTokenExpired()) {
                return true;
            }
        }
        return false;
    }

    public function getCurrentSessionUser(): ?UserData
    {
        $currentProvider = $this->getCurrentProvider();
        return $currentProvider?->getSessionUser();
    }

    public function getCurrentUser(): ?User
    {
        $userData = $this->getCurrentSessionUser();
        if (!$userData) {
            return null;
        }

        // Find user by email or provider-specific ID
        return User::where('email', $userData->email)
            ->orWhere('provider_user_id', $userData->id)
            ->first();
    }

    public function getCurrentLogoutUrl(): ?string
    {
        $currentProvider = $this->getCurrentProvider();
        return $currentProvider?->getLogoutUrl();
    }

    public function isCurrentTokenExpired(): bool
    {
        $currentProvider = $this->getCurrentProvider();
        return $currentProvider ? $currentProvider->isTokenExpired() : true;
    }

    public function clearAllSessions(): void
    {
        foreach ($this->providers as $provider) {
            try {
                $provider->clearSession();
            } catch (\Exception $e) {
                Log::warning('Failed to clear session for provider', [
                    'provider' => $provider->getName(),
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Clear session data
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'login_provider',
            'login_success',
            'login_timestamp',
            'user_name',
        ]);

        $this->recordEvent('all_sessions_cleared');
        Log::info('All authentication sessions cleared');
    }

    public function clearProviderSession(string $providerName): void
    {
        $provider = $this->getProvider($providerName);
        if ($provider) {
            $provider->clearSession();
            
            // If this is the current provider, clear session reference
            if (session('auth_provider') === $providerName) {
                session()->forget(['auth_provider', 'auth_protocol']);
            }

            $this->recordEvent('provider_session_cleared', ['provider' => $providerName]);
            Log::info('Provider session cleared', ['provider' => $providerName]);
        }
    }

    public function refreshCurrentAuthentication(): ?AuthenticationResponse
    {
        $currentProvider = $this->getCurrentProvider();
        
        if (!$currentProvider) {
            return null;
        }

        try {
            $response = $currentProvider->refreshAuthentication();
            
            if ($response && $response->success) {
                $this->recordEvent('authentication_refreshed', [
                    'provider' => $currentProvider->getName(),
                    'user_id' => $response->user->id
                ]);
            }
            
            return $response;
            
        } catch (\Exception $e) {
            Log::error('Authentication refresh failed', [
                'provider' => $currentProvider->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'refresh_failed',
                $e->getMessage(),
                $currentProvider->getName(),
                $currentProvider->getProtocol()
            );
        }
    }

    public function getAuthenticationStats(): array
    {
        $this->stats['active_sessions'] = $this->countActiveSessions();
        return $this->stats;
    }

    public function getSupportedProtocols(): array
    {
        $protocols = [];
        foreach ($this->providers as $provider) {
            $protocol = $provider->getProtocol();
            if (!in_array($protocol, $protocols)) {
                $protocols[] = $protocol;
            }
        }
        return $protocols;
    }

    public function supportsProtocol(string $protocol): bool
    {
        return in_array($protocol, $this->getSupportedProtocols());
    }

    public function getProviderConfigurations(): array
    {
        $configurations = [];
        
        foreach ($this->providers as $name => $provider) {
            $configurations[$name] = [
                'name' => $provider->getName(),
                'protocol' => $provider->getProtocol(),
                'configured' => $provider->isConfigured(),
                'capabilities' => $provider->getCapabilities(),
                'scopes' => $provider->getSupportedScopes(),
            ];
        }
        
        return $configurations;
    }

    public function validateProviderConfiguration(string $providerName): array
    {
        $provider = $this->getProvider($providerName);
        
        if (!$provider) {
            return [
                'valid' => false,
                'errors' => ["Provider '{$providerName}' not found"],
                'warnings' => [],
                'configuration' => []
            ];
        }

        $errors = [];
        $warnings = [];
        
        // Basic validation
        if (!$provider->isConfigured()) {
            $errors[] = 'Provider is not properly configured';
        }

        // Protocol-specific validation
        try {
            $config = $provider->getConfiguration();
            
            switch ($provider->getProtocol()) {
                case 'oidc':
                    if (empty($config['issuer'])) {
                        $errors[] = 'OIDC issuer is required';
                    }
                    if (empty($config['client_id'])) {
                        $errors[] = 'Client ID is required';
                    }
                    break;
                    
                case 'saml':
                    if (empty($config['entity_id'])) {
                        $errors[] = 'SAML entity ID is required';
                    }
                    if (empty($config['sso_url'])) {
                        $errors[] = 'SSO URL is required';
                    }
                    break;
                    
                case 'oauth2':
                    if (empty($config['client_id'])) {
                        $errors[] = 'Client ID is required';
                    }
                    if (empty($config['client_secret'])) {
                        $errors[] = 'Client secret is required';
                    }
                    break;
            }

            // Check for common security recommendations
            if (isset($config['client_secret']) && strlen($config['client_secret']) < 32) {
                $warnings[] = 'Client secret should be at least 32 characters long';
            }

        } catch (\Exception $e) {
            $errors[] = 'Configuration validation failed: ' . $e->getMessage();
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
            'configuration' => $provider->getConfiguration()
        ];
    }

    public function getProviderCapabilities(string $providerName): array
    {
        $provider = $this->getProvider($providerName);
        return $provider ? $provider->getCapabilities() : [];
    }

    public function initiateAuthentication(string $providerName, ?AuthenticationRequest $request = null): RedirectResponse
    {
        $provider = $this->getProvider($providerName);
        
        if (!$provider) {
            throw new \Exception("Provider '{$providerName}' not found");
        }

        if (!$provider->isConfigured()) {
            throw new \Exception("Provider '{$providerName}' is not properly configured");
        }

        $this->recordEvent('authentication_initiated', [
            'provider' => $providerName,
            'protocol' => $provider->getProtocol()
        ]);

        return $provider->redirect($request);
    }

    public function handleAuthentication(string $providerName, ?AuthenticationRequest $request = null): AuthenticationResponse
    {
        $provider = $this->getProvider($providerName);
        
        if (!$provider) {
            throw new \Exception("Provider '{$providerName}' not found");
        }

        try {
            $response = $provider->handleCallback($request);
            
            if ($response->success) {
                $this->stats['total_logins']++;
                $this->stats['providers_used'][$providerName] = ($this->stats['providers_used'][$providerName] ?? 0) + 1;
                
                $this->recordEvent('authentication_successful', [
                    'provider' => $providerName,
                    'protocol' => $response->protocol,
                    'user_id' => $response->user->id
                ]);
            } else {
                $this->stats['failed_logins']++;
                
                $this->recordEvent('authentication_failed', [
                    'provider' => $providerName,
                    'error' => $response->errorMessage
                ]);
            }
            
            return $response;
            
        } catch (\Exception $e) {
            $this->stats['failed_logins']++;
            
            $this->recordEvent('authentication_error', [
                'provider' => $providerName,
                'error' => $e->getMessage()
            ]);
            
            throw $e;
        }
    }

    public function logout(): void
    {
        $currentProvider = $this->getCurrentProvider();
        
        if ($currentProvider) {
            $currentProvider->logout();
            
            $this->recordEvent('logout', [
                'provider' => $currentProvider->getName()
            ]);
        }
        
        // Clear general session data
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'login_provider',
            'login_success',
            'login_timestamp',
            'user_name',
        ]);
    }

    public function globalLogout(): void
    {
        $this->clearAllSessions();
        $this->recordEvent('global_logout');
    }

    public function getAuthenticationEvents(): array
    {
        return $this->events;
    }

    public function isProviderReady(string $providerName): bool
    {
        $provider = $this->getProvider($providerName);
        return $provider && $provider->isConfigured();
    }

    /**
     * Record authentication event for auditing
     */
    private function recordEvent(string $event, array $data = []): void
    {
        $this->events[] = [
            'event' => $event,
            'data' => $data,
            'timestamp' => now()->toISOString(),
            'session_id' => session()->getId(),
            'ip_address' => request()->ip(),
        ];

        // Keep only last 100 events in memory
        if (count($this->events) > 100) {
            $this->events = array_slice($this->events, -100);
        }
    }

    /**
     * Count active sessions across all providers
     */
    private function countActiveSessions(): int
    {
        $count = 0;
        foreach ($this->providers as $provider) {
            if ($provider->hasValidSession() && !$provider->isTokenExpired()) {
                $count++;
            }
        }
        return $count;
    }
}