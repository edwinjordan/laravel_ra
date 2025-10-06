<?php

use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Http\Middleware\RedirectIfAuthenticatedToZitadel;
use App\Services\ZitadelSession;
use Illuminate\Support\Facades\Http;
// Halaman login - redirect ke Zitadel jika sudah login
Route::get('/login', function () {
    return view('auth.login');
})->name('login');

// Route untuk redirect ke Zitadel

Route::get('/auth/zitadel', function () {
    // Debug: Check session validation methods
    $hasValidSession = ZitadelSession::hasValidSession();
    $isTokenExpired = ZitadelSession::isTokenExpired();
    $hasToken = !empty(session('zitadel_token'));
    $loginSuccess = session('login_success', false);
    
    // Log debug information
    \Log::info('Zitadel Auth Route - Session Check', [
        'hasValidSession' => $hasValidSession,
        'isTokenExpired' => $isTokenExpired,
        'hasToken' => $hasToken,
        'loginSuccess' => $loginSuccess,
        'zitadel_user_id' => session('zitadel_user_id'),
        'login_timestamp' => session('login_timestamp'),
        'zitadel_expires_in' => session('zitadel_expires_in'),
        'user_agent' => request()->userAgent(),
        'session_id' => session()->getId()
    ]);
    // ✅ ENABLE: Hanya redirect ke dashboard jika SEMUA kondisi terpenuhi
    if ($hasValidSession && !$isTokenExpired && $hasToken && $loginSuccess) {
        \Log::info('User has valid Zitadel session, redirecting to dashboard');
        return redirect()->route('dashboard');
    }
    
    // ✅ ENABLE: Clear session jika ada data tidak valid atau expired
    if (session()->has('zitadel_user_id') && (!$hasValidSession || $isTokenExpired || !$loginSuccess)) {
        \Log::info('Clearing invalid/expired Zitadel session data', [
            'reason' => [
                'hasValidSession' => $hasValidSession,
                'isTokenExpired' => $isTokenExpired, 
                'loginSuccess' => $loginSuccess,
                'hasZitadelUserId' => session()->has('zitadel_user_id')
            ]
        ]);
        ZitadelSession::clear();
        
        // Force session save after clear
        session()->save();
    }

    // ✅ Additional check: Jika user baru saja logout, jangan redirect ke Zitadel
    if (session()->has('recently_logged_out')) {
        \Log::info('User recently logged out, clearing flag and showing login page');
        session()->forget('recently_logged_out');
        return redirect()->route('login')->with('message', 'Silakan login kembali jika diperlukan.');
    }

    \Log::info('Creating new Zitadel OAuth request');

    $params = [
        'client_id' => config('services.zitadel.client_id'),
        'redirect_uri' => config('services.zitadel.redirect'),
        'response_type' => 'code',
        'scope' => 'openid email profile urn:zitadel:iam:org:project:roles',
        'state' => bin2hex(random_bytes(32)),
        // ✅ Add prompt=login to force fresh authentication after logout
        'prompt' => 'login',
        'code_challenge' => ZitadelSession::generateCodeChallenge(),
        'code_challenge_method' => 'S256', 
    ];

    $baseUrl = env('ZITADEL_ISSUER') . '/oauth/v2/authorize';
    
    \Log::info('Redirecting to Zitadel OAuth', [
        'redirect_url' => $baseUrl,
        'client_id' => $params['client_id'],
        'redirect_uri' => $params['redirect_uri'],
        'has_prompt_login' => true
    ]);
    
    return redirect()->away($baseUrl . '?' . http_build_query($params));
})->name('auth.zitadel');

Route::get('/debug-zitadel', function () {
    return Socialite::driver('zitadel')->redirect()->getTargetUrl();
});

