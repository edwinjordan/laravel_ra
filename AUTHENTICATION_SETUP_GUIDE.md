# Laravel Multi-Protocol Authentication System - Setup Guide

## Overview

This document provides a complete setup guide for the Laravel Multi-Protocol Authentication system that supports OAuth2, OIDC (OpenID Connect), and SAML 2.0 authentication protocols through a unified contract-based architecture.

## Architecture Summary

### Contract System
- **Base Contract**: `AuthenticationProviderInterface` - Universal authentication methods
- **Protocol Contracts**: `OidcProviderInterface`, `SamlProviderInterface`, `OAuth2ProviderInterface`
- **Manager Contract**: `AuthenticationManagerInterface` - Centralized provider management
- **Data Transfer Objects**: Type-safe data containers for all authentication data
- **Exception Contracts**: Standardized error handling interfaces

### Implementation Components
- **Concrete Manager**: `AuthenticationManager` - Provider lifecycle management
- **Service Provider**: `AuthenticationServiceProvider` - Dependency injection setup
- **Controller**: Updated `OAuthController` with full API endpoints
- **User Model**: Enhanced with multi-provider authentication fields
- **Configuration**: Comprehensive config supporting all provider types

## Installation Steps

### 1. Database Migration

Run the migration to add authentication provider fields to the users table:

```bash
php artisan migrate
```

This adds fields for:
- Provider identification (`auth_provider`, `auth_protocol`)
- Provider-specific user IDs (Google, GitHub, Microsoft, Azure, Zitadel, etc.)
- SAML-specific fields (`saml_name_id`, `saml_session_index`)
- Token management (`access_token`, `refresh_token`, `token_expires_at`, `id_token`)
- Account linking capabilities
- Authentication timestamps and metadata

### 2. Environment Configuration

Add the following environment variables to your `.env` file:

```env
# Authentication Configuration
AUTHENTICATION_DEFAULT_PROVIDER=google
AUTHENTICATION_ENABLE_DEBUG_ROUTES=true

# Google OAuth2
GOOGLE_CLIENT_ID=your_google_client_id
GOOGLE_CLIENT_SECRET=your_google_client_secret
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"

# GitHub OAuth2
GITHUB_CLIENT_ID=your_github_client_id
GITHUB_CLIENT_SECRET=your_github_client_secret
GITHUB_REDIRECT_URI="${APP_URL}/auth/github/callback"

# Microsoft Azure OIDC
MICROSOFT_CLIENT_ID=your_microsoft_client_id
MICROSOFT_CLIENT_SECRET=your_microsoft_client_secret
MICROSOFT_TENANT_ID=your_tenant_id
MICROSOFT_REDIRECT_URI="${APP_URL}/auth/microsoft/callback"

# Zitadel OIDC
ZITADEL_CLIENT_ID=your_zitadel_client_id
ZITADEL_CLIENT_SECRET=your_zitadel_client_secret
ZITADEL_ISSUER=https://your-domain.zitadel.cloud
ZITADEL_REDIRECT_URI="${APP_URL}/auth/zitadel/callback"

# SAML Configuration (Example for Okta)
SAML_SSO_URL=https://your-domain.okta.com/app/your-app-id/sso/saml
SAML_ENTITY_ID=your_saml_entity_id
SAML_X509_CERT="-----BEGIN CERTIFICATE-----\nYourCertificateContent\n-----END CERTIFICATE-----"
```

### 3. Service Provider Registration

The `AuthenticationServiceProvider` is already registered in `bootstrap/providers.php`:

```php
<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\AuthenticationServiceProvider::class, // ✅ Added
];
```

### 4. Routes Configuration

Choose one of the following routing approaches:

#### Option A: Use New Contract-Based Routes (Recommended)
Update your `routes/web.php` to include:

```php
require __DIR__ . '/web_contracts.php';
```

#### Option B: Update Existing Routes
The current `routes/web.php` should work with the updated controller, but you may want to add new API endpoints for enhanced functionality.

## Available Routes

### Authentication Routes
- `GET /auth/{provider}` - Redirect to authentication provider
- `GET|POST /auth/{provider}/callback` - Handle authentication callback
- `POST /logout` - Logout from current provider
- `GET /auth/{provider}/metadata` - Provider metadata (SAML metadata, OIDC discovery)

### API Endpoints
- `GET /api/auth/status` - Current authentication status
- `GET /api/auth/providers` - List available providers
- `POST /api/auth/refresh` - Refresh authentication token
- `GET /api/auth/validate/{provider}` - Validate provider configuration
- `GET /api/auth/statistics` - Authentication statistics

### Dashboard
- `GET /dashboard` - Protected dashboard with multi-provider support

### Debug Routes (Development Only)
- `GET /debug/auth/session` - Session inspection
- `GET /debug/auth/test/{provider}` - Test authentication flow
- `GET /debug/auth/mock/{provider}` - Mock authentication for testing

## Usage Examples

### Basic Authentication Flow

