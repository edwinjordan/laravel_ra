<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\OAuthController;

/*
|--------------------------------------------------------------------------
| Authentication Routes (Contract-Based System)
|--------------------------------------------------------------------------
|
| These routes handle authentication using the new contract-based system
| that supports multiple protocols: OAuth2, OIDC, and SAML.
|
*/

// ==================== MAIN AUTHENTICATION ROUTES ====================

// Login page
Route::get('/login', function () {
    return view('auth.login');
})->name('login');

// Authentication redirect (supports all protocols)
Route::get('/auth/{provider}', [OAuthController::class, 'redirect'])
    ->where('provider', '[a-zA-Z0-9-_]+')
    ->name('auth.redirect');

// Authentication callback (supports all protocols)
Route::match(['GET', 'POST'], '/auth/{provider}/callback', [OAuthController::class, 'callback'])
    ->where('provider', '[a-zA-Z0-9-_]+')
    ->name('auth.callback');

// Logout routes
Route::post('/logout', [OAuthController::class, 'logout'])->name('logout');
Route::get('/logout', [OAuthController::class, 'logout'])->name('logout.get');
Route::post('/logout/{provider}', [OAuthController::class, 'logout'])->name('logout.provider');

// Provider metadata (SAML metadata, OIDC discovery, etc.)
Route::get('/auth/{provider}/metadata', [OAuthController::class, 'metadata'])
    ->where('provider', '[a-zA-Z0-9-_]+')
    ->name('auth.metadata');

// ==================== API ROUTES ====================

Route::prefix('api/auth')->group(function () {
    
    // Authentication status
    Route::get('/status', [OAuthController::class, 'status'])->name('auth.api.status');
    
    // Available providers
    Route::get('/providers', [OAuthController::class, 'providers'])->name('auth.api.providers');
    
    // Token refresh
    Route::post('/refresh', [OAuthController::class, 'refreshToken'])->name('auth.api.refresh');
    
    // Provider validation
    Route::get('/validate/{provider}', [OAuthController::class, 'validateProvider'])
        ->where('provider', '[a-zA-Z0-9-_]+')
        ->name('auth.api.validate');
    
    // Authentication statistics
    Route::get('/statistics', [OAuthController::class, 'statistics'])->name('auth.api.statistics');
    
});

// ==================== PROTECTED DASHBOARD ====================

// Dashboard with multi-provider support
Route::get('/dashboard', function () {
    $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
    
    if (!$authManager->hasAnyValidSession()) {
        \Log::warning('No valid session found, redirecting to login');
        return redirect()->route('login')
            ->with('error', 'Session habis. Silakan login kembali.');
    }

    $currentProvider = $authManager->getCurrentProvider();
    $sessionUser = $authManager->getCurrentSessionUser();
    
    return view('dashboard', [
        'sessionData' => [
            'is_valid' => true,
            'user_data' => $sessionUser?->toArray() ?? [],
            'provider' => $currentProvider ? $currentProvider->getProviderName() : 'unknown',
            'protocol' => $currentProvider ? $currentProvider->getProtocol() : 'unknown',
            'is_token_expired' => $authManager->isCurrentTokenExpired(),
        ],
        'provider' => $currentProvider ? $currentProvider->getProviderName() : 'unknown',
        'protocol' => $currentProvider ? $currentProvider->getProtocol() : 'unknown',
        'capabilities' => $currentProvider ? $currentProvider->getCapabilities() : [],
        'sessionId' => session()->getId(),
        'sessionKeys' => array_keys(session()->all())
    ]);
})->name('dashboard');

// ==================== ADMIN/DEBUG ROUTES ====================

