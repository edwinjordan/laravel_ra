<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\OAuthController;
use App\Services\Auth\AuthProviderManager;
use App\Services\ZitadelSession;

// ==================== CLEAN LOGIN ROUTES WITH CONTRACTS ====================

// Login page
Route::get('/login', function () {
    return view('auth.login');
})->name('login');

// OAuth redirect routes using Controller
Route::get('/auth/{provider}', [OAuthController::class, 'redirect'])
    ->where('provider', '[a-zA-Z0-9-_]+')
    ->name('auth.redirect');

// Authentication callback (supports all protocols)
Route::match(['GET', 'POST'], '/auth/{provider}/callback', [OAuthController::class, 'callback'])
    ->where('provider', '[a-zA-Z0-9-_]+')
    ->name('auth.callback');

// Unified callback route (backward compatibility)
Route::get('/callback', function () {
    // Determine provider from session or request
    $provider = session('login_provider', 'zitadel');
    
    return app(OAuthController::class)->callback($provider);
})->name('callback');

// Dashboard with new Authentication system support
Route::get('/dashboard', function () {
    // Check if user is authenticated using Laravel's built-in auth
    if (!auth()->check()) {
        \Log::warning('User not authenticated, redirecting to login');
        return redirect()->route('login')
            ->with('error', 'Session habis. Silakan login kembali.');
    }

    // Get session data from the new authentication system
    $authProvider = session('auth_provider', 'unknown');
    $authProtocol = session('auth_protocol', 'unknown');
    $userData = session('user_data', []);
    $accessToken = session('access_token');
    $expiresAt = session('token_expires_at');
    
    // Check if token is expired
    $isTokenExpired = $expiresAt && $expiresAt <= time();
    
    if ($isTokenExpired) {
        \Log::warning('Token expired, redirecting to login');
        return redirect()->route('login')
            ->with('error', 'Token telah kedaluwarsa. Silakan login kembali.');
    }
    
    return view('dashboard', [
        'sessionData' => [
            'is_valid' => true,
            'user_data' => $userData,
            'provider' => $authProvider,
            'protocol' => $authProtocol,
            'token_expires_at' => $expiresAt,
            'is_token_expired' => $isTokenExpired
        ],
        'provider' => $authProvider,
        'sessionId' => session()->getId(),
        'sessionKeys' => array_keys(session()->all())
    ]);
})->name('dashboard');

// Multi-provider logout
Route::post('/logout', [OAuthController::class, 'logout'])->name('logout');
Route::get('/logout', [OAuthController::class, 'logout'])->name('logout.get');

// Legacy logout route (for backward compatibility with dashboard view)
Route::post('/logout_app', [OAuthController::class, 'logout'])->name('logout_app');

// ==================== DEBUG & ADMIN ROUTES ====================

// Clear all sessions
Route::get('/clear-all-sessions', [OAuthController::class, 'clearAllSessions'])
    ->name('clear.all.sessions');

// Debug current session with new Authentication system
Route::get('/debug-session-provider', function () {
    return response()->json([
        'new_auth_system' => [
            'laravel_auth_check' => auth()->check(),
            'laravel_user_id' => auth()->id(),
            'auth_provider' => session('auth_provider'),
            'auth_protocol' => session('auth_protocol'),
            'access_token_exists' => session('access_token') ? 'yes' : 'no',
            'refresh_token_exists' => session('refresh_token') ? 'yes' : 'no',
            'token_expires_at' => session('token_expires_at'),
            'is_token_expired' => session('token_expires_at') ? (session('token_expires_at') <= time()) : null,
        ],
        'session_user_data' => session('user_data'),
        'full_session' => session()->all(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session.provider');

// Test new Authentication system providers
Route::get('/test-providers', function () {
    $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
    
    $results = [];
    $providerNames = ['zitadel', 'google'];
    
    foreach ($providerNames as $providerName) {
        try {
            $provider = $authManager->getProvider($providerName);
            $config = $authManager->getProviderConfiguration($providerName);
            
            $results[$providerName] = [
                'provider_class' => get_class($provider),
                'is_configured' => $config['configured'] ?? false,
                'protocol' => $config['protocol'] ?? 'unknown',
                'configuration_keys' => array_keys($config),
            ];
        } catch (\Exception $e) {
            $results[$providerName] = [
                'error' => $e->getMessage(),
                'is_configured' => false
            ];
        }
    }
    
    return response()->json([
        'provider_tests' => $results,
        'current_auth_provider' => session('auth_provider'),
        'current_auth_protocol' => session('auth_protocol'),
        'session_keys' => array_keys(session()->all())
    ], 200, [], JSON_PRETTY_PRINT);
})->name('test.providers');

// ==================== LEGACY ROUTES (BACKWARD COMPATIBILITY) ====================

// Keep old routes for backward compatibility
Route::get('/auth/zitadel', function () {
    return app(OAuthController::class)->redirect('zitadel');
})->name('auth.zitadel');

Route::get('/auth/google', function () {
    return app(OAuthController::class)->redirect('google');
})->name('auth.google');

Route::get('/auth/google/callback', function () {
    return app(OAuthController::class)->callback('google');
})->name('auth.google.callback');

// Legacy debug routes (keep existing functionality)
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
            'auth_check' => \Illuminate\Support\Facades\Auth::check(),
            'should_redirect_to_zitadel' => ZitadelSession::hasValidSession() && !ZitadelSession::isTokenExpired()
        ],
        'user_data' => ZitadelSession::getUserData(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session');

Route::get('/clear-zitadel-session', function () {
    return app(OAuthController::class)->clearAllSessions();
})->name('clear.zitadel.session');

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

// Test route untuk simulate dashboard dengan session yang valid
Route::get('/test-dashboard-with-session', function () {
    // Set valid Google session
    session([
        'login_success' => true,
        'login_provider' => 'google',
        'zitadel_user_id' => '102969576450829599919', 
        'zitadel_user_data' => [
            'id' => '102969576450829599919',
            'name' => 'Test User',
            'email' => 'test@gmail.com',
            'avatar' => 'https://via.placeholder.com/150'
        ],
        'google_login_data' => [
            'access_token' => 'fake_google_token',
        ],
        'login_timestamp' => now()->toISOString(),
    ]);
    
    session()->save();
    
    // Return dashboard view directly untuk test logout button
    $authManager = app(\App\Services\Auth\AuthProviderManager::class);
    $currentProvider = $authManager->getCurrentProvider();
    $sessionUser = $authManager->getCurrentSessionUser();
    
    return view('dashboard', [
        'sessionData' => [
            'is_valid' => true,
            'user_data' => $sessionUser,
            'provider' => $currentProvider ? $currentProvider->getProviderName() : 'google'
        ],
        'provider' => $currentProvider ? $currentProvider->getProviderName() : 'google',
        'sessionId' => session()->getId(),
        'sessionKeys' => array_keys(session()->all())
    ]);
})->name('test.dashboard.with.session');

// Simple test route for logout_app
Route::get('/test-logout-button', function () {
    return response()->json([
        'logout_routes' => [
            'logout' => route('logout'),
            'logout.get' => route('logout.get'),
            'logout_app' => route('logout_app'),
        ],
        'test_form' => '<form method="POST" action="' . route('logout_app') . '">
                        <input type="hidden" name="_token" value="' . csrf_token() . '">
                        <button type="submit">Test Logout</button>
                       </form>'
    ], 200, [], JSON_PRETTY_PRINT);
})->name('test.logout.button');