// Debug session status
Route::get('/debug-session', function () {
    return response()->json([
        'session_status' => [
            'has_valid_session' => ZitadelSession::hasValidSession(),
            'is_token_expired' => ZitadelSession::isTokenExpired(),
            'login_success' => session('login_success'),
            'zitadel_user_id' => session('zitadel_user_id'),
            'zitadel_token_exists' => session('zitadel_token') !== null,
            'login_timestamp' => session('login_timestamp'),
        ],
        'middleware_conditions' => [
            'auth_check' => Auth::check(),
            'should_redirect_to_zitadel' => ZitadelSession::hasValidSession() && !ZitadelSession::isTokenExpired()
        ],
        'user_data' => ZitadelSession::getUserData(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session');

// ==================== GOOGLE OAUTH ROUTES ====================

// Route untuk redirect ke Google OAuth
Route::get('/auth/google', function () {
    \Log::info('Redirecting to Google OAuth', [
        'timestamp' => now()->toISOString(),
        'session_id' => session()->getId()
    ]);

    // Check if already has valid session
    if (ZitadelSession::hasValidSessionEnhanced() && !ZitadelSession::isTokenExpired()) {
        \Log::info('User already has valid session, redirecting to dashboard');
        return redirect()->route('dashboard');
    }

    return Socialite::driver('google')
        ->scopes(['openid', 'profile', 'email'])
        ->redirect();
})->name('auth.google');

// Google OAuth Callback
Route::get('/auth/google/callback', function () {
    \Log::info('=== Google OAuth Callback Started ===', [
        'url' => request()->fullUrl(),
        'params' => request()->all(),
        'session_id' => session()->getId()
    ]);

    try {
        // Check for OAuth errors
        if (request()->has('error')) {
            $error = request()->get('error');
            $errorDescription = request()->get('error_description', 'Unknown error');
            
            \Log::error('Google OAuth Error', [
                'error' => $error,
                'error_description' => $errorDescription,
                'full_params' => request()->all()
            ]);
            
            return redirect()->route('login')->with('error', 
                'Google OAuth Error: ' . $errorDescription);
        }

        // Get user from Google
        $googleUser = Socialite::driver('google')->stateless()->user();
        
        if (!$googleUser) {
            throw new \Exception('Failed to get user data from Google');
        }

        \Log::info('=== Google User Data Retrieved ===', [
            'user_id' => $googleUser->getId(),
            'email' => $googleUser->getEmail(),
            'name' => $googleUser->getName(),
            'has_token' => !empty($googleUser->token),
            'avatar' => $googleUser->getAvatar()
        ]);

        // Validate required user data
        $userId = $googleUser->getId();
        $email = $googleUser->getEmail();
        $name = $googleUser->getName();

        if (!$userId || !$email) {
            throw new \Exception('Required user data (ID or email) missing from Google response');
        }

        // Create/update user in database
        $localUser = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name ?: ('Google User ' . substr($userId, -8)),
                'email' => $email,
                'password' => bcrypt(str()->random(32)),
                'email_verified_at' => now(), // Google accounts are verified
            ]
        );

        \Log::info('User saved to database', [
            'local_user_id' => $localUser->id,
            'email' => $localUser->email
        ]);

        // Login user dengan Laravel Auth
        Auth::login($localUser, true);

        // ====== TOKEN EXCHANGE WITH ZITADEL (Optional) ======
        // Coba exchange Google token dengan Zitadel token jika diperlukan
        $zitadelTokenData = null;
        
        try {
            // This is optional - you might want to exchange Google token for Zitadel token
            // if your backend services need Zitadel tokens
            \Log::info('Attempting Google to Zitadel token exchange...');
            
            // Example: Call Zitadel token exchange endpoint
            // $zitadelResponse = Http::post(env('ZITADEL_ISSUER') . '/oauth/v2/token', [
            //     'grant_type' => 'urn:ietf:params:oauth:grant-type:token-exchange',
            //     'subject_token' => $googleUser->token,
            //     'subject_token_type' => 'urn:ietf:params:oauth:token-type:access_token',
            //     'client_id' => config('services.zitadel.client_id'),
            //     'client_secret' => config('services.zitadel.client_secret'),
            // ]);
            
            // if ($zitadelResponse->successful()) {
            //     $zitadelTokenData = $zitadelResponse->json();
            //     \Log::info('Zitadel token exchange successful');
            // }
            
        } catch (\Exception $exchangeError) {
            \Log::warning('Zitadel token exchange failed', [
                'error' => $exchangeError->getMessage()
            ]);
            // Continue without Zitadel token - Google login is still valid
        }

        // Save Google login session data
        ZitadelSession::saveGoogleSession($googleUser, $zitadelTokenData);

        \Log::info('=== Google Login Successful ===', [
            'user_id' => $localUser->id,
            'google_id' => $userId,
            'has_zitadel_token' => !empty($zitadelTokenData),
            'redirect_to' => 'dashboard'
        ]);

        // Flash success message
        session()->flash('login_success_message', 
            'Berhasil login dengan Google sebagai ' . $name);

        return redirect()->route('dashboard');

    } catch (\Exception $e) {
        \Log::error('=== Google OAuth Callback Error ===', [
            'message' => $e->getMessage(),
            'line' => $e->getLine(),
            'file' => basename($e->getFile()),
            'request_params' => request()->all(),
            'trace' => $e->getTraceAsString()
        ]);

        return redirect()->route('login')
            ->with('error', 'Google login gagal: ' . $e->getMessage());
    }
})->name('auth.google.callback');

// ==================== END GOOGLE OAUTH ROUTES ====================

Route::get('/clear-zitadel-session', function () {
    \Log::info('Manually clearing Zitadel session');
    
    // Clear semua data Zitadel dari session
    $sessionKeys = [
        'zitadel_user_id',
        'zitadel_user_data', 
        'zitadel_token',
        'zitadel_refresh_token',
        'zitadel_expires_in',
        'zitadel_raw_data',
        'login_timestamp',
        'login_success'
    ];
    
    foreach ($sessionKeys as $key) {
        session()->forget($key);
    }
    
    session()->save();
    
    return response()->json([
        'status' => 'Session cleared',
        'remaining_session' => session()->all()
    ]);
})->name('clear.zitadel.session');


Route::get('/debug-zitadel-session-validation', function () {
    return response()->json([
        'session_debug' => [
            'hasValidSession()' => ZitadelSession::hasValidSession(),
            'isTokenExpired()' => ZitadelSession::isTokenExpired(),
            'getUserData()' => ZitadelSession::getUserData(),
            'getAccessToken()' => ZitadelSession::getAccessToken() ? 'exists' : 'null',
        ],
        'raw_session_data' => [
            'zitadel_user_id' => session('zitadel_user_id'),
            'zitadel_token' => session('zitadel_token') ? 'exists' : 'null',
            'zitadel_expires_in' => session('zitadel_expires_in'),
            'login_timestamp' => session('login_timestamp'),
            'login_success' => session('login_success'),
        ],
        'session_conditions' => [
            'has_user_id' => !empty(session('zitadel_user_id')),
            'has_token' => !empty(session('zitadel_token')),
            'has_login_success' => session('login_success') === true,
            'login_timestamp_valid' => !empty(session('login_timestamp')),
        ],
        'all_session_keys' => array_keys(session()->all())
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session.validation');

Route::get('/callback', function () {
    \Log::info('=== OAuth Callback Started ===', [
        'url' => request()->fullUrl(),
        'params' => request()->all(),
        'session_id' => session()->getId()
    ]);

    try {
        // Check for OAuth errors from Zitadel
        if (request()->has('error')) {
            $error = request()->get('error');
            $errorDescription = request()->get('error_description', 'Unknown error');
            
            \Log::error('OAuth Error from Zitadel', [
                'error' => $error,
                'error_description' => $errorDescription,
                'full_params' => request()->all()
            ]);
            
            return redirect()->route('login')->with('error', 
                'OAuth Error: ' . $errorDescription);
        }

        // Validate authorization code
        $code = request()->query('code');
        $state = request()->query('state');
        
        if (!$code) {
            throw new \Exception('Authorization code tidak ditemukan dalam callback URL');
        }

        \Log::info('Authorization code received', [
            'code_length' => strlen($code),
            'has_state' => !empty($state),
            'state_length' => $state ? strlen($state) : 0,
            'session_id_before' => session()->getId(),
            'has_code_verifier' => !empty(session('zitadel_code_verifier'))
        ]);

        // ✅ FIXED: Manual token exchange dengan PKCE support
        $tokenEndpoint = env('ZITADEL_ISSUER') . '/oauth/v2/token';
        $clientId = config('services.zitadel.client_id');
        $clientSecret = config('services.zitadel.client_secret');
        $redirectUri = config('services.zitadel.redirect');
        $codeVerifier = ZitadelSession::getCodeVerifier();

        if (!$codeVerifier) {
            throw new \Exception('Code verifier tidak ditemukan di session');
        }

        \Log::info('Preparing token exchange', [
            'endpoint' => $tokenEndpoint,
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'has_code_verifier' => !empty($codeVerifier),
            'code_verifier_length' => strlen($codeVerifier)
        ]);

        // Manual token exchange request dengan PKCE
        $tokenResponse = Http::asForm()->post($tokenEndpoint, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code_verifier' => $codeVerifier, // ✅ FIXED: Add code_verifier
        ]);

        if (!$tokenResponse->successful()) {
            $errorBody = $tokenResponse->body();
            \Log::error('Token exchange failed', [
                'status' => $tokenResponse->status(),
                'body' => $errorBody,
                'headers' => $tokenResponse->headers()
            ]);
            
            $errorData = $tokenResponse->json();
            $errorMessage = $errorData['error_description'] ?? $errorData['error'] ?? 'Token exchange failed';
            throw new \Exception('Token exchange failed: ' . $errorMessage);
        }

        $tokenData = $tokenResponse->json();
        
        \Log::info('Token exchange successful', [
            'has_access_token' => !empty($tokenData['access_token']),
            'token_type' => $tokenData['token_type'] ?? null,
            'expires_in' => $tokenData['expires_in'] ?? null,
            'has_refresh_token' => !empty($tokenData['refresh_token']),
            'has_id_token' => !empty($tokenData['id_token'])
        ]);

        // Get user info using access token
        $userInfoEndpoint = env('ZITADEL_ISSUER') . '/oidc/v1/userinfo';
        $userInfoResponse = Http::withToken($tokenData['access_token'])->get($userInfoEndpoint);

        if (!$userInfoResponse->successful()) {
            throw new \Exception('Failed to get user info from Zitadel');
        }

        $userInfo = $userInfoResponse->json();
        
        \Log::info('=== Zitadel User Info Retrieved ===', [
            'user_id' => $userInfo['sub'] ?? null,
            'email' => $userInfo['email'] ?? null,
            'name' => $userInfo['name'] ?? null,
            'preferred_username' => $userInfo['preferred_username'] ?? null,
            'user_info_keys' => array_keys($userInfo)
        ]);

        // Extract user data
        $userId = $userInfo['sub'];
        $email = $userInfo['email'];
        $name = $userInfo['name'];

        if (!$userId) {
            throw new \Exception('User ID tidak ditemukan dari Zitadel response');
        }

        // Email fallback handling
        if (!$email) {
            $email = $userInfo['preferred_username'] ?? 
                     $userInfo['username'] ?? null;
            
            if (!$email) {
                $email = 'user_' . substr(md5($userId), 0, 8) . '@zitadel.local';
                \Log::warning('Generated fallback email', ['email' => $email]);
            }
        }

        // Name fallback handling
        if (!$name) {
            $name = $userInfo['given_name'] ?? 
                    $userInfo['preferred_username'] ?? 
                    $userInfo['username'] ?? 
                    ('User ' . substr($userId, -8));
        }

        \Log::info('Processed user data', [
            'id' => $userId,
            'email' => $email,
            'name' => $name,
            'nickname' => $name
        ]);
        
        // Update or create user in database
        $localUser = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'email' => $email,
                'password' => bcrypt(str()->random(32)),
                'email_verified_at' => now(),
            ]
        );

        \Log::info('User saved to database', [
            'local_user_id' => $localUser->id,
            'email' => $localUser->email
        ]);

        // ✅ PERBAIKAN: Login user dan regenerate session dengan hati-hati
        Auth::login($localUser, true);
        
        // ✅ PERBAIKAN: Simpan session data sebelum regenerate
        $sessionData = [
            'login_success' => true,
            'login_provider' => 'zitadel', // ✅ Add provider info
            'zitadel_user_id' => $userId,
            'zitadel_user_data' => [
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'preferred_username' => $userInfo['preferred_username'] ?? null,
                'avatar' => $userInfo['picture'] ?? null,
            ],
            'zitadel_token' => $tokenData['access_token'],
            'zitadel_refresh_token' => $tokenData['refresh_token'] ?? null,
            'zitadel_expires_in' => $tokenData['expires_in'] ?? 3600,
            'zitadel_id_token' => $tokenData['id_token'] ?? null,
            'zitadel_raw_data' => $userInfo,
            'login_timestamp' => now()->toISOString(),
        ];

        // ✅ PERBAIKAN: Simplified session save with proper verification
        try {
            // Put all data to session at once
            session($sessionData);
            session()->save();
            
            // Clear code verifier setelah berhasil
            session()->forget('zitadel_code_verifier');
            
            // Verify critical data is saved
            $criticalKeys = ['login_success', 'zitadel_user_id', 'zitadel_token'];
            $sessionSaved = true;
            
            foreach ($criticalKeys as $key) {
                if (!session()->has($key)) {
                    $sessionSaved = false;
                    break;
                }
            }
            
            \Log::info('Session save result', [
                'session_id' => session()->getId(),
                'session_saved' => $sessionSaved,
                'critical_keys_verified' => array_map(fn($key) => session()->has($key), $criticalKeys)
            ]);
            
        } catch (\Exception $sessionError) {
            \Log::error('Session save failed', [
                'error' => $sessionError->getMessage()
            ]);
            $sessionSaved = false;
        }

        if (!$sessionSaved) {
            throw new \Exception('Failed to save session data after multiple attempts');
        }

        \Log::info('=== Login Successful ===', [
            'user_id' => $localUser->id,
            'zitadel_id' => $userId,
            'session_saved' => $sessionSaved,
          
            'session_id_final' => session()->getId(),
            'redirect_to' => 'dashboard'
        ]);

        // Flash success message
        session()->flash('login_success_message', 'Berhasil login dengan Zitadel sebagai ' . $name);
        
        return redirect()->route('dashboard');
        
    } catch (\Laravel\Socialite\Two\InvalidStateException $e) {
        \Log::error('Invalid State Exception', [
            'message' => $e->getMessage(),
            'request_params' => request()->all()
        ]);
        
        return redirect()->route('login')
            ->with('error', 'Session tidak valid. Silakan coba login lagi.');
            
    } catch (\GuzzleHttp\Exception\ClientException $e) {
        $response = $e->getResponse();
        $statusCode = $response->getStatusCode();
        $body = $response->getBody()->getContents();
        
        \Log::error('Zitadel API Client Error', [
            'status_code' => $statusCode,
            'response_body' => $body,
            'request_params' => request()->all(),
            'trace' => $e->getTraceAsString()
        ]);
        
        $errorInfo = 'Unknown error';
        if ($decodedBody = json_decode($body, true)) {
            $errorInfo = $decodedBody['error_description'] ?? $decodedBody['error'] ?? $errorInfo;
        }
        
        return redirect()->route('login')
            ->with('error', 'Login gagal: ' . $errorInfo);
            
    } catch (\Exception $e) {
        \Log::error('=== OAuth Callback Error ===', [
            'message' => $e->getMessage(),
            'line' => $e->getLine(),
            'file' => basename($e->getFile()),
            'request_params' => request()->all(),
            'trace' => $e->getTraceAsString()
        ]);
        
        // Clear code verifier on error
        session()->forget('zitadel_code_verifier');
        
        $userMessage = 'Login gagal';
        if (strpos($e->getMessage(), 'code_verifier') !== false) {
            $userMessage .= ': PKCE validation error';
        } elseif (strpos($e->getMessage(), 'Authorization code') !== false) {
            $userMessage .= ': Kode otorisasi tidak valid';
        } elseif (strpos($e->getMessage(), 'Token exchange') !== false) {
            $userMessage .= ': Gagal pertukaran token';
        } elseif (strpos($e->getMessage(), 'User ID') !== false) {
            $userMessage .= ': Data user tidak lengkap';
        } elseif (strpos($e->getMessage(), 'session data') !== false) {
            $userMessage .= ': Gagal menyimpan data session';
        } else {
            $userMessage .= ': ' . (strlen($e->getMessage()) > 100 ? 
                                  substr($e->getMessage(), 0, 100) . '...' : 
                                  $e->getMessage());
        }
        
        return redirect()->route('login')
            ->with('error', $userMessage);
    }
})->name('callback');

// Dashboard - hanya untuk yang sudah login OAuth
Route::get('/dashboard', function () {
    $sessionId = session()->getId();
    $hasValidSession = ZitadelSession::hasValidSessionEnhanced(); // ✅ FIXED: Use enhanced method
    $loginProvider = ZitadelSession::getLoginProvider();
    
    \Log::info('Dashboard access attempt', [
        'session_id' => $sessionId,
        'has_valid_session' => $hasValidSession,
        'login_provider' => $loginProvider,
        'zitadel_user_id' => session('zitadel_user_id'),
        'login_success' => session('login_success'),
        'user_agent' => request()->userAgent()
    ]);
    
    // ✅ PERBAIKAN: Redirect ke login jika session hilang
    if (!$hasValidSession || !session('login_success')) {
        \Log::warning('Session lost on dashboard access, redirecting to login', [
            'has_valid_session' => $hasValidSession,
            'login_success' => session('login_success'),
            'session_keys' => array_keys(session()->all())
        ]);
        
        return redirect()->route('login')
            ->with('error', 'Session habis. Silakan login kembali.');
    }
    
    return view('dashboard', [
        'sessionData' => ZitadelSession::getDisplayData(),
        'sessionId' => $sessionId,
        'sessionKeys' => array_keys(session()->all())
    ]);
})->name('dashboard');

Route::post('/logout_app', function () {
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    // \Log::info('Starting Zitadel logout app process');
    
    // // Clear Zitadel session data SEBELUM redirect
    $zitadelDomain = env('ZITADEL_ISSUER', config('services.zitadel.base_uri'));
    $idToken = session('zitadel_token');
    $postLogoutRedirectUri = "http://example-app.test/logout";
 
    // Build Zitadel logout URL
    $url = $zitadelDomain . "/oidc/v1/end_session?" . http_build_query([
        'id_token_hint' => $idToken,
        'post_logout_redirect_uri' => $postLogoutRedirectUri
    ]);
     

    // ✅ Clear local session BEFORE calling Zitadel end_session
    //ZitadelSession::clear();
    // Auth::logout();
    
    // // Set logout flag
    // session(['recently_logged_out' => true]);
    // session()->save();

    // Call Zitadel end_session endpoint
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // \Log::info('Zitadel end_session response', [
    //     'http_code' => $httpcode, 
    //     'response' => $response
    // ]);

    return redirect()->to('logout');
})->name('logout_app');

// Logout
Route::get('/logout', function () {
    \Log::info('Starting logout process', [
        'user_id' => Auth::id(),
        'session_id' => session()->getId(),
        'has_zitadel_session' => ZitadelSession::hasValidSession()
    ]);
    // Clear Zitadel session data
    // ZitadelSession::clear();
    
    // Laravel logout
    Auth::logout();
    
    
    // // Invalidate and regenerate session
    // request()->session()->invalidate();
    // request()->session()->regenerateToken();
    
    // // Set flag lagi setelah regenerate session
    // session(['recently_logged_out' => true]);
    // session()->save();
    
    // \Log::info('User logged out successfully');

    return redirect('login')->with('message', 'Anda telah berhasil logout.');
})->name('logout');

// Route untuk test callback (hanya untuk debugging)
Route::get('/test-callback', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'Callback route dapat diakses',
        'timestamp' => now(),
        'auth_status' => Auth::check() ? 'authenticated' : 'guest'
    ]);
})->name('test.callback');

// Route untuk melihat session data (debugging)
Route::get('/session-info', function () {
    return response()->json([
        'zitadel_session_helper' => \App\Services\ZitadelSession::getAllData(),
        'zitadel_display_data' => \App\Services\ZitadelSession::getDisplayData(),
        'session_validation' => [
            'has_valid_session' => \App\Services\ZitadelSession::hasValidSession(),
            'is_token_expired' => \App\Services\ZitadelSession::isTokenExpired(),
            'user_email' => \App\Services\ZitadelSession::getUserEmail(),
            'user_name' => \App\Services\ZitadelSession::getUserName(),
            'session_duration' => \App\Services\ZitadelSession::getSessionDuration()
        ],
        'raw_session_data' => [
            'zitadel_user_id' => session('zitadel_user_id'),
            'zitadel_user_data' => session('zitadel_user_data'),
            'zitadel_token' => session('zitadel_token') ? 'exists' : 'not found',
            'zitadel_refresh_token' => session('zitadel_refresh_token') ? 'exists' : 'not found',
            'login_timestamp' => session('login_timestamp'),
            'login_success' => session('login_success'),
        ],
        'all_session' => session()->all(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('session.info');

// Add this route for monitoring session persistence
Route::get('/session-monitor', function () {
    $sessionId = session()->getId();
    $sessionFile = storage_path('framework/sessions/sess_' . $sessionId);
    
    return response()->json([
        'session_info' => [
            'session_id' => $sessionId,
            'session_file_exists' => file_exists($sessionFile),
            'session_file_size' => file_exists($sessionFile) ? filesize($sessionFile) : 0,
            'session_file_modified' => file_exists($sessionFile) ? date('Y-m-d H:i:s', filemtime($sessionFile)) : null,
        ],
        'session_config' => [
            'driver' => config('session.driver'),
            'lifetime' => config('session.lifetime'),
            'path' => config('session.path'),
            'domain' => config('session.domain'),
            'secure' => config('session.secure'),
            'http_only' => config('session.http_only'),
            'same_site' => config('session.same_site'),
        ],
        'zitadel_session_status' => [
            'has_valid_session' => ZitadelSession::hasValidSession(),
            'is_token_expired' => ZitadelSession::isTokenExpired(),
            'login_success' => session('login_success'),
            'user_id' => session('zitadel_user_id'),
            'login_timestamp' => session('login_timestamp'),
        ],
        'all_session_keys' => array_keys(session()->all()),
        'request_info' => [
            'url' => request()->fullUrl(),
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]
    ], 200, [], JSON_PRETTY_PRINT);
})->name('session.monitor');

// Add debug route untuk test PKCE
Route::get('/debug-pkce', function () {
    try {
        $codeChallenge = ZitadelSession::generateCodeChallenge();
        $codeVerifier = ZitadelSession::getCodeVerifier();
        
        return response()->json([
            'pkce_test' => [
                'code_challenge' => $codeChallenge,
                'code_verifier' => $codeVerifier,
                'code_verifier_length' => strlen($codeVerifier),
                'code_challenge_length' => strlen($codeChallenge),
            ],
            'verification' => [
                'manual_challenge' => base64_encode(hash('sha256', $codeVerifier, true)),
                'matches_base64' => $codeChallenge === rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=')
            ],
            'session_info' => [
                'session_id' => session()->getId(),
                'has_code_verifier' => session()->has('zitadel_code_verifier')
            ]
        ], 200, [], JSON_PRETTY_PRINT);
        
    } catch (\Exception $e) {
        return response()->json([
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], 500);
    }
})->name('debug.pkce');

// Test route untuk simulate valid Google session
Route::get('/test-google-session', function () {
    // Simulate valid Google login session
    session([
        'login_success' => true,
        'login_provider' => 'google',
        'zitadel_user_id' => '102969576450829599919', // Google ID
        'zitadel_user_data' => [
            'id' => '102969576450829599919',
            'name' => 'Test User',
            'email' => 'test@gmail.com',
        ],
        'google_login_data' => [
            'access_token' => 'fake_google_token',
            'user_info' => [
                'id' => '102969576450829599919',
                'email' => 'test@gmail.com',
                'name' => 'Test User'
            ]
        ],
        'login_timestamp' => now()->toISOString(),
    ]);
    
    session()->save(); // Force save session
    
    return response()->json([
        'message' => 'Google session simulated',
        'session_data' => session()->all(),
        'has_valid_session' => ZitadelSession::hasValidSessionEnhanced(),
        'login_provider' => ZitadelSession::getLoginProvider(),
        'next_step' => 'Visit /dashboard to test'
    ], 200, [], JSON_PRETTY_PRINT);
})->name('test.google.session');

// Route to direct test dashboard with same session
Route::get('/test-dashboard-direct', function () {
    // Setup session and redirect to dashboard in one shot
    session([
        'login_success' => true,
        'login_provider' => 'google',
        'zitadel_user_id' => '102969576450829599919', 
        'zitadel_user_data' => [
            'id' => '102969576450829599919',
            'name' => 'Test User',
            'email' => 'test@gmail.com',
        ],
        'google_login_data' => [
            'access_token' => 'fake_google_token',
        ],
        'login_timestamp' => now()->toISOString(),
    ]);
    
    session()->save();
    
    // Direct redirect to dashboard
    return redirect()->route('dashboard');
})->name('test.dashboard.direct');

// Debug route for troubleshooting current session issue from log
Route::get('/debug-current-session', function () {
    $loginSuccess = session('login_success');
    $userId = session('zitadel_user_id');
    $provider = ZitadelSession::getLoginProvider();
    $hasZitadelToken = !empty(session('zitadel_token'));
    $hasValidSession = ZitadelSession::hasValidSessionEnhanced();
    
    return response()->json([
        'session_analysis' => [
            'login_success' => $loginSuccess,
            'login_success_type' => gettype($loginSuccess),
            'user_id' => $userId,
            'provider' => $provider,
            'has_zitadel_token' => $hasZitadelToken,
            'has_valid_session' => $hasValidSession,
        ],
        'full_session' => session()->all(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.current.session');