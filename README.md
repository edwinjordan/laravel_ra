# Laravel Zitadel OAuth Integration

This Laravel application demonstrates complete OAuth integration with Zitadel, including session management, user authentication, and modern UI components.

## Features

### 🔐 OAuth Authentication
- Zitadel OAuth 2.0 integration using Socialite
- Custom Zitadel provider for seamless authentication
- Secure token handling and session management
- Auto-redirect functionality for authenticated users

### 📱 Modern UI Components
- Responsive login page with Tailwind CSS
- Loading states and user feedback
- Professional dashboard with session information
- Mobile-friendly design

### 🛡️ Session Management
- Comprehensive session data persistence
- Token expiration handling
- Helper service for easy session access
- Secure session cleanup on logout

### 🧪 Testing & Debugging
- Comprehensive test suite for session functionality
- Debug routes for session inspection
- Detailed error handling and logging

## Quick Start

### 1. Environment Setup

Copy and configure your environment file:
```bash
cp .env.example .env
```

Add your Zitadel configuration:
```env
# Zitadel OAuth Configuration
ZITADEL_CLIENT_ID=your_client_id
ZITADEL_CLIENT_SECRET=your_client_secret
ZITADEL_REDIRECT_URI=http://localhost:8000/callback
ZITADEL_BASE_URL=https://your-domain.zitadel.cloud

# Post-login redirect (optional)
POST_LOGIN_REDIRECT_URL=https://your-domain.zitadel.cloud/ui/console
```

### 2. Installation

```bash
# Install PHP dependencies
composer install

# Install and build frontend assets
npm install && npm run build

# Generate application key
php artisan key:generate

# Set up file-based sessions (recommended for OAuth)
# In .env: SESSION_DRIVER=file
```

### 3. Run the Application

```bash
php artisan serve
```

Visit `http://localhost:8000` to start the OAuth flow.

## OAuth Flow

1. **Homepage** (`/`) - Auto-redirects authenticated users to Zitadel
2. **Login Page** (`/login`) - Modern login interface with OAuth button  
3. **OAuth Redirect** (`/auth/zitadel`) - Initiates Zitadel authentication
4. **Callback** (`/callback`) - Handles OAuth response and saves session
5. **Dashboard** (`/dashboard`) - Displays user info and session data

## Session Management

### ZitadelSession Service

The `App\Services\ZitadelSession` class provides static methods for session management:

```php
use App\Services\ZitadelSession;

// Check session validity
if (ZitadelSession::hasValidSession()) {
    $userName = ZitadelSession::getUserName();
    $userEmail = ZitadelSession::getUserEmail();
    $accessToken = ZitadelSession::getAccessToken();
}

// Get formatted display data
$sessionData = ZitadelSession::getDisplayData();

// Clear session on logout
ZitadelSession::clear();
```

### Available Methods

- `hasValidSession()` - Validate current session
- `getUserData()` - Get complete user profile
- `getUserEmail()`, `getUserName()`, `getUserNickname()` - Get specific user fields
- `getAccessToken()`, `getRefreshToken()` - Get OAuth tokens
- `isTokenExpired()` - Check token expiration
- `getDisplayData()` - Get formatted data for UI
- `clear()` - Remove all session data

## Routes

| Route | Description | Auth Required |
|-------|-------------|---------------|
| `/` | Homepage with auto-redirect | No |
| `/login` | Login page | No |
| `/auth/zitadel` | OAuth initiation | No |
| `/callback` | OAuth callback | No |
| `/dashboard` | User dashboard | OAuth Session |
| `/logout` | Logout and cleanup | OAuth Session |
| `/session-info` | Debug session data | No |

## Testing

Run the session management tests:

```bash
# Run all tests
php artisan test

# Run specific session tests
./vendor/bin/phpunit tests/Feature/ZitadelSessionTest.php
```

## File Structure

```
app/
├── Http/
│   ├── Controllers/
│   └── Middleware/
│       └── RedirectIfAuthenticatedToZitadel.php
├── Providers/
│   └── AppServiceProvider.php
└── Services/
    ├── ZitadelProvider.php
    └── ZitadelSession.php

resources/
└── views/
    ├── auth/
    │   └── login.blade.php
    └── dashboard.blade.php

routes/
└── web.php

tests/
└── Feature/
    └── ZitadelSessionTest.php
```

## Documentation

- [Zitadel Session Management Documentation](./ZITADEL_SESSION_DOCUMENTATION.md)
- [Laravel Socialite Documentation](https://laravel.com/docs/socialite)
- [SocialiteProviders Zitadel](https://socialiteproviders.com/Zitadel/)

## Troubleshooting

### Common Issues

1. **Driver [zitadel] not supported**
   - Ensure `SocialiteProviders\Manager\ServiceProvider` is registered
   - Verify Zitadel provider is registered in `AppServiceProvider`

2. **Session data not persisting**
   - Use file-based sessions for OAuth flows
   - Check session configuration in `config/session.php`

3. **OAuth callback errors**
   - Verify redirect URI matches Zitadel configuration
   - Check environment variables are set correctly

### Debug Tools

- Visit `/session-info` to inspect session data
- Check Laravel logs in `storage/logs/laravel.log`
- Use browser developer tools to inspect network requests

## Security Considerations

- OAuth tokens are stored in Laravel sessions
- File-based sessions provide better OAuth compatibility
- Session data is automatically encrypted by Laravel
- Tokens expire based on Zitadel configuration
- Sensitive data is cleared on logout

---

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
