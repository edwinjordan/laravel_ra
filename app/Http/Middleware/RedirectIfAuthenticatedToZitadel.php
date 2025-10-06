<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use App\Services\ZitadelSession;

class RedirectIfAuthenticatedToZitadel
{
    /**
     * Handle an incoming request.
     * 
     * Jika user sudah authenticated dengan Zitadel, redirect ke Zitadel console
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Cek jika user sudah login dengan Zitadel dan session masih valid
        if (ZitadelSession::hasValidSession() && !ZitadelSession::isTokenExpired()) {
            // Log untuk debugging
            \Log::info('User already authenticated with Zitadel, redirecting', [
                'user_id' => ZitadelSession::getUserId(),
                'user_email' => ZitadelSession::getUserEmail(),
                'session_duration' => ZitadelSession::getSessionDuration()
            ]);
            
            // Redirect ke URL Zitadel console
            $redirectUrl = env('POST_LOGIN_REDIRECT_URL', 'https://dev-apps-dwjvvp.us1.zitadel.cloud');
            return redirect($redirectUrl);
        }

        
        // Jika token expired, clear session
        if (ZitadelSession::hasValidSession() && ZitadelSession::isTokenExpired()) {
            \Log::info('Zitadel session expired, clearing session');
            ZitadelSession::clear();
        }

        return $next($request);
    }
}
