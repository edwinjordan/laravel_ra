<?php

namespace App\Services\Auth;

use App\Contracts\AuthProviderInterface;
use App\Models\User;
use App\Services\ZitadelSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class ZitadelAuthProvider implements AuthProviderInterface
{
    public function redirect(): RedirectResponse
    {
        // Check if already has valid session
        if ($this->hasValidSession() && !$this->isTokenExpired()) {
            Log::info('User already has valid Zitadel session, redirecting to dashboard');
            return redirect()->route('dashboard');
        }

        // Clear session if invalid
        if (session()->has('zitadel_user_id') && (!$this->hasValidSession() || $this->isTokenExpired())) {
            Log::info('Clearing invalid/expired Zitadel session data');
            $this->clearSession();
        }

        // Check if user recently logged out
        if (session()->has('recently_logged_out')) {
            Log::info('User recently logged out, clearing flag and showing login page');
            session()->forget('recently_logged_out');
            return redirect()->route('login')->with('message', 'Silakan login kembali jika diperlukan.');
        }

        Log::info('Creating new Zitadel OAuth request');

        $params = [
            'client_id' => config('services.zitadel.client_id'),
            'redirect_uri' => config('services.zitadel.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile urn:zitadel:iam:org:project:roles',
            'state' => bin2hex(random_bytes(32)),
            'prompt' => 'login',
            'code_challenge' => ZitadelSession::generateCodeChallenge(),
            'code_challenge_method' => 'S256',
        ];

        $baseUrl = env('ZITADEL_ISSUER') . '/oauth/v2/authorize';
        
        Log::info('Redirecting to Zitadel OAuth', [
            'redirect_url' => $baseUrl,
            'client_id' => $params['client_id'],
            'redirect_uri' => $params['redirect_uri'],
            'has_prompt_login' => true
        ]);
        
        return redirect()->away($baseUrl . '?' . http_build_query($params));
    }

    public function handleCallback(): array
    {
        Log::info('=== Zitadel OAuth Callback Started ===', [
            'url' => request()->fullUrl(),
            'params' => request()->all(),
            'session_id' => session()->getId()
        ]);

        // Check for OAuth errors
        if (request()->has('error')) {
            $error = request()->get('error');
            $errorDescription = request()->get('error_description', 'Unknown error');
            
            Log::error('OAuth Error from Zitadel', [
                'error' => $error,
                'error_description' => $errorDescription,
                'full_params' => request()->all()
            ]);
            
            throw new \Exception('OAuth Error: ' . $errorDescription);
        }

        // Validate authorization code
        $code = request()->query('code');
        if (!$code) {
            throw new \Exception('Authorization code tidak ditemukan dalam callback URL');
        }

        // Manual token exchange dengan PKCE support
        $tokenData = $this->exchangeCodeForToken($code);
        $userInfo = $this->getUserInfo($tokenData['access_token']);

        // Extract user data
        $userId = $userInfo['sub'];
        $email = $userInfo['email'] ?? $userInfo['preferred_username'] ?? null;
        $name = $userInfo['name'] ?? $userInfo['given_name'] ?? ('User ' . substr($userId, -8));

        if (!$userId) {
            throw new \Exception('User ID tidak ditemukan dari Zitadel response');
        }

        if (!$email) {
            $email = 'user_' . substr(md5($userId), 0, 8) . '@zitadel.local';
            Log::warning('Generated fallback email', ['email' => $email]);
        }

        // Create mock SocialiteUser for interface compatibility
        $socialiteUser = new \stdClass();
        $socialiteUser->id = $userId;
        $socialiteUser->email = $email;
        $socialiteUser->name = $name;
        $socialiteUser->token = $tokenData['access_token'];
        $socialiteUser->refreshToken = $tokenData['refresh_token'] ?? null;
        $socialiteUser->expiresIn = $tokenData['expires_in'] ?? 3600;

        // Create/update user
        $localUser = $this->createOrUpdateUser($socialiteUser);
        
        // Save session
        $this->saveSession($socialiteUser, [
            'raw_data' => $userInfo,
            'id_token' => $tokenData['id_token'] ?? null
        ]);

        // Clear code verifier
        session()->forget('zitadel_code_verifier');

        Log::info('=== Zitadel Login Successful ===', [
            'user_id' => $localUser->id,
            'zitadel_id' => $userId
        ]);

        return [
            'user' => $localUser,
            'provider_data' => $userInfo,
            'success_message' => 'Berhasil login dengan Zitadel sebagai ' . $name
        ];
    }

    public function getProviderName(): string
    {
        return 'zitadel';
    }

    public function hasValidSession(): bool
    {
        $loginSuccess = session('login_success', false);
        $userId = session('zitadel_user_id');
        $provider = session('login_provider');
        
        if (!$loginSuccess || !$userId || $provider !== 'zitadel') {
            return false;
        }

        // For Zitadel login, we need the token
        return !empty(session('zitadel_token'));
    }

    public function saveSession(SocialiteUser $socialiteUser, array $additionalData = []): void
    {
        $sessionData = [
            'login_success' => true,
            'login_provider' => 'zitadel',
            'zitadel_user_id' => $socialiteUser->id,
            'zitadel_user_data' => [
                'id' => $socialiteUser->id,
                'name' => $socialiteUser->name,
                'email' => $socialiteUser->email,
                'preferred_username' => $additionalData['raw_data']['preferred_username'] ?? null,
                'avatar' => $additionalData['raw_data']['picture'] ?? null,
            ],
            'zitadel_token' => $socialiteUser->token,
            'zitadel_refresh_token' => $socialiteUser->refreshToken,
            'zitadel_expires_in' => $socialiteUser->expiresIn,
            'zitadel_id_token' => $additionalData['id_token'] ?? null,
            'zitadel_raw_data' => $additionalData['raw_data'] ?? [],
            'login_timestamp' => now()->toISOString(),
        ];

        session($sessionData);
        session()->save();

        Log::info('Zitadel session saved', [
            'user_id' => $socialiteUser->id,
            'session_id' => session()->getId()
        ]);
    }

    public function clearSession(): void
    {
        $sessionKeys = [
            'zitadel_user_id',
            'zitadel_user_data', 
            'zitadel_token',
            'zitadel_refresh_token',
            'zitadel_expires_in',
            'zitadel_id_token',
            'zitadel_raw_data',
            'zitadel_code_verifier',
            'login_timestamp',
            'login_success',
            'login_provider'
        ];
        
        foreach ($sessionKeys as $key) {
            session()->forget($key);
        }
        
        session()->save();
        
        Log::info('Zitadel session cleared');
    }

    public function getSessionUser(): ?array
    {
        if (!$this->hasValidSession()) {
            return null;
        }

        return session('zitadel_user_data');
    }

    public function isTokenExpired(): bool
    {
        $loginTimestamp = session('login_timestamp');
        $expiresIn = session('zitadel_expires_in', 3600);
        
        if (!$loginTimestamp) {
            return true;
        }
        
        try {
            $loginTime = \Carbon\Carbon::parse($loginTimestamp);
            $expirationTime = $loginTime->addSeconds($expiresIn);
            
            return now()->gte($expirationTime);
        } catch (\Exception $e) {
            Log::warning('Error parsing login timestamp', ['error' => $e->getMessage()]);
            return true;
        }
    }

    public function createOrUpdateUser(SocialiteUser $socialiteUser): User
    {
        return User::updateOrCreate(
            ['email' => $socialiteUser->email],
            [
                'name' => $socialiteUser->name,
                'email' => $socialiteUser->email,
                'password' => bcrypt(str()->random(32)),
                'email_verified_at' => now(),
            ]
        );
    }

    public function getLogoutUrl(): ?string
    {
        $zitadelDomain = env('ZITADEL_ISSUER');
        $idToken = session('zitadel_id_token');
        $postLogoutRedirectUri = url('/logout');

        if (!$zitadelDomain || !$idToken) {
            return null;
        }

        return $zitadelDomain . "/oidc/v1/end_session?" . http_build_query([
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => $postLogoutRedirectUri
        ]);
    }

    private function exchangeCodeForToken(string $code): array
    {
        $tokenEndpoint = env('ZITADEL_ISSUER') . '/oauth/v2/token';
        $clientId = config('services.zitadel.client_id');
        $clientSecret = config('services.zitadel.client_secret');
        $redirectUri = config('services.zitadel.redirect');
        $codeVerifier = ZitadelSession::getCodeVerifier();

        if (!$codeVerifier) {
            throw new \Exception('Code verifier tidak ditemukan di session');
        }

        $response = Http::asForm()->post($tokenEndpoint, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code_verifier' => $codeVerifier,
        ]);

        if (!$response->successful()) {
            $errorData = $response->json();
            $errorMessage = $errorData['error_description'] ?? $errorData['error'] ?? 'Token exchange failed';
            throw new \Exception('Token exchange failed: ' . $errorMessage);
        }

        return $response->json();
    }

    private function getUserInfo(string $accessToken): array
    {
        $userInfoEndpoint = env('ZITADEL_ISSUER') . '/oidc/v1/userinfo';
        $response = Http::withToken($accessToken)->get($userInfoEndpoint);

        if (!$response->successful()) {
            throw new \Exception('Failed to get user info from Zitadel');
        }

        return $response->json();
    }
}