Route::middleware(['auth'])->prefix('admin/auth')->group(function () {
    
    // Clear all sessions (admin function)
    Route::post('/clear-sessions', [OAuthController::class, 'clearAllSessions'])
        ->name('auth.admin.clear_sessions');
    
    // Authentication events and logs
    Route::get('/events', function () {
        $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
        
        return response()->json([
            'events' => $authManager->getAuthenticationEvents(),
            'statistics' => $authManager->getAuthenticationStats(),
            'providers' => $authManager->getProviderConfigurations(),
        ], 200, [], JSON_PRETTY_PRINT);
    })->name('auth.admin.events');
    
    // Provider diagnostics
    Route::get('/diagnostics/{provider}', function (string $provider) {
        $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
        $authProvider = $authManager->getProvider($provider);
        
        if (!$authProvider) {
            abort(404, "Provider {$provider} not found");
        }
        
        return response()->json([
            'provider' => $provider,
            'protocol' => $authProvider->getProtocol(),
            'configured' => $authProvider->isConfigured(),
            'has_valid_session' => $authProvider->hasValidSession(),
            'is_token_expired' => $authProvider->isTokenExpired(),
            'capabilities' => $authProvider->getCapabilities(),
            'metadata' => $authProvider->getMetadata(),
            'validation' => $authManager->validateProviderConfiguration($provider),
        ], 200, [], JSON_PRETTY_PRINT);
    })->where('provider', '[a-zA-Z0-9-_]+')->name('auth.admin.diagnostics');
    
});

// ==================== DEVELOPMENT/DEBUG ROUTES ====================

if (app()->environment('local') && config('authentication.development.enable_debug_routes', false)) {
    
    Route::prefix('debug/auth')->group(function () {
        
        // Test authentication flow
        Route::get('/test/{provider}', function (string $provider) {
            return redirect()->route('auth.redirect', ['provider' => $provider, 'test' => 'true']);
        })->name('auth.debug.test');
        
        // Mock authentication (for testing)
        Route::get('/mock/{provider}', function (string $provider) {
            $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
            
            // Create mock user data
            $mockUserData = \App\Contracts\Authentication\Data\UserData::fromArray([
                'id' => 'mock_' . uniqid(),
                'email' => 'mock@example.com',
                'name' => 'Mock User',
                'provider' => $provider,
            ]);
            
            // Create mock user
            $user = \App\Models\User::firstOrCreate(
                ['email' => 'mock@example.com'],
                ['name' => 'Mock User', 'email_verified_at' => now()]
            );
            
            // Login
            \Auth::login($user);
            
            // Set session data
            session([
                'auth_provider' => $provider,
                'login_success' => true,
                'user_data' => $mockUserData->toArray(),
            ]);
            
            return redirect()->route('dashboard')->with('success', 'Mock authentication successful');
            
        })->name('auth.debug.mock');
        
        // Session inspection
        Route::get('/session', function () {
            return response()->json([
                'session_data' => session()->all(),
                'session_id' => session()->getId(),
                'auth_user' => \Auth::user(),
            ], 200, [], JSON_PRETTY_PRINT);
        })->name('auth.debug.session');
        
    });
}

// ==================== LEGACY ROUTES (BACKWARD COMPATIBILITY) ====================

// Keep existing routes for backward compatibility during migration
Route::get('/auth/zitadel', function () {
    return redirect()->route('auth.redirect', ['provider' => 'zitadel']);
})->name('auth.zitadel');

Route::get('/auth/google', function () {
    return redirect()->route('auth.redirect', ['provider' => 'google']);
})->name('auth.google');

Route::get('/callback', function () {
    $provider = session('login_provider', 'zitadel');
    return redirect()->route('auth.callback', ['provider' => $provider]);
})->name('callback');

// Legacy logout routes
Route::post('/logout_app', [OAuthController::class, 'logout'])->name('logout_app');

// Legacy debug routes (keep existing functionality)
Route::get('/debug-session-provider', function () {
    $authManager = app(\App\Contracts\Authentication\AuthenticationManagerInterface::class);
    
    return response()->json([
        'multi_provider_status' => [
            'has_any_valid_session' => $authManager->hasAnyValidSession(),
            'current_provider' => $authManager->getCurrentProvider()?->getName(),
            'is_token_expired' => $authManager->isCurrentTokenExpired(),
            'available_providers' => $authManager->getAvailableProviders(),
        ],
        'session_user' => $authManager->getCurrentSessionUser()?->toArray(),
        'logout_url' => $authManager->getCurrentLogoutUrl(),
        'full_session' => session()->all(),
        'session_id' => session()->getId()
    ], 200, [], JSON_PRETTY_PRINT);
})->name('debug.session.provider');