<?php

namespace App\Services\Authentication\Examples;

use App\Contracts\Authentication\Protocols\OidcProviderInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Contracts\Authentication\Data\OidcConfiguration;
use App\Contracts\Authentication\Data\OidcTokenResponse;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Microsoft Azure AD provider implementation using OIDC
 * 
 * This provider implements Microsoft Azure AD authentication using OpenID Connect.
 * Supports both single-tenant and multi-tenant applications.
 */
class AzureAdOidcProvider implements OidcProviderInterface
{
    private array $config;
    private ?OidcConfiguration $oidcConfig = null;

    public function __construct(array $config)
    {
        $this->config = array_merge([
            'tenant' => 'common', // Default to multi-tenant
            'version' => 'v2.0',   // Use v2.0 endpoint by default
            'scopes' => ['openid', 'profile', 'email', 'User.Read'],
        ], $config);
    }

    public function getName(): string
    {
        return $this->config['name'] ?? 'azure-ad';
    }

    public function getProtocol(): string
    {
        return 'oidc';
    }

    public function getConfiguration(): array
    {
        return $this->config;
    }

    public function isConfigured(): bool
    {
        $required = ['tenant', 'client_id', 'client_secret', 'redirect_uri'];
        
        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }
        
        return true;
    }

    public function getDiscoveryDocument(): array
    {
        $tenant = $this->config['tenant'];
        $version = $this->config['version'];
        $discoveryUrl = "https://login.microsoftonline.com/{$tenant}/{$version}/.well-known/openid_configuration";
        
        $response = Http::get($discoveryUrl);
        
        if (!$response->successful()) {
            throw new \Exception("Failed to fetch Azure AD discovery document from {$discoveryUrl}");
        }
        
        return $response->json();
    }

    public function getOidcConfiguration(): OidcConfiguration
    {
        if (!$this->oidcConfig) {
            $discovery = $this->getDiscoveryDocument();
            $this->oidcConfig = OidcConfiguration::fromDiscoveryDocument($discovery);
        }
        
        return $this->oidcConfig;
    }

    public function redirect(?AuthenticationRequest $request = null): RedirectResponse
    {
        $config = $this->getOidcConfiguration();
        $pkce = $this->generatePkceChallenge();
        
        // Store PKCE verifier and state in session
        session([
            'azure_code_verifier' => $pkce['code_verifier'],
            'azure_state' => $pkce['state'],
            'azure_nonce' => $pkce['nonce'],
        ]);
        
        $scopes = $request?->scopes ?? $this->config['scopes'];
        
        $params = [
            'client_id' => $this->config['client_id'],
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'redirect_uri' => $this->config['redirect_uri'],
            'state' => $pkce['state'],
            'nonce' => $pkce['nonce'],
            'code_challenge' => $pkce['code_challenge'],
            'code_challenge_method' => 'S256',
            'response_mode' => 'query',
        ];
        
        // Add Azure AD specific parameters
        if (isset($this->config['domain_hint'])) {
            $params['domain_hint'] = $this->config['domain_hint'];
        }
        
        if (isset($this->config['login_hint'])) {
            $params['login_hint'] = $this->config['login_hint'];
        }
        
        if ($request?->getParameter('force_login')) {
            $params['prompt'] = 'login';
        }
        
        $authUrl = $config->authorizationEndpoint . '?' . http_build_query($params);
        
        Log::info('Azure AD redirect initiated', [
            'provider' => $this->getName(),
            'tenant' => $this->config['tenant'],
            'scopes' => $scopes
        ]);
        
        return redirect()->away($authUrl);
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        try {
            $code = request()->query('code');
            $state = request()->query('state');
            $error = request()->query('error');
            
            // Check for Azure AD errors
            if ($error) {
                $errorDescription = request()->query('error_description');
                throw new \Exception("Azure AD error: {$error} - {$errorDescription}");
            }
            
            // Validate state
            if ($state !== session('azure_state')) {
                throw new \Exception('Invalid state parameter');
            }
            
            // Exchange code for tokens
            $tokenResponse = $this->exchangeCodeForTokens(
                $code,
                session('azure_code_verifier')
            );
            
            // Validate and decode ID token
            $idTokenClaims = $this->validateIdToken($tokenResponse->idToken);
            
            // Get additional user info from Microsoft Graph API
            $userInfo = $this->getUserInfoFromGraph($tokenResponse->accessToken);
            
            // Merge ID token claims with Graph API data
            $combinedUserData = array_merge($idTokenClaims, $userInfo);
            $userData = UserData::fromArray($combinedUserData, $this->getName());
            
            // Create or get user
            $user = $this->getOrCreateUser($userData);
            
            // Store session data
            session([
                'auth_provider' => $this->getName(),
                'auth_protocol' => $this->getProtocol(),
                'azure_access_token' => $tokenResponse->accessToken,
                'azure_refresh_token' => $tokenResponse->refreshToken,
                'azure_id_token' => $tokenResponse->idToken,
                'azure_token_expires_at' => $tokenResponse->getExpirationTimestamp(),
                'azure_tenant_id' => $idTokenClaims['tid'] ?? null,
                'azure_object_id' => $idTokenClaims['oid'] ?? null,
                'user_data' => $userData->toArray(),
            ]);
            
            Log::info('Azure AD authentication successful', [
                'provider' => $this->getName(),
                'user_id' => $user->id,
                'tenant_id' => $idTokenClaims['tid'] ?? null,
                'upn' => $idTokenClaims['upn'] ?? null
            ]);
            
            return AuthenticationResponse::success(
                $user,
                $userData,
                $this->getName(),
                $this->getProtocol(),
                [
                    'access_token' => $tokenResponse->accessToken,
                    'refresh_token' => $tokenResponse->refreshToken,
                    'id_token' => $tokenResponse->idToken,
                    'expires_at' => $tokenResponse->getExpirationTimestamp(),
                    'scopes' => $tokenResponse->scopes,
                    'tenant_id' => $idTokenClaims['tid'] ?? null,
                    'message' => 'Successfully authenticated via Azure AD'
                ]
            );
            
        } catch (\Exception $e) {
            Log::error('Azure AD authentication failed', [
                'provider' => $this->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'azure_ad_authentication_failed',
                $e->getMessage(),
                $this->getName(),
                $this->getProtocol()
            );
        }
    }

    public function exchangeCodeForTokens(string $authorizationCode, string $codeVerifier = null): OidcTokenResponse
    {
        $config = $this->getOidcConfiguration();
        
        $params = [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'code' => $authorizationCode,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->config['redirect_uri'],
        ];
        
        if ($codeVerifier) {
            $params['code_verifier'] = $codeVerifier;
        }
        
        $response = Http::asForm()
            ->withHeaders(['Accept' => 'application/json'])
            ->post($config->tokenEndpoint, $params);
        
        if (!$response->successful()) {
            $error = $response->json();
            throw new \Exception('Failed to exchange authorization code: ' . ($error['error_description'] ?? 'Unknown error'));
        }
        
        return OidcTokenResponse::fromArray($response->json());
    }

    public function validateIdToken(string $idToken): array
    {
        // In a production implementation, you would:
        // 1. Validate the signature using JWKS
        // 2. Validate issuer, audience, expiration
        // 3. Validate nonce
        
        // For now, just decode the JWT payload (base64 decode middle part)
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new \Exception('Invalid ID token format');
        }
        
        $payload = json_decode(base64_decode(str_pad(strtr($parts[1], '-_', '+/'), strlen($parts[1]) % 4, '=')), true);
        
        if (!$payload) {
            throw new \Exception('Failed to decode ID token');
        }
        
        // Basic validation
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new \Exception('ID token has expired');
        }
        
        if (isset($payload['nonce']) && $payload['nonce'] !== session('azure_nonce')) {
            throw new \Exception('Invalid nonce in ID token');
        }
        
        return $payload;
    }

    public function getUserInfo(string $accessToken): array
    {
        return $this->getUserInfoFromGraph($accessToken);
    }

    private function getUserInfoFromGraph(string $accessToken): array
    {
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
            'Accept' => 'application/json',
        ])->get('https://graph.microsoft.com/v1.0/me');
        
        if (!$response->successful()) {
            Log::warning('Failed to get user info from Microsoft Graph', [
                'status' => $response->status(),
                'response' => $response->body()
            ]);
            return [];
        }
        
        $graphData = $response->json();
        
        // Also get user's photo if available
        $photoResponse = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
        ])->get('https://graph.microsoft.com/v1.0/me/photo/$value');
        
        $photoUrl = null;
        if ($photoResponse->successful()) {
            // In a real implementation, you'd store this blob somewhere
            $photoUrl = 'data:image/jpeg;base64,' . base64_encode($photoResponse->body());
        }
        
        return [
            'id' => $graphData['id'] ?? null,
            'email' => $graphData['mail'] ?? $graphData['userPrincipalName'] ?? null,
            'name' => $graphData['displayName'] ?? null,
            'first_name' => $graphData['givenName'] ?? null,
            'last_name' => $graphData['surname'] ?? null,
            'job_title' => $graphData['jobTitle'] ?? null,
            'office_location' => $graphData['officeLocation'] ?? null,
            'mobile_phone' => $graphData['mobilePhone'] ?? null,
            'business_phones' => $graphData['businessPhones'] ?? [],
            'preferred_language' => $graphData['preferredLanguage'] ?? null,
            'picture' => $photoUrl,
            'department' => $graphData['department'] ?? null,
            'company_name' => $graphData['companyName'] ?? null,
        ];
    }

    public function generatePkceChallenge(): array
    {
        $codeVerifier = bin2hex(random_bytes(32));
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        
        return [
            'code_verifier' => $codeVerifier,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
            'nonce' => $nonce,
        ];
    }

    public function refreshAccessToken(): ?OidcTokenResponse
    {
        $refreshToken = session('azure_refresh_token');
        
        if (!$refreshToken) {
            return null;
        }
        
        $config = $this->getOidcConfiguration();
        
        $params = [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ];
        
        $response = Http::asForm()->post($config->tokenEndpoint, $params);
        
        if (!$response->successful()) {
            return null;
        }
        
        $tokenResponse = OidcTokenResponse::fromArray($response->json());
        
        // Update session
        session([
            'azure_access_token' => $tokenResponse->accessToken,
            'azure_refresh_token' => $tokenResponse->refreshToken ?? $refreshToken,
            'azure_token_expires_at' => $tokenResponse->getExpirationTimestamp(),
        ]);
        
        return $tokenResponse;
    }

    public function getLogoutUrl(): ?string
    {
        $tenant = $this->config['tenant'];
        $version = $this->config['version'];
        
        $params = [
            'post_logout_redirect_uri' => $this->config['post_logout_redirect_uri'] ?? url('/'),
        ];
        
        if ($idToken = session('azure_id_token')) {
            $params['id_token_hint'] = $idToken;
        }
        
        $logoutUrl = "https://login.microsoftonline.com/{$tenant}/{$version}/oauth2/logout";
        
        return $logoutUrl . '?' . http_build_query($params);
    }

    public function logout(): void
    {
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'azure_access_token',
            'azure_refresh_token',
            'azure_id_token',
            'azure_token_expires_at',
            'azure_tenant_id',
            'azure_object_id',
            'user_data',
            'azure_code_verifier',
            'azure_state',
            'azure_nonce',
        ]);
    }

    public function clearSession(): void
    {
        $this->logout();
    }

    public function validateAuthentication(): bool
    {
        return $this->hasValidSession() && !$this->isTokenExpired();
    }

    public function hasValidSession(): bool
    {
        return session('auth_provider') === $this->getName() &&
               session('azure_access_token') !== null;
    }

    public function isTokenExpired(): bool
    {
        $expiresAt = session('azure_token_expires_at');
        return $expiresAt && $expiresAt <= time();
    }

    public function getSessionUser(): ?UserData
    {
        $userData = session('user_data');
        return $userData ? UserData::fromArray($userData, $this->getName()) : null;
    }

    public function getOrCreateUser(UserData $userData): User
    {
        $email = $userData->email;
        $objectId = session('azure_object_id');
        
        // Try to find user by email or Azure object ID
        $user = User::where('email', $email)
            ->orWhere('azure_object_id', $objectId)
            ->first();
        
        if (!$user) {
            $user = User::create([
                'name' => $userData->getDisplayName(),
                'email' => $email,
                'azure_object_id' => $objectId,
                'azure_tenant_id' => session('azure_tenant_id'),
                'email_verified_at' => now(), // Azure AD users are pre-verified
            ]);
        } else {
            // Update Azure IDs if not set
            $user->update([
                'azure_object_id' => $objectId ?? $user->azure_object_id,
                'azure_tenant_id' => session('azure_tenant_id') ?? $user->azure_tenant_id,
            ]);
        }
        
        return $user;
    }

    public function refreshAuthentication(): ?AuthenticationResponse
    {
        $tokenResponse = $this->refreshAccessToken();
        
        if (!$tokenResponse) {
            return null;
        }
        
        $userData = $this->getSessionUser();
        $user = User::find($userData?->id);
        
        if (!$user || !$userData) {
            return null;
        }
        
        return AuthenticationResponse::success(
            $user,
            $userData,
            $this->getName(),
            $this->getProtocol(),
            [
                'access_token' => $tokenResponse->accessToken,
                'refresh_token' => $tokenResponse->refreshToken,
                'expires_at' => $tokenResponse->getExpirationTimestamp(),
                'message' => 'Token refreshed successfully'
            ]
        );
    }

    // Implement remaining interface methods
    public function getIdToken(): ?string { return session('azure_id_token'); }
    public function getAccessToken(): ?string { return session('azure_access_token'); }
    public function getRefreshToken(): ?string { return session('azure_refresh_token'); }
    
    public function introspectToken(string $token): array
    {
        // Azure AD doesn't have a standard introspection endpoint
        // You would validate JWT locally or use Graph API
        return [];
    }
    
    public function revokeToken(string $token, string $tokenTypeHint = 'access_token'): bool
    {
        // Azure AD doesn't have a revocation endpoint
        // Tokens expire naturally
        return true;
    }
    
    public function getSupportedResponseTypes(): array
    {
        return ['code', 'id_token', 'token'];
    }
    
    public function getSupportedGrantTypes(): array
    {
        return ['authorization_code', 'refresh_token', 'client_credentials'];
    }
    
    public function getSupportedSigningAlgorithms(): array
    {
        return ['RS256'];
    }
    
    public function requiresPkce(): bool
    {
        return true; // Azure AD strongly recommends PKCE
    }
    
    public function getMetadata(): array
    {
        return $this->getDiscoveryDocument();
    }
    
    public function getSupportedScopes(): array
    {
        return [
            'openid', 'profile', 'email', 'offline_access',
            'User.Read', 'User.ReadBasic.All', 'Directory.Read.All'
        ];
    }
    
    public function getCapabilities(): array
    {
        return [
            'sso' => true,
            'slo' => true,
            'token_refresh' => true,
            'pkce' => true,
            'multi_tenant' => $this->config['tenant'] === 'common',
            'graph_api' => true,
        ];
    }
}