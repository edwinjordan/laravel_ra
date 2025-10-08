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

/**
 * GitHub OAuth2 provider implementation
 * 
 * This provider implements GitHub OAuth2 authentication using the authorization code flow.
 * Includes support for GitHub Apps and organization restrictions.
 */
class GitHubOAuth2Provider implements OAuth2ProviderInterface
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = array_merge([
            'auth_url' => 'https://github.com/login/oauth/authorize',
            'token_url' => 'https://github.com/login/oauth/access_token',
            'user_url' => 'https://api.github.com/user',
            'user_emails_url' => 'https://api.github.com/user/emails',
            'scopes' => ['user:email', 'read:user'],
        ], $config);
    }

    public function getName(): string
    {
        return $this->config['name'] ?? 'github-oauth2';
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
        $state = bin2hex(random_bytes(16));
        
        // Store state in session
        session(['github_state' => $state]);
        
        $scopes = $request?->scopes ?? $this->config['scopes'];
        
        $params = [
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'response_type' => 'code',
        ];
        
        // GitHub-specific parameters
        if (isset($this->config['allow_signup'])) {
            $params['allow_signup'] = $this->config['allow_signup'] ? 'true' : 'false';
        }
        
        if (isset($this->config['login'])) {
            $params['login'] = $this->config['login'];
        }
        
        $authUrl = $this->getAuthorizationUrl($params);
        
        Log::info('GitHub OAuth2 redirect initiated', [
            'provider' => $this->getName(),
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
            
            // Check for GitHub OAuth errors
            if ($error) {
                $errorDescription = request()->query('error_description', $error);
                throw new \Exception("GitHub OAuth error: {$errorDescription}");
            }
            
            // Validate state
            if ($state !== session('github_state')) {
                throw new \Exception('Invalid state parameter');
            }
            
            // Exchange code for token
            $tokenData = $this->getAccessToken($code);
            
            // Get user information
            $userInfo = $this->getResourceOwner($tokenData['access_token']);
            
            // Get user emails (GitHub doesn't include email in user endpoint by default)
            $emails = $this->getUserEmails($tokenData['access_token']);
            $primaryEmail = $this->findPrimaryEmail($emails);
            
            // Merge email data
            if ($primaryEmail) {
                $userInfo['email'] = $primaryEmail['email'];
                $userInfo['email_verified'] = $primaryEmail['verified'];
            }
            
            $userData = UserData::fromArray($userInfo, $this->getName());
            
            // Check organization membership if required
            if (isset($this->config['required_organization'])) {
                if (!$this->checkOrganizationMembership($tokenData['access_token'], $this->config['required_organization'])) {
                    throw new \Exception('User is not a member of the required organization');
                }
            }
            
            // Create or get user
            $user = $this->getOrCreateUser($userData);
            
            // Store session data
            session([
                'auth_provider' => $this->getName(),
                'auth_protocol' => $this->getProtocol(),
                'github_access_token' => $tokenData['access_token'],
                'github_token_type' => $tokenData['token_type'] ?? 'bearer',
                'github_scopes' => explode(',', $tokenData['scope'] ?? ''),
                'user_data' => $userData->toArray(),
            ]);
            
            Log::info('GitHub OAuth2 authentication successful', [
                'provider' => $this->getName(),
                'user_id' => $user->id,
                'github_id' => $userInfo['id'] ?? null,
                'login' => $userInfo['login'] ?? null
            ]);
            
            return AuthenticationResponse::success(
                $user,
                $userData,
                $this->getName(),
                $this->getProtocol(),
                [
                    'access_token' => $tokenData['access_token'],
                    'scopes' => explode(',', $tokenData['scope'] ?? ''),
                    'github_login' => $userInfo['login'] ?? null,
                    'message' => 'Successfully authenticated via GitHub OAuth2'
                ]
            );
            
        } catch (\Exception $e) {
            Log::error('GitHub OAuth2 authentication failed', [
                'provider' => $this->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'github_oauth2_authentication_failed',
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
            'redirect_uri' => $this->config['redirect_uri'],
        ];
        
        $response = Http::withHeaders([
            'Accept' => 'application/json',
            'User-Agent' => $this->getUserAgent(),
        ])->post($this->config['token_url'], $params);
        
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
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => $this->getUserAgent(),
        ])->get($this->config['user_url']);
        
        if (!$response->successful()) {
            throw new \Exception('Failed to fetch user information from GitHub');
        }
        
        return $response->json();
    }

    private function getUserEmails(string $accessToken): array
    {
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => $this->getUserAgent(),
        ])->get($this->config['user_emails_url']);
        
        if (!$response->successful()) {
            Log::warning('Failed to fetch user emails from GitHub', [
                'status' => $response->status()
            ]);
            return [];
        }
        
        return $response->json();
    }

    private function findPrimaryEmail(array $emails): ?array
    {
        foreach ($emails as $email) {
            if ($email['primary'] ?? false) {
                return $email;
            }
        }
        
        // If no primary email found, return the first verified one
        foreach ($emails as $email) {
            if ($email['verified'] ?? false) {
                return $email;
            }
        }
        
        // Last resort: return the first email
        return $emails[0] ?? null;
    }

    private function checkOrganizationMembership(string $accessToken, string $organization): bool
    {
        $url = "https://api.github.com/orgs/{$organization}/members/" . session('github_username');
        
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$accessToken}",
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => $this->getUserAgent(),
        ])->get($url);
        
        // GitHub returns 204 for public membership, 404 for no membership/private membership
        return $response->status() === 204;
    }

    private function getUserAgent(): string
    {
        return $this->config['user_agent'] ?? 'Laravel-Auth-App/1.0';
    }

    public function validateAuthentication(): bool
    {
        return $this->hasValidSession();
    }

    public function hasValidSession(): bool
    {
        return session('auth_provider') === $this->getName() &&
               session('github_access_token') !== null;
    }

    public function isTokenExpired(): bool
    {
        // GitHub personal access tokens don't expire by default
        // GitHub Apps tokens expire after 1 hour
        return false;
    }

    public function getSessionUser(): ?UserData
    {
        $userData = session('user_data');
        return $userData ? UserData::fromArray($userData, $this->getName()) : null;
    }

    public function getOrCreateUser(UserData $userData): User
    {
        $githubId = $userData->providerUserId;
        $email = $userData->email;
        
        // Try to find user by GitHub ID first, then by email
        $user = User::where('github_id', $githubId)->first();
        
        if (!$user && $email) {
            $user = User::where('email', $email)->first();
        }
        
        if (!$user) {
            $user = User::create([
                'name' => $userData->getDisplayName(),
                'email' => $email,
                'github_id' => $githubId,
                'github_username' => $userData->nickname,
                'email_verified_at' => $userData->emailVerified ? now() : null,
            ]);
        } else {
            // Update GitHub information
            $user->update([
                'github_id' => $githubId ?? $user->github_id,
                'github_username' => $userData->nickname ?? $user->github_username,
            ]);
        }
        
        return $user;
    }

    public function getLogoutUrl(): ?string
    {
        // GitHub doesn't have a centralized logout URL
        return null;
    }

    public function logout(): void
    {
        // GitHub doesn't support token revocation for OAuth Apps
        // Only GitHub Apps support token revocation
        
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'github_access_token',
            'github_token_type',
            'github_scopes',
            'github_username',
            'user_data',
            'github_state',
        ]);
    }

    public function clearSession(): void
    {
        $this->logout();
    }

    public function refreshAuthentication(): ?AuthenticationResponse
    {
        // GitHub OAuth tokens don't expire and don't have refresh tokens
        return null;
    }

    // OAuth2 specific methods
    public function refreshToken(string $refreshToken): array
    {
        // GitHub doesn't support refresh tokens for OAuth Apps
        throw new \Exception('GitHub OAuth2 does not support token refresh');
    }

    public function revokeToken(string $token): bool
    {
        // GitHub Apps support revocation, OAuth Apps do not
        if ($this->isGitHubApp()) {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$token}",
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => $this->getUserAgent(),
            ])->delete("https://api.github.com/installation/token");
            
            return $response->successful();
        }
        
        return false;
    }

    private function isGitHubApp(): bool
    {
        return isset($this->config['app_id']);
    }

    public function getCurrentAccessToken(): ?string
    {
        return session('github_access_token');
    }

    public function getCurrentRefreshToken(): ?string
    {
        return null; // GitHub doesn't provide refresh tokens
    }

    public function getTokenType(): string
    {
        return session('github_token_type', 'bearer');
    }

    public function getTokenExpiration(): ?int
    {
        return null; // GitHub tokens don't expire for OAuth Apps
    }

    public function getGrantedScopes(): array
    {
        return session('github_scopes', []);
    }

    public function supportsPkce(): bool
    {
        return false; // GitHub doesn't support PKCE for OAuth Apps
    }

    public function getSupportedGrantTypes(): array
    {
        return ['authorization_code'];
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
            'userinfo_endpoint' => $this->config['user_url'],
            'scopes_supported' => $this->getSupportedScopes(),
            'grant_types_supported' => $this->getSupportedGrantTypes(),
            'response_types_supported' => $this->getSupportedResponseTypes(),
        ];
    }

    public function getSupportedScopes(): array
    {
        return [
            'user', 'user:email', 'user:follow', 'read:user',
            'repo', 'repo:status', 'repo_deployment', 'public_repo',
            'admin:org', 'admin:public_key', 'admin:repo_hook',
            'gist', 'notifications', 'delete_repo'
        ];
    }

    public function getCapabilities(): array
    {
        return [
            'sso' => true,
            'slo' => false,
            'token_refresh' => false,
            'pkce' => false,
            'token_revocation' => $this->isGitHubApp(),
            'organization_membership' => true,
        ];
    }
}