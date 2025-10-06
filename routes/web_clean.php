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
    ->where('provider', 'google|zitadel')
    ->name('auth.redirect');

// OAuth callback routes using Controller  
Route::get('/auth/{provider}/callback', [OAuthController::class, 'callback'])
    ->where('provider', 'google|zitadel')
    ->name('auth.callback');

// Unified callback route (backward compatibility)
Route::get('/callback', function () {
    // Determine provider from session or request
    $provider = session('login_provider', 'zitadel');
    
    return app(OAuthController::class)->callback($provider);
})->name('callback');

// Dashboard with multi-provider support
Route::get('/dashboard', function () {
    $authManager = app(AuthProviderManager::class);
    
    if (!$authManager->hasAnyValidSession()) {
        \Log::warning('No valid session found, redirecting to login');
        return redirect()->route('login')
            ->with('error', 'Session habis. Silakan login kembali.');
    }

    $currentProvider = $authManager->getCurrentProvider();
    $sessionUser = $authManager->getCurrentSessionUser();
    
    return view('dashboard', [
        'sessionData' => $sessionUser,
        'provider' => $currentProvider ? $currentProvider->getProviderName() : 'unknown',
        'sessionId' => session()->getId(),
        'sessionKeys' => array_keys(session()->all())
    ]);
})->name('dashboard');

// Multi-provider logout
Route::post('/logout', [OAuthController::class, 'logout'])->name('logout');
Route::get('/logout', [OAuthController::class, 'logout'])->name('logout.get');

// ==================== DEBUG & ADMIN ROUTES ====================

// Clear all sessions
Route::get('/clear-all-sessions', [OAuthController::class, 'clearAllSessions'])
    ->name('clear.all.sessions');

// Debug current session with multi-provider support
Route::get('/debug-session-provider', function () {
    $authManager = app(AuthProviderManager::class);
    
    return response()->json([
        'multi_provider_status' => [
            'has_any_valid_session' => $authManager->hasAnyValidSession(),
            'current_provider' => $authManager->getCurrentProvider()?->getProviderName(),
            'is_token_expired' => $authManager->isCurrentTokenExpired(),
            'available_providers' => $authManager->getAvailableProviders(),
        ],
        'session_user' => $authManager->getCurrentSessionUser(),
        'logout_url' => $authManager->getCurrentLogoutUrl(),
        'full_session' => session()->all(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session.provider');

// Test provider instances
Route::get('/test-providers', function () {
    $authManager = app(AuthProviderManager::class);
    
    $results = [];
    foreach ($authManager->getAvailableProviders() as $providerName) {
        $provider = $authManager->getProvider($providerName);
        $results[$providerName] = [
            'name' => $provider->getProviderName(),
            'has_valid_session' => $provider->hasValidSession(),
            'is_token_expired' => $provider->isTokenExpired(),
            'session_user' => $provider->getSessionUser(),
            'logout_url' => $provider->getLogoutUrl(),
        ];
    }
    
    return response()->json([
        'provider_tests' => $results,
        'current_provider' => session('login_provider'),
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