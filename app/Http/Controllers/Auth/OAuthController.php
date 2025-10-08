<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Contracts\Authentication\AuthenticationManagerInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Services\Auth\AuthProviderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class OAuthController extends Controller
{
    private AuthenticationManagerInterface $authManager;

    public function __construct(AuthenticationManagerInterface $authManager)
    {
        $this->authManager = $authManager;
    }

    /**
     * Redirect to authentication provider
     */
    public function redirect(string $provider, Request $request): RedirectResponse
    {
        try {
            Log::info("Authentication redirect requested", [
                'provider' => $provider,
                'protocol' => $this->authManager->getProvider($provider)?->getProtocol()
            ]);

            // Validate provider exists and is configured
            if (!$this->authManager->isProviderReady($provider)) {
                throw new \Exception("Provider {$provider} is not properly configured");
            }

            // Create authentication request from HTTP request
            $authRequest = AuthenticationRequest::fromArray([
                'provider' => $provider,
                'scopes' => $request->input('scopes', []),
                'parameters' => $request->query(),
                'redirect_url' => $request->input('redirect_url'),
                'state' => $request->input('state'),
                'metadata' => [
                    'user_agent' => $request->userAgent(),
                    'ip_address' => $request->ip(),
                    'timestamp' => now()->toISOString(),
                ]
            ]);

            return $this->authManager->initiateAuthentication($provider, $authRequest);

        } catch (\Exception $e) {
            Log::error("Authentication redirect failed", [
                'provider' => $provider,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->route('login')
                ->with('error', "Login dengan {$provider} tidak tersedia saat ini: " . $e->getMessage());
        }
    }

    /**
     * Handle authentication callback
     */
    public function callback(string $provider, Request $request): RedirectResponse
    {
        try {
            Log::info("Authentication callback received", [
                'provider' => $provider,
                'query_params' => $request->query(),
                'has_code' => $request->has('code'),
                'has_saml_response' => $request->has('SAMLResponse'),
                'has_error' => $request->has('error')
            ]);

            // Create authentication request from callback data
            $authRequest = AuthenticationRequest::fromArray([
                'provider' => $provider,
                'parameters' => array_merge($request->query(), $request->input()),
                'headers' => [
                    'user_agent' => $request->userAgent(),
                    'accept_language' => $request->header('Accept-Language'),
                ],
                'metadata' => [
                    'ip_address' => $request->ip(),
                    'timestamp' => now()->toISOString(),
                    'session_id' => session()->getId(),
                ]
            ]);

            // Handle authentication through manager
            $response = $this->authManager->handleAuthentication($provider, $authRequest);

            if (!$response->success) {
                throw new \Exception($response->errorMessage ?? 'Authentication failed');
            }

            // Login user with Laravel Auth
            Auth::login($response->user, true);

            // Store additional session data
            session([
                'login_success' => true,
                'login_provider' => $provider,
                'login_protocol' => $response->protocol,
                'login_timestamp' => now()->toISOString(),
                'user_name' => $response->user->name,
            ]);

            // Flash success message
            session()->flash('login_success_message', $response->getSuccessMessage());

            Log::info("Authentication successful", [
                'provider' => $provider,
                'protocol' => $response->protocol,
                'user_id' => $response->user->id,
                'user_email' => $response->user->email
            ]);

            // Check for custom redirect URL
            $redirectUrl = session()->pull('auth_redirect_url', route('dashboard'));

            return redirect()->to($redirectUrl)
                ->with('success', $response->getSuccessMessage());

        } catch (\Exception $e) {
            Log::error("Authentication callback failed", [
                'provider' => $provider,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => [
                    'query' => $request->query(),
                    'input' => $request->except(['password', 'token'])
                ]
            ]);

            return redirect()->route('login')
                ->with('error', "Login gagal: " . $e->getMessage());
        }
    }

    /**
     * Handle logout (supports both single provider and global logout)
     */
    public function logout(Request $request, ?string $provider = null): RedirectResponse
    {
        $currentProvider = $provider ?? session('login_provider');
        $logoutType = $provider ? 'single' : 'global';

        Log::info('Starting logout process', [
            'type' => $logoutType,
            'user_id' => Auth::id(),
            'session_id' => session()->getId(),
            'current_provider' => $currentProvider,
            'target_provider' => $provider
        ]);

        try {
            // Get logout URL from provider before clearing sessions
            $logoutUrl = null;
            if ($currentProvider) {
                $logoutUrl = $this->authManager->getCurrentLogoutUrl();
            }

            // Perform appropriate logout
            if ($logoutType === 'global') {
                $this->authManager->globalLogout();
            } else {
                $this->authManager->logout();
            }

            // Laravel logout
            Auth::logout();

            // Invalidate and regenerate session
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Log::info('Logout completed successfully', [
                'type' => $logoutType,
                'provider_logout_url' => $logoutUrl ? 'yes' : 'no'
            ]);

            // If provider has specific logout URL (SSO logout), redirect there
            if ($logoutUrl && $request->input('sso_logout', true)) {
                Log::info('Redirecting to provider SSO logout', ['url' => $logoutUrl]);
                return redirect()->away($logoutUrl);
            }

            $message = $logoutType === 'global' 
                ? 'Anda telah berhasil logout dari semua provider.'
                : 'Anda telah berhasil logout.';

            return redirect()->route('login')
                ->with('success', $message);

        } catch (\Exception $e) {
            Log::error('Logout failed', [
                'type' => $logoutType,
                'provider' => $currentProvider,
                'error' => $e->getMessage()
            ]);

            // Force Laravel logout even if provider logout fails
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('warning', 'Logout berhasil, namun ada masalah dengan provider logout: ' . $e->getMessage());
        }
    }

    /**
     * Refresh authentication tokens
     */
    public function refreshToken(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $provider = $request->input('provider') ?? session('login_provider');
            
            if (!$provider) {
                throw new \Exception('No provider specified or found in session');
            }

            Log::info('Token refresh requested', ['provider' => $provider]);

            $response = $this->authManager->refreshCurrentAuthentication();

            if (!$response || !$response->success) {
                throw new \Exception($response?->errorMessage ?? 'Token refresh failed');
            }

            Log::info('Token refreshed successfully', [
                'provider' => $provider,
                'user_id' => $response->user->id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Token refreshed successfully',
                'expires_at' => $response->toArray()['expires_at'] ?? null
            ]);

        } catch (\Exception $e) {
            Log::error('Token refresh failed', ['error' => $e->getMessage()]);
            
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Get authentication status and provider information
     */
    public function status(): \Illuminate\Http\JsonResponse
    {
        try {
            $hasValidSession = $this->authManager->hasAnyValidSession();
            $currentProvider = $this->authManager->getCurrentProvider();
            $sessionUser = $this->authManager->getCurrentSessionUser();
            $isExpired = $this->authManager->isCurrentTokenExpired();

            return response()->json([
                'authenticated' => $hasValidSession && !$isExpired,
                'has_session' => $hasValidSession,
                'is_expired' => $isExpired,
                'provider' => $currentProvider?->getName(),
                'protocol' => $currentProvider?->getProtocol(),
                'user' => $sessionUser?->toArray(),
                'capabilities' => $currentProvider?->getCapabilities() ?? [],
                'session_id' => session()->getId(),
                'laravel_auth' => Auth::check(),
                'laravel_user_id' => Auth::id()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to get authentication status',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get available authentication providers
     */
    public function providers(): \Illuminate\Http\JsonResponse
    {
        try {
            $providers = [];
            
            foreach ($this->authManager->getAvailableProviders() as $providerName) {
                $provider = $this->authManager->getProvider($providerName);
                
                $providers[$providerName] = [
                    'name' => $provider->getName(),
                    'protocol' => $provider->getProtocol(),
                    'configured' => $provider->isConfigured(),
                    'capabilities' => $provider->getCapabilities(),
                    'supported_scopes' => $provider->getSupportedScopes(),
                    'ready' => $this->authManager->isProviderReady($providerName),
                ];
            }

            return response()->json([
                'providers' => $providers,
                'supported_protocols' => $this->authManager->getSupportedProtocols(),
                'total_providers' => count($providers)
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to get provider information',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Validate provider configuration
     */
    public function validateProvider(string $provider): \Illuminate\Http\JsonResponse
    {
        try {
            $validation = $this->authManager->validateProviderConfiguration($provider);
            
            return response()->json([
                'provider' => $provider,
                'valid' => $validation['valid'] ?? false,
                'errors' => $validation['errors'] ?? [],
                'warnings' => $validation['warnings'] ?? [],
                'configuration' => $validation['configuration'] ?? []
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'provider' => $provider,
                'valid' => false,
                'error' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Clear all sessions (debug/admin function)
     */
    public function clearAllSessions(): \Illuminate\Http\JsonResponse
    {
        try {
            Log::info('Manually clearing all provider sessions');
            
            $this->authManager->clearAllSessions();
            
            return response()->json([
                'status' => 'All sessions cleared',
                'remaining_session' => array_keys(session()->all()),
                'timestamp' => now()->toISOString()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to clear all sessions', ['error' => $e->getMessage()]);
            
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get authentication statistics and events
     */
    public function statistics(): \Illuminate\Http\JsonResponse
    {
        try {
            $stats = $this->authManager->getAuthenticationStats();
            $events = $this->authManager->getAuthenticationEvents();

            return response()->json([
                'statistics' => $stats,
                'recent_events' => array_slice($events, -10), // Last 10 events
                'generated_at' => now()->toISOString()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to get authentication statistics',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Handle provider-specific metadata requests (SAML metadata, OIDC discovery, etc.)
     */
    public function metadata(string $provider, Request $request): \Illuminate\Http\Response
    {
        try {
            $authProvider = $this->authManager->getProvider($provider);
            
            if (!$authProvider) {
                abort(404, "Provider {$provider} not found");
            }

            $metadata = $authProvider->getMetadata();
            
            // Handle different metadata types based on protocol
            switch ($authProvider->getProtocol()) {
                case 'saml':
                    if ($request->query('type') === 'sp') {
                        return response($metadata['sp_metadata_xml'] ?? '', 200)
                            ->header('Content-Type', 'application/samlmetadata+xml');
                    }
                    break;
                    
                case 'oidc':
                    return response()->json($metadata);
                    
                default:
                    return response()->json($metadata);
            }

            return response()->json($metadata);

        } catch (\Exception $e) {
            Log::error('Metadata request failed', [
                'provider' => $provider,
                'error' => $e->getMessage()
            ]);
            
            abort(500, 'Failed to generate metadata');
        }
    }
}