<?php

namespace App\Services;

class ZitadelSession
{
    /**
     * Get Zitadel user ID from session
     */
    public static function getUserId()
    {
        return session('zitadel_user_id');
    }

    /**
     * Get Zitadel user data from session
     */
    public static function getUserData()
    {
        return session('zitadel_user_data', []);
    }

    /**
     * Get Zitadel access token from session
     */
    public static function getAccessToken()
    {
        return session('zitadel_token');
    }

    /**
     * Get Zitadel refresh token from session
     */
    public static function getRefreshToken()
    {
        return session('zitadel_refresh_token');
    }

    /**
     * Get login timestamp
     */
    public static function getLoginTimestamp()
    {
        return session('login_timestamp');
    }

    /**
     * Check if user has valid session (legacy method - now uses AuthProviderManager)
     */
    public static function hasValidSession()
    {
        try {
            $authManager = app(\App\Services\Auth\AuthProviderManager::class);
            return $authManager->hasAnyValidSession();
        } catch (\Exception $e) {
            // Fallback to enhanced method if AuthProviderManager fails
            return self::hasValidSessionEnhanced();
        }
    }

    /**
     * Get all Zitadel session data
     */
    public static function getAllData()
    {
        return [
            'user_id' => self::getUserId(),
            'user_data' => self::getUserData(),
            'access_token' => self::getAccessToken(),
            'refresh_token' => self::getRefreshToken(),
            'login_timestamp' => self::getLoginTimestamp(),
            'is_valid' => self::hasValidSession(),
        ];
    }

    /**
     * Clear all Zitadel session data
     */
    // Jika perlu, pastikan ZitadelSession::clear() membersihkan semua data
    // Di app/Services/ZitadelSession.php, method clear() harus seperti ini:

    public static function clear(): void
    {
         $sessionKeys = [
            'login_success',
            'zitadel_user_id',
            'zitadel_user_data',
            'zitadel_token',
            'zitadel_refresh_token',
            'zitadel_expires_in',
            'zitadel_raw_data',
            'login_timestamp',
            'google_login_data', // Add Google session data
            'login_provider', // Track which provider was used
            // Don't clear 'recently_logged_out' here
        ];
        
        foreach ($sessionKeys as $key) {
            session()->forget($key);
        }
        
        // ✅ FIXED: Remove writeClose() - method tidak exist di Laravel
        session()->save();
        
        \Log::info('ZitadelSession cleared', [
            'cleared_keys' => $sessionKeys,
            'session_id' => session()->getId(),
            'remaining_keys' => array_keys(session()->all())
        ]);
    }

    /**
     * Get raw user data from Zitadel
     */
    public static function getRawData()
    {
        return session('zitadel_raw_data', []);
    }

    /**
     * Check if token is expired (basic check)
     */
    public static function isTokenExpired()
    {
        $expiresIn = session('zitadel_expires_in');
        
        $loginTime = session('login_timestamp');
        
        if (!$expiresIn || !$loginTime) {
            return true;
        }

        $loginTimestamp = \Carbon\Carbon::parse($loginTime);
        $expiryTime = $loginTimestamp->addSeconds($expiresIn);
       
        return now()->gt($expiryTime);
    }

    /**
     * Get user email from session
     */
    public static function getUserEmail()
    {
        $userData = self::getUserData();
        return $userData['email'] ?? null;
    }

    /**
     * Get user name from session
     */
    public static function getUserName()
    {
        $userData = self::getUserData();
        return $userData['name'] ?? null;
    }

    /**
     * Get user nickname from session
     */
    public static function getUserNickname()
    {
        $userData = self::getUserData();
        return $userData['nickname'] ?? null;
    }

    /**
     * Get formatted login time
     */
    public static function getFormattedLoginTime($format = 'd/m/Y H:i:s')
    {
        $loginTime = self::getLoginTimestamp();
        if (!$loginTime) {
            return null;
        }

        return \Carbon\Carbon::parse($loginTime)->format($format);
    }

    /**
     * Check if user has admin role (if exists in user data)
     */
    public static function isAdmin()
    {
        $userData = self::getUserData();
        return isset($userData['roles']) && in_array('admin', $userData['roles']);
    }

