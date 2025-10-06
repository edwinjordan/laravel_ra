<?php

namespace App\Services\Auth;

use App\Contracts\AuthProviderInterface;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthProvider implements AuthProviderInterface
{
    public function redirect(): RedirectResponse
    {
        Log::info('Redirecting to Google OAuth', [
            'timestamp' => now()->toISOString(),
            'session_id' => session()->getId()
        ]);

        // Check if already has valid session
        if ($this->hasValidSession() && !$this->isTokenExpired()) {
            Log::info('User already has valid Google session, redirecting to dashboard');
            return redirect()->route('dashboard');
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function handleCallback(): array
    {
        Log::info('=== Google OAuth Callback Started ===', [
            'url' => request()->fullUrl(),
            'params' => request()->all(),
            'session_id' => session()->getId()
        ]);

        // Check for OAuth errors
        if (request()->has('error')) {
            $error = request()->get('error');
            $errorDescription = request()->get('error_description', 'Unknown error');
            
            Log::error('Google OAuth Error', [
                'error' => $error,
                'error_description' => $errorDescription,
                'full_params' => request()->all()
            ]);
            
            throw new \Exception('Google OAuth Error: ' . $errorDescription);
        }

        // Get user from Google
        $googleUser = Socialite::driver('google')->stateless()->user();
        
        if (!$googleUser) {
            throw new \Exception('Failed to get user data from Google');
        }

        Log::info('=== Google User Data Retrieved ===', [
            'user_id' => $googleUser->getId(),
            'email' => $googleUser->getEmail(),
            'name' => $googleUser->getName(),
            'has_token' => !empty($googleUser->token),
            'avatar' => $googleUser->getAvatar()
        ]);

        // Validate required user data
        if (!$googleUser->getId() || !$googleUser->getEmail()) {
            throw new \Exception('Required user data (ID or email) missing from Google response');
        }

        // Create/update user
        $localUser = $this->createOrUpdateUser($googleUser);
        
        // Save session
        $this->saveSession($googleUser);

        Log::info('=== Google Login Successful ===', [
            'user_id' => $localUser->id,
            'google_id' => $googleUser->getId()
        ]);

        return [
            'user' => $localUser,
            'provider_data' => $googleUser->getRaw(),
            'success_message' => 'Berhasil login dengan Google sebagai ' . $googleUser->getName()
        ];
    }

    public function getProviderName(): string
    {
        return 'google';
    }

    public function hasValidSession(): bool
    {
        $loginSuccess = session('login_success', false);
        $userId = session('zitadel_user_id'); // Using same key for consistency
        $provider = session('login_provider');
        
        if (!$loginSuccess || !$userId || $provider !== 'google') {
            return false;
        }

        // For Google login, we don't necessarily need a token in session
        // The presence of login_success and user_id is sufficient
        return true;
    }

    public function saveSession(SocialiteUser $socialiteUser, array $additionalData = []): void
    {
        $sessionData = [
            'login_success' => true,
            'login_provider' => 'google',
            'zitadel_user_id' => $socialiteUser->getId(), // Using same key for consistency
            'zitadel_user_data' => [ // Using same structure for consistency
                'id' => $socialiteUser->getId(),
                'name' => $socialiteUser->getName(),
                'email' => $socialiteUser->getEmail(),
                'avatar' => $socialiteUser->getAvatar(),
            ],
            'google_login_data' => [
                'access_token' => $socialiteUser->token,
                'refresh_token' => $socialiteUser->refreshToken,
                'expires_in' => $socialiteUser->expiresIn,
                'user_info' => $socialiteUser->getRaw()
            ],
            'login_timestamp' => now()->toISOString(),
        ];

        session($sessionData);
        session()->save();

        Log::info('Google session saved', [
            'user_id' => $socialiteUser->getId(),
            'email' => $socialiteUser->getEmail(),
            'session_id' => session()->getId()
        ]);
    }

    public function clearSession(): void
    {
        $sessionKeys = [
            'zitadel_user_id', // Using same key for consistency
            'zitadel_user_data',
            'google_login_data',
            'login_timestamp',
            'login_success',
            'login_provider'
        ];
        
        foreach ($sessionKeys as $key) {
            session()->forget($key);
        }
        
        session()->save();
        
        Log::info('Google session cleared');
    }

    public function getSessionUser(): ?array
    {
        if (!$this->hasValidSession()) {
            return null;
        }

        return session('zitadel_user_data'); // Using same key for consistency
    }

    public function isTokenExpired(): bool
    {
        $googleData = session('google_login_data');
        
        if (!$googleData || !isset($googleData['expires_in'])) {
            return false; // If no expiration data, assume not expired for Google
        }

        $loginTimestamp = session('login_timestamp');
        $expiresIn = $googleData['expires_in'];
        
        if (!$loginTimestamp) {
            return false;
        }
        
        try {
            $loginTime = \Carbon\Carbon::parse($loginTimestamp);
            $expirationTime = $loginTime->addSeconds($expiresIn);
            
            return now()->gte($expirationTime);
        } catch (\Exception $e) {
            Log::warning('Error parsing Google login timestamp', ['error' => $e->getMessage()]);
            return false; // Default to not expired on error
        }
    }

    public function createOrUpdateUser(SocialiteUser $socialiteUser): User
    {
        return User::updateOrCreate(
            ['email' => $socialiteUser->getEmail()],
            [
                'name' => $socialiteUser->getName() ?: ('Google User ' . substr($socialiteUser->getId(), -8)),
                'email' => $socialiteUser->getEmail(),
                'password' => bcrypt(str()->random(32)),
                'email_verified_at' => now(), // Google accounts are verified
            ]
        );
    }

    public function getLogoutUrl(): ?string
    {
        // Google doesn't require special logout URL for our use case
        // Just clearing the session is sufficient
        return null;
    }
}