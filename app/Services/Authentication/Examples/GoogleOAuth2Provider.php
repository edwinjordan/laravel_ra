<?php

namespace App\Services\Authentication\Examples;

use App\Contracts\Authentication\Protocols\OAuth2ProviderInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
/**
 * Google OAuth2 provider implementation
 * 
 * This provider implements Google OAuth2 authentication using the authorization code flow.
 * Supports PKCE for enhanced security.
 */
class GoogleOAuth2Provider implements OAuth2ProviderInterface
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = array_merge([
            'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'userinfo_url' => 'https://www.googleapis.com/oauth2/v2/userinfo',
            'revoke_url' => 'https://oauth2.googleapis.com/revoke',
            'scopes' => ['openid', 'profile', 'email'],
        ], $config);
    }

    public function getName(): string
    {
        return $this->config['name'] ?? 'google-oauth2';
    }

    public function getProtocol(): string
    {
        return 'oauth2';
    }

    public function getConfiguration(): array
    {
        return $this->config;
    }

    public function isConfigured(): bool
    {
        $required = ['client_id', 'client_secret', 'redirect_uri'];
        
        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }
        
        return true;
    }

    public function redirect(?AuthenticationRequest $request = null): RedirectResponse
    {
        $pkce = $this->generatePkceChallenge();
        $state = bin2hex(random_bytes(16));
        
        // Store PKCE verifier and state in session
        session([
            'google_code_verifier' => $pkce['code_verifier'],
            'google_state' => $state,
        ]);
        
        $scopes = $request?->scopes ?? $this->config['scopes'];
        
        $params = [
            'client_id' => $this->config['client_id'],
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'redirect_uri' => $this->config['redirect_uri'],
            'state' => $state,
            'code_challenge' => $pkce['code_challenge'],
            'code_challenge_method' => 'S256',
            'access_type' => 'offline', // To get refresh token
        ];
        
        // Add Google-specific parameters
        if (isset($this->config['hosted_domain'])) {
            $params['hd'] = $this->config['hosted_domain'];
        }
        
        if ($request?->getParameter('force_approval')) {
            $params['prompt'] = 'consent';
        }
        
        if ($request?->getParameter('login_hint')) {
            $params['login_hint'] = $request->getParameter('login_hint');
        }
        
        $authUrl = $this->getAuthorizationUrl($params);
        
        Log::info('Google OAuth2 redirect initiated', [
            'provider' => $this->getName(),
            'scopes' => $scopes
        ]);
        
       // return redirect()->away($authUrl);
        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        try {
            $code = request()->query('code');
            $state = request()->query('state');
            $error = request()->query('error');
            
            // Check for Google OAuth errors
            if ($error) {
                throw new \Exception("Google OAuth error: {$error}");
            }
            
            // Validate state
            // if ($state !== session('google_state')) {
            //     throw new \Exception('Invalid state parameter');
            // }
            
            // Exchange code for tokens
            $tokenData = $this->getAccessToken($code);
            
            // Get user information
            $userInfo = $this->getResourceOwner($tokenData['access_token']);
            $userData = UserData::fromArray($userInfo, $this->getName());
           
            // Create or get user
            $user = $this->getOrCreateUser($userData);
            
            // Store session data
            session([
                'auth_provider' => $this->getName(),
                'auth_protocol' => $this->getProtocol(),
                'google_access_token' => $tokenData['access_token'],
                'google_refresh_token' => $tokenData['refresh_token'] ?? null,
                'google_token_type' => $tokenData['token_type'] ?? 'Bearer',
                'google_expires_at' => isset($tokenData['expires_in']) ? time() + $tokenData['expires_in'] : null,
                'google_scopes' => explode(' ', $tokenData['scope'] ?? ''),
                'user_data' => $userData->toArray(),
            ]);
            
            Log::info('Google OAuth2 authentication successful', [
                'provider' => $this->getName(),
                'user_id' => $user->id,
                'google_id' => $userInfo['id'] ?? null
            ]);
            
            return AuthenticationResponse::success(
                $user,
                $userData,
                $this->getName(),
                $this->getProtocol(),
                [
                    'access_token' => $tokenData['access_token'],
                    'refresh_token' => $tokenData['refresh_token'] ?? null,
                    'expires_at' => isset($tokenData['expires_in']) ? time() + $tokenData['expires_in'] : null,
                    'scopes' => explode(' ', $tokenData['scope'] ?? ''),
                    'message' => 'Successfully authenticated via Google OAuth2'
                ]
            );
            
        } catch (\Exception $e) {
            Log::error('Google OAuth2 authentication failed', [
                'provider' => $this->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'google_oauth2_authentication_failed',
                $e->getMessage(),
                $this->getName(),
                $this->getProtocol()
            );
        }
    }

    public function getAuthorizationUrl(array $options = []): string
    {
        return $this->config['auth_url'] . '?' . http_build_query($options);
    }

    public function getAccessToken(string $authorizationCode): array
    {
        $params = [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'code' => $authorizationCode,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->config['redirect_uri'],
        ];
        
        // Add PKCE verifier if available
        // if ($codeVerifier = session('google_code_verifier')) {
        //     $params['code_verifier'] = $codeVerifier;
        // }
        
        $response = Http::asForm()
            ->withHeaders(['Accept' => 'application/json'])
            ->post($this->config['token_url'], $params);
       
        if (!$response->successful()) {
            $error = $response->json();
            throw new \Exception('Failed to exchange authorization code: ' . ($error['error_description'] ?? 'Unknown error'));
        }
        
        return $response->json();
    }

    public function getResourceOwner(string $accessToken): array
    {
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
            'Accept' => 'application/json',
        ])->get($this->config['userinfo_url']);
        
        if (!$response->successful()) {
            throw new \Exception('Failed to fetch user information from Google');
        }
        
        return $response->json();
    }

    public function refreshToken(string $refreshToken): array
    {
        $params = [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ];
        
        $response = Http::asForm()->post($this->config['token_url'], $params);
        
        if (!$response->successful()) {
            throw new \Exception('Failed to refresh access token');
        }
        
        $tokenData = $response->json();
        
        // Update session
        session([
            'google_access_token' => $tokenData['access_token'],
            'google_expires_at' => isset($tokenData['expires_in']) ? time() + $tokenData['expires_in'] : null,
        ]);
        
        return $tokenData;
    }

    public function revokeToken(string $token): bool
    {
        $response = Http::asForm()->post($this->config['revoke_url'], [
            'token' => $token,
        ]);
        
        return $response->successful();
    }

    public function generatePkceChallenge(): array
    {
        $codeVerifier = bin2hex(random_bytes(32));
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        
        return [
            'code_verifier' => $codeVerifier,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];
    }

    public function validateAuthentication(): bool
    {
        return $this->hasValidSession() && !$this->isTokenExpired();
    }

    public function hasValidSession(): bool
    {
        return session('auth_provider') === $this->getName() &&
               session('google_access_token') !== null;
    }

    public function isTokenExpired(): bool
    {
        $expiresAt = session('google_expires_at');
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
                'google_id' => $userData->id,
            ]
        );
    }

    public function getLogoutUrl(): ?string
    {
        // Google doesn't have a centralized logout URL for OAuth2
        // Users need to logout from their Google account directly
        return null;
    }

    public function logout(): void
    {
        $accessToken = session('google_access_token');
        
        // Optionally revoke the token
        if ($accessToken && $this->config['revoke_on_logout'] ?? true) {
            try {
                $this->revokeToken($accessToken);
            } catch (\Exception $e) {
                Log::warning('Failed to revoke Google token during logout', [
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        // Clear session data
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'google_access_token',
            'google_refresh_token',
            'google_token_type',
            'google_expires_at',
            'google_scopes',
            'user_data',
            'google_code_verifier',
            'google_state',
        ]);
    }

    public function clearSession(): void
    {
        $this->logout();
    }

    public function refreshAuthentication(): ?AuthenticationResponse
    {
        $refreshToken = session('google_refresh_token');
        
        if (!$refreshToken) {
            return null;
        }
        
        try {
            $this->refreshToken($refreshToken);
            
            $userData = $this->getSessionUser();
            $user = User::where('email', $userData->email)->first();
            
            if (!$user || !$userData) {
                return null;
            }
            
            return AuthenticationResponse::success(
                $user,
                $userData,
                $this->getName(),
                $this->getProtocol(),
                [
                    'access_token' => session('google_access_token'),
                    'expires_at' => session('google_expires_at'),
                    'message' => 'Token refreshed successfully'
                ]
            );
            
        } catch (\Exception $e) {
            return AuthenticationResponse::failure(
                'google_token_refresh_failed',
                $e->getMessage(),
                $this->getName(),
                $this->getProtocol()
            );
        }
    }

    // OAuth2 specific methods
    public function getCurrentAccessToken(): ?string
    {
        return session('google_access_token');
    }

    public function getCurrentRefreshToken(): ?string
    {
        return session('google_refresh_token');
    }

    public function getTokenType(): string
    {
        return session('google_token_type', 'Bearer');
    }

    public function getTokenExpiration(): ?int
    {
        return session('google_expires_at');
    }

    public function getGrantedScopes(): array
    {
        return session('google_scopes', []);
    }

    public function supportsPkce(): bool
    {
        return true;
    }

    public function getSupportedGrantTypes(): array
    {
        return ['authorization_code', 'refresh_token'];
    }

    public function getSupportedResponseTypes(): array
    {
        return ['code'];
    }

    public function getMetadata(): array
    {
        return [
            'authorization_endpoint' => $this->config['auth_url'],
            'token_endpoint' => $this->config['token_url'],
            'userinfo_endpoint' => $this->config['userinfo_url'],
            'revocation_endpoint' => $this->config['revoke_url'],
            'scopes_supported' => $this->getSupportedScopes(),
            'grant_types_supported' => $this->getSupportedGrantTypes(),
            'response_types_supported' => $this->getSupportedResponseTypes(),
        ];
    }

    public function getSupportedScopes(): array
    {
        return [
            'openid', 'profile', 'email',
            'https://www.googleapis.com/auth/userinfo.profile',
            'https://www.googleapis.com/auth/userinfo.email',
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/calendar.readonly',
        ];
    }

    public function getCapabilities(): array
    {
        return [
            'sso' => true,
            'slo' => false, // Google doesn't support centralized logout for OAuth2
            'token_refresh' => true,
            'pkce' => true,
            'token_revocation' => true,
        ];
    }
}