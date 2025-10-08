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
 * Example OIDC provider implementation using the new contracts
 * 
 * This is a reference implementation showing how to implement
 * the OIDC provider interface for a generic OIDC provider.
 */
class ExampleOidcProvider implements OidcProviderInterface
{
    private array $config;
    private ?OidcConfiguration $oidcConfig = null;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function getName(): string
    {
        return $this->config['name'] ?? 'example-oidc';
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
        $required = ['issuer', 'client_id', 'client_secret', 'redirect_uri'];
        
        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }
        
        return true;
    }

    public function getDiscoveryDocument(): array
    {
        $discoveryUrl = rtrim($this->config['issuer'], '/') . '/.well-known/openid-configuration';
        
        $response = Http::get($discoveryUrl);
        
        if (!$response->successful()) {
            throw new \Exception("Failed to fetch OIDC discovery document from {$discoveryUrl}");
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
            'oidc_code_verifier' => $pkce['code_verifier'],
            'oidc_state' => $pkce['state'],
            'oidc_nonce' => $pkce['nonce'],
        ]);
       
        $params = [
            'client_id' => $this->config['client_id'],
            'response_type' => 'code',
            'scope' => 'openid email profile urn:zitadel:iam:org:project:roles',
            'redirect_uri' => $this->config['redirect_uri'],
            'state' => $pkce['state'],
            'nonce' => $pkce['nonce'],
            'code_challenge' => $pkce['code_challenge'],
            'code_challenge_method' => 'S256',
        ];
        
        $authUrl = $config->authorizationEndpoint . '?' . http_build_query($params);
      
        Log::info('OIDC redirect initiated', [
            'provider' => $this->getName(),
            'auth_url' => $authUrl
        ]);
        
        return redirect()->away($authUrl);
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        try {
            $code = request()->query('code');
            $state = request()->query('state');
            
            // Validate state
            if ($state !== session('oidc_state')) {
                throw new \Exception('Invalid state parameter');
            }
            
            // Exchange code for tokens
            $tokenResponse = $this->exchangeCodeForTokens(
                $code,
                session('oidc_code_verifier')
            );
            
            // Get user info
            $userInfo = $this->getUserInfo($tokenResponse->accessToken);
            $userData = UserData::fromArray($userInfo, $this->getName());
            
            // Create or get user
            $user = $this->getOrCreateUser($userData);
            
            // Store session data
            session([
                'auth_provider' => $this->getName(),
                'auth_protocol' => $this->getProtocol(),
                'access_token' => $tokenResponse->accessToken,
                'refresh_token' => $tokenResponse->refreshToken,
                'id_token' => $tokenResponse->idToken,
                'token_expires_at' => $tokenResponse->getExpirationTimestamp(),
                'user_data' => $userData->toArray(),
            ]);
            
            Log::info('OIDC authentication successful', [
                'provider' => $this->getName(),
                'user_id' => $user->id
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
                    'message' => 'Successfully authenticated via OIDC'
                ]
            );
            
        } catch (\Exception $e) {
            Log::error('OIDC authentication failed', [
                'provider' => $this->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'oidc_authentication_failed',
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
            'grant_type' => 'authorization_code',
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'code' => $authorizationCode,
            'redirect_uri' => $this->config['redirect_uri'],
        ];
        
        if ($codeVerifier) {
            $params['code_verifier'] = $codeVerifier;
        }
        
        $response = Http::asForm()->post($config->tokenEndpoint, $params);
        
        if (!$response->successful()) {
            throw new \Exception('Failed to exchange authorization code for tokens');
        }
        
        return OidcTokenResponse::fromArray($response->json());
    }

    public function getUserInfo(string $accessToken): array
    {
        $config = $this->getOidcConfiguration();
        
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
        ])->get($config->userinfoEndpoint);
        
        if (!$response->successful()) {
            throw new \Exception('Failed to fetch user info');
        }
        
        return $response->json();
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

    // ... Additional interface methods would be implemented here
    // This is a simplified example showing the key OIDC methods

    public function validateAuthentication(): bool
    {
        return $this->hasValidSession() && !$this->isTokenExpired();
    }

    public function hasValidSession(): bool
    {
        return session('auth_provider') === $this->getName() &&
               session('access_token') !== null;
    }

    public function isTokenExpired(): bool
    {
        $expiresAt = session('token_expires_at');
        return $expiresAt && $expiresAt <= time();
    }

    public function getSessionUser(): ?UserData
    {
        $userData = session('user_data');
        return $userData ? UserData::fromArray($userData, $this->getName()) : null;
    }

    public function getOrCreateUser(UserData $userData): User
    {
        return User::firstOrCreate(
            ['email' => $userData->email],
            [
                'name' => $userData->getDisplayName(),
                'email_verified_at' => $userData->emailVerified ? now() : null,
            ]
        );
    }

    public function getLogoutUrl(): ?string
    {
        $config = $this->getOidcConfiguration();
        
        if (!$config->endSessionEndpoint) {
            return null;
        }
        
        $params = [
            'client_id' => $this->config['client_id'],
            'post_logout_redirect_uri' => $this->config['post_logout_redirect_uri'] ?? url('/'),
        ];
        
        if ($idToken = session('id_token')) {
            $params['id_token_hint'] = $idToken;
        }
        
        return $config->endSessionEndpoint . '?' . http_build_query($params);
    }

    public function logout(): void
    {
        // Clear session data
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'access_token',
            'refresh_token',
            'id_token',
            'token_expires_at',
            'user_data',
            'oidc_code_verifier',
            'oidc_state',
            'oidc_nonce',
        ]);
    }

    public function clearSession(): void
    {
        $this->logout();
    }

    // Implement remaining interface methods...
    public function validateIdToken(string $idToken): array { return []; }
    public function getIdToken(): ?string { return session('id_token'); }
    public function getAccessToken(): ?string { return session('access_token'); }
    public function getRefreshToken(): ?string { return session('refresh_token'); }
    public function refreshAccessToken(): ?OidcTokenResponse { return null; }
    public function refreshAuthentication(): ?AuthenticationResponse { return null; }
    public function introspectToken(string $token): array { return []; }
    public function revokeToken(string $token, string $tokenTypeHint = 'access_token'): bool { return false; }
    public function getSupportedResponseTypes(): array { return ['code']; }
    public function getSupportedGrantTypes(): array { return ['authorization_code']; }
    public function getSupportedSigningAlgorithms(): array { return ['RS256']; }
    public function requiresPkce(): bool { return true; }
    public function getMetadata(): array { return $this->getDiscoveryDocument(); }
    public function getSupportedScopes(): array { return ['openid', 'profile', 'email']; }
    public function getCapabilities(): array { 
        return [
            'sso' => true,
            'slo' => !empty($this->getOidcConfiguration()->endSessionEndpoint),
            'token_refresh' => true,
            'pkce' => true,
        ];
    }
}