```php
// Redirect to provider
return redirect()->route('auth.redirect', ['provider' => 'google']);

// In your controller
$authManager = app(AuthenticationManagerInterface::class);

// Check authentication status
if ($authManager->hasAnyValidSession()) {
    $currentProvider = $authManager->getCurrentProvider();
    $user = $authManager->getCurrentSessionUser();
}

// Get provider information
$providers = $authManager->getAvailableProviders();
$statistics = $authManager->getAuthenticationStats();
```

### Provider Management

```php
$authManager = app(AuthenticationManagerInterface::class);

// Register a new provider
$authManager->registerProvider('custom', new CustomProvider());

// Get specific provider
$provider = $authManager->getProvider('google');

// Validate provider configuration
$isValid = $authManager->validateProviderConfiguration('google');
```

### User Account Linking

```php
// Link accounts
$secondaryUser->linkToPrimaryUser($primaryUser);

// Get effective user (resolves to primary if linked)
$effectiveUser = $user->getEffectiveUser();

// Find linked accounts
$linkedAccounts = $primaryUser->linkedAccounts;
```

## Configuration Details

### Provider Configuration

The `config/authentication.php` file contains comprehensive configuration options:

```php
'providers' => [
    'google' => [
        'enabled' => env('GOOGLE_CLIENT_ID') !== null,
        'protocol' => 'oauth2',
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
        'scopes' => ['openid', 'email', 'profile'],
    ],
    // ... more providers
],
```

### Security Settings

```php
'security' => [
    'enable_csrf_protection' => true,
    'enable_state_validation' => true,
    'token_encryption' => true,
    'session_timeout' => 3600, // seconds
    'max_failed_attempts' => 5,
    'lockout_duration' => 900, // 15 minutes
],
```

## Testing

### Run Tests
```bash
php artisan test
```

### Manual Testing Routes
- Visit `/debug/auth/session` to inspect current session
- Visit `/api/auth/providers` to see available providers
- Visit `/api/auth/status` to check authentication status

### Mock Authentication (Development)
```bash
# Mock Google authentication
curl GET /debug/auth/mock/google

# Test authentication flow
curl GET /debug/auth/test/google
```

## Troubleshooting

### Common Issues

1. **Provider Not Found**
   - Check provider is enabled in `config/authentication.php`
   - Verify environment variables are set correctly
   - Ensure provider class implements the correct contract

2. **Token Expired**
   - Check `token_expires_at` field in users table
   - Implement token refresh logic if supported by provider
   - Use `POST /api/auth/refresh` endpoint

3. **SAML Metadata Issues**
   - Verify X.509 certificate format in environment variables
   - Check SAML SSO URL and Entity ID configuration
   - Visit `/auth/{provider}/metadata` to view generated metadata

4. **Session Issues**
   - Clear sessions: `POST /admin/auth/clear-sessions`
   - Check session configuration in `config/session.php`
   - Verify CSRF token handling

### Debug Information

```php
// Get comprehensive debug information
$authManager = app(AuthenticationManagerInterface::class);

$debug = [
    'providers' => $authManager->getAvailableProviders(),
    'current_session' => $authManager->hasAnyValidSession(),
    'current_provider' => $authManager->getCurrentProvider()?->getProviderName(),
    'statistics' => $authManager->getAuthenticationStats(),
    'events' => $authManager->getAuthenticationEvents(),
];
```

## Advanced Features

### Custom Provider Implementation

```php
class CustomProvider implements OAuth2ProviderInterface
{
    public function getProviderName(): string
    {
        return 'custom';
    }
    
    public function getProtocol(): string
    {
        return 'oauth2';
    }
    
    // Implement all required contract methods...
}
```

### Event Handling

The system fires events for authentication actions:
- User login
- User logout
- Token refresh
- Provider validation
- Authentication failures

### Account Linking

Users can link multiple authentication providers to a single account:

```php
// Find existing user by email
$existingUser = User::where('email', $userData->email)->first();

if ($existingUser && $existingUser->auth_provider !== $provider) {
    // Link the new provider to existing account
    $currentUser->linkToPrimaryUser($existingUser);
}
```

## Production Considerations

1. **Security**: Enable all security features in production
2. **Performance**: Use Redis for session storage for multi-server deployments
3. **Monitoring**: Implement logging for authentication events
4. **Backup**: Regular database backups including authentication tokens
5. **SSL/TLS**: Ensure all authentication endpoints use HTTPS
6. **Rate Limiting**: Implement rate limiting on authentication endpoints

## Migration from Existing System

If migrating from an existing authentication system:

1. **Backup Data**: Export existing user authentication data
2. **Run Migration**: The new migration preserves existing users
3. **Update References**: Update code to use new contract interfaces
4. **Test Thoroughly**: Verify all authentication flows work correctly
5. **Gradual Rollout**: Consider feature flags for gradual deployment

## Support and Maintenance

- **Configuration**: All settings in `config/authentication.php`
- **Logs**: Authentication events logged to Laravel log files
- **API Documentation**: Available through `/api/auth/*` endpoints
- **Debug Tools**: Development debug routes for troubleshooting

This authentication system provides a robust, scalable foundation for multi-protocol authentication in Laravel applications while maintaining backward compatibility and offering extensive customization options.