    /**
     * Get complete session info for display
     */
    public static function getDisplayData()
    {
        return [
            'is_valid' => self::hasValidSession(),
            'user_data' => self::getUserData(),
            'user_email' => self::getUserEmail(),
            'user_name' => self::getUserName(),
            'user_nickname' => self::getUserNickname(),
            'access_token' => self::getAccessToken() !== null,
            'refresh_token' => self::getRefreshToken() !== null,
            'login_timestamp' => self::getLoginTimestamp(),
            'formatted_login_time' => self::getFormattedLoginTime(),
            'is_token_expired' => self::isTokenExpired(),
            'session_duration' => self::getSessionDuration()
        ];
    }

    /**
     * Get session duration in human readable format
     */
    public static function getSessionDuration()
    {
        $loginTime = self::getLoginTimestamp();
        if (!$loginTime) {
            return null;
        }

        $loginTimestamp = \Carbon\Carbon::parse($loginTime);
        return $loginTimestamp->diffForHumans();
    }

    /**
     * Get login provider (zitadel or google)
     */
    public static function getLoginProvider()
    {
        return session('login_provider', 'zitadel');
    }



    /**
     * Check if user logged in via Google
     */
    public static function isGoogleLogin()
    {
        return self::getLoginProvider() === 'google';
    }

    /**
     * Check if user logged in via Zitadel
     */
    public static function isZitadelLogin()
    {
        return self::getLoginProvider() === 'zitadel';
    }

    /**
     * Get Google login data from session
     */
    public static function getGoogleData()
    {
        return session('google_login_data', []);
    }

    /**
     * Save Google login session data
     */
    public static function saveGoogleSession($googleUser, $zitadelTokenData = null)
    {
        $sessionData = [
            'login_success' => true,
            'login_provider' => 'google',
            'zitadel_user_id' => $googleUser->getId(),
            'zitadel_user_data' => [
                'id' => $googleUser->getId(),
                'name' => $googleUser->getName(),
                'email' => $googleUser->getEmail(),
                'nickname' => $googleUser->getNickname() ?? explode('@', $googleUser->getEmail())[0],
                'avatar' => $googleUser->getAvatar(),
                'provider' => 'google'
            ],
            'google_login_data' => [
                'google_id' => $googleUser->getId(),
                'google_token' => $googleUser->token,
                'google_refresh_token' => $googleUser->refreshToken,
                'google_expires_in' => $googleUser->expiresIn,
                'google_raw_data' => $googleUser->getRaw(),
            ],
            'login_timestamp' => now()->toISOString(),
        ];

        // If we have Zitadel token data (from token exchange), add it
        if ($zitadelTokenData) {
            $sessionData['zitadel_token'] = $zitadelTokenData['access_token'] ?? null;
            $sessionData['zitadel_refresh_token'] = $zitadelTokenData['refresh_token'] ?? null;
            $sessionData['zitadel_expires_in'] = $zitadelTokenData['expires_in'] ?? 3600;
        }

        session($sessionData);
        session()->save();

        \Log::info('Google login session saved', [
            'user_id' => $googleUser->getId(),
            'email' => $googleUser->getEmail(),
            'has_zitadel_token' => isset($zitadelTokenData['access_token']),
            'session_id' => session()->getId()
        ]);

        return $sessionData;
    }

    /**
     * Enhanced session validation for both providers
     */
    public static function hasValidSessionEnhanced()
    {
        $loginSuccess = session('login_success', false);
        $userId = session('zitadel_user_id');
        $provider = self::getLoginProvider();
        $hasZitadelToken = !empty(session('zitadel_token'));
        
        // Temporary debug logging
        \Log::debug('Session validation debug', [
            'login_success' => $loginSuccess,
            'user_id' => $userId,
            'provider' => $provider,
            'has_zitadel_token' => $hasZitadelToken,
            'all_session_keys' => array_keys(session()->all())
        ]);
        
        if (!$loginSuccess || !$userId) {
            return false;
        }

        // For Google login, we might not always have Zitadel token
        if ($provider === 'google') {
            return true; // Google login is valid if we have login_success and user_id
        }

        // For Zitadel login, we need the token
        return $hasZitadelToken;
    }

    /**
     * Generate PKCE code challenge for OAuth
     */
    public static function generateCodeChallenge()
    {
        $codeVerifier = bin2hex(random_bytes(32));
        session(['zitadel_code_verifier' => $codeVerifier]);
        
        return self::base64urlEncode(hash('sha256', $codeVerifier, true));
    }

    /**
     * Base64 URL encode helper for PKCE
     */
    private static function base64urlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Get stored code verifier for PKCE
     */
    public static function getCodeVerifier()
    {
        return session('zitadel_code_verifier');
    }
}