<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AuthProviderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class OAuthController extends Controller
{
    private AuthProviderManager $authManager;

    public function __construct(AuthProviderManager $authManager)
    {
        $this->authManager = $authManager;
    }

    /**
     * Redirect to OAuth provider
     */
    public function redirect(string $provider): RedirectResponse
    {
        try {
            Log::info("OAuth redirect requested", ['provider' => $provider]);

            $authProvider = $this->authManager->getProvider($provider);
            return $authProvider->redirect();

        } catch (\Exception $e) {
            Log::error("OAuth redirect failed", [
                'provider' => $provider,
                'error' => $e->getMessage()
            ]);

            return redirect()->route('login')
                ->with('error', "Login dengan {$provider} tidak tersedia saat ini.");
        }
    }

    /**
     * Handle OAuth callback
     */
    public function callback(string $provider): RedirectResponse
    {
        try {
            Log::info("OAuth callback received", ['provider' => $provider]);

            $authProvider = $this->authManager->getProvider($provider);
            $result = $authProvider->handleCallback();

            // Login user dengan Laravel Auth
            Auth::login($result['user'], true);

            // Flash success message
            session()->flash('login_success_message', $result['success_message']);

            Log::info("OAuth login successful", [
                'provider' => $provider,
                'user_id' => $result['user']->id
            ]);

            return redirect()->route('dashboard');

        } catch (\Exception $e) {
            Log::error("OAuth callback failed", [
                'provider' => $provider,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->route('login')
                ->with('error', "Login gagal: " . $e->getMessage());
        }
    }

    /**
     * Handle logout
     */
    public function logout(Request $request): RedirectResponse
    {
        Log::info('Starting multi-provider logout process', [
            'user_id' => Auth::id(),
            'session_id' => session()->getId(),
            'current_provider' => session('login_provider')
        ]);

        // Get logout URL from current provider before clearing sessions
        $logoutUrl = $this->authManager->getCurrentLogoutUrl();

        // Clear all provider sessions
        $this->authManager->clearAllSessions();

        // Laravel logout
        Auth::logout();

        // Invalidate session
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Log::info('Multi-provider logout completed');

        // If provider has specific logout URL, redirect there
        if ($logoutUrl) {
            Log::info('Redirecting to provider logout URL', ['url' => $logoutUrl]);
            return redirect()->away($logoutUrl);
        }

        return redirect()->route('login')
            ->with('message', 'Anda telah berhasil logout.');
    }

    /**
     * Clear all sessions (debug/admin function)
     */
    public function clearAllSessions(): \Illuminate\Http\JsonResponse
    {
        try {
            Log::info('Manually clearing all provider sessions');
            
            $this->authManager->clearAllSessions();
            
            return response()->json([
                'status' => 'All sessions cleared',
                'remaining_session' => session()->all()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to clear all sessions', ['error' => $e->getMessage()]);
            
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}