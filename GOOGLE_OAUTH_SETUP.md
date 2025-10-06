# Google OAuth Setup Guide

## Setup Google OAuth Credentials

### 1. Go to Google Cloud Console
- Visit: https://console.cloud.google.com/
- Select atau create a project

### 2. Enable Google+ API
- Go to "APIs & Services" > "Library"  
- Search for "Google+ API"
- Click "Enable"

### 3. Create OAuth 2.0 Credentials
- Go to "APIs & Services" > "Credentials"
- Click "Create Credentials" > "OAuth 2.0 Client ID"
- Choose "Web application"
- Add these URLs to "Authorized redirect URIs":
  ```
  http://example-app.test/auth/google/callback
  http://localhost:8000/auth/google/callback
  ```

### 4. Update .env File
Replace placeholder values in your `.env` file:

```env
# Google OAuth Configuration
GOOGLE_CLIENT_ID=your_actual_google_client_id_here
GOOGLE_CLIENT_SECRET=your_actual_google_client_secret_here
GOOGLE_REDIRECT_URI=http://example-app.test/auth/google/callback
```

### 5. Test Google Login
1. Start your Laravel server: `php artisan serve`
2. Visit: `http://example-app.test/login`
3. Click "Masuk dengan Google" button
4. Complete Google OAuth flow
5. Check dashboard for Google login information

## Available Routes

### Google OAuth Routes:
- `GET /auth/google` - Redirect to Google OAuth
- `GET /auth/google/callback` - Handle Google OAuth callback

### Zitadel OAuth Routes:
- `GET /auth/zitadel` - Redirect to Zitadel OAuth
- `GET /callback` - Handle Zitadel OAuth callback

### Debug Routes:
- `GET /debug-session` - View session data
- `GET /clear-zitadel-session` - Clear session data

## Features

### ✅ Dual Login Support
- **Zitadel OAuth**: Enterprise identity management
- **Google OAuth**: Familiar social login

### ✅ Session Management
- Unified session handling for both providers
- Provider detection in dashboard
- Token management and expiration

### ✅ Enhanced Dashboard
- Shows login provider (Google/Zitadel)
- Provider-specific styling
- Session duration tracking

### ✅ Error Handling
- Comprehensive error logging
- User-friendly error messages
- Debug information for troubleshooting

## How It Works

### Google Login Flow:
1. User clicks "Masuk dengan Google"
2. Redirected to Google OAuth
3. User grants permission
4. Google redirects to `/auth/google/callback`
5. Laravel processes Google user data
6. Creates/updates local user account
7. Saves Google session data
8. Redirects to dashboard

### Optional Zitadel Token Exchange:
The system can optionally exchange Google tokens for Zitadel tokens if your backend services require Zitadel authentication. This is configured in the callback route but commented out by default.

## Troubleshooting

### Common Issues:

1. **"Client ID not found"**
   - Check GOOGLE_CLIENT_ID in .env
   - Verify Google Cloud Console credentials

2. **"Redirect URI mismatch"** 
   - Check authorized redirect URIs in Google Console
   - Verify GOOGLE_REDIRECT_URI in .env matches

3. **"Session data not persisting"**
   - Check session driver configuration
   - Clear Laravel cache: `php artisan config:clear`

4. **"Provider detection not working"**
   - Check ZitadelSession::getLoginProvider() method
   - Verify session('login_provider') is being set

### Debug Commands:
```bash
# Clear all caches
php artisan optimize:clear

# Check session data
curl http://example-app.test/debug-session

# Clear session
curl http://example-app.test/clear-zitadel-session
```

## Security Notes

- Google OAuth tokens are stored in Laravel sessions
- Session data is encrypted by Laravel
- Both providers use OAuth 2.0 secure flow
- Tokens expire based on provider configuration
- Sessions are cleared on logout

---

*Last updated: October 2025*