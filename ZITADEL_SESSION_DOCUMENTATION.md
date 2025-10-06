# Zitadel Session Management Documentation

## Overview
The `ZitadelSession` service class provides a centralized way to manage Zitadel OAuth session data in Laravel. It offers static methods to access user data, tokens, and session validation.

## Features
- **Session Validation**: Check if user has valid Zitadel session
- **User Data Access**: Retrieve user information from session
- **Token Management**: Access OAuth access and refresh tokens  
- **Session Cleanup**: Clear all Zitadel session data
- **Token Expiration**: Check if tokens are expired
- **Helper Methods**: Get formatted user data and session info

## Installation & Setup

### 1. Service Class
The `ZitadelSession` class is located at `app/Services/ZitadelSession.php` and provides static methods for session management.

### 2. Required Session Data
The following session keys are used:
- `login_success`: Boolean indicating successful OAuth login
- `zitadel_user_id`: User ID from Zitadel
- `zitadel_user_data`: Complete user profile data
- `zitadel_token`: OAuth access token
- `zitadel_refresh_token`: OAuth refresh token
- `login_timestamp`: Login timestamp
- `zitadel_expires_in`: Token expiration time in seconds
- `zitadel_raw_data`: Raw OAuth response data

## Usage Examples

### Basic Usage

```php
use App\Services\ZitadelSession;

// Check if user has valid session
if (ZitadelSession::hasValidSession()) {
    echo "User is logged in";
}

// Get user data
$userData = ZitadelSession::getUserData();
$userEmail = ZitadelSession::getUserEmail();
$userName = ZitadelSession::getUserName();

// Get tokens
$accessToken = ZitadelSession::getAccessToken();
$refreshToken = ZitadelSession::getRefreshToken();

// Check token expiration
if (ZitadelSession::isTokenExpired()) {
    echo "Token has expired";
}
```

### Complete Session Info

```php
// Get all session data for display
$displayData = ZitadelSession::getDisplayData();

// Returns:
// [
//     'is_valid' => true,
//     'user_data' => [...],
//     'user_email' => 'user@example.com',
//     'user_name' => 'John Doe',
//     'user_nickname' => 'johndoe',
//     'access_token' => true,
//     'refresh_token' => true,
//     'login_timestamp' => '2024-01-01T12:00:00Z',
//     'formatted_login_time' => '01/01/2024 12:00:00',
//     'is_token_expired' => false,
//     'session_duration' => '2 hours ago'
// ]
```

### Session Cleanup

```php
// Clear all Zitadel session data
ZitadelSession::clear();
```

## Available Methods

### Session Validation
- `hasValidSession()`: Check if user has valid session
- `isTokenExpired()`: Check if OAuth token is expired

### User Data Access
- `getUserId()`: Get Zitadel user ID
- `getUserData()`: Get complete user profile data
- `getUserEmail()`: Get user email address
- `getUserName()`: Get user display name
- `getUserNickname()`: Get user nickname

### Token Management
- `getAccessToken()`: Get OAuth access token
- `getRefreshToken()`: Get OAuth refresh token
- `getLoginTimestamp()`: Get login timestamp
- `getFormattedLoginTime($format)`: Get formatted login time

### Utility Methods
- `getAllData()`: Get all session data
- `getDisplayData()`: Get formatted data for UI display
- `getSessionDuration()`: Get human-readable session duration
- `getRawData()`: Get raw OAuth response data
- `clear()`: Clear all session data
- `isAdmin()`: Check if user has admin role (if available)

## Integration with Views

### Dashboard Example

```php
// In route
Route::get('/dashboard', function () {
    return view('dashboard', [
        'sessionData' => ZitadelSession::getDisplayData()
    ]);
});
```

```blade
{{-- In Blade template --}}
@if($sessionData['is_valid'])
    <h1>Welcome, {{ $sessionData['user_name'] }}</h1>
    <p>Email: {{ $sessionData['user_email'] }}</p>
    <p>Login: {{ $sessionData['formatted_login_time'] }}</p>
    
    @if($sessionData['is_token_expired'])
        <div class="alert alert-warning">
            Token expired - please re-login
        </div>
    @endif
@else
    <p>Please login to continue</p>
@endif
```

## Testing

The session functionality includes comprehensive tests in `tests/Feature/ZitadelSessionTest.php`:

```bash
# Run session tests
./vendor/bin/phpunit tests/Feature/ZitadelSessionTest.php
```

### Test Coverage
- Empty session validation
- Session data storage and retrieval
- Session cleanup functionality
- Helper method validation
- Token expiration logic
- Display data formatting

## Debug Routes

### Session Info Endpoint
Access `/session-info` to view complete session data:

```json
{
    "zitadel_session_helper": {...},
    "zitadel_display_data": {...},
    "session_validation": {...},
    "raw_session_data": {...},
    "all_session": {...}
}
```

## Error Handling

The service gracefully handles missing session data:
- Returns `null` for missing values
- Returns `false` for invalid sessions
- Returns empty arrays for missing collections

## Security Considerations

1. **Token Storage**: Tokens are stored in Laravel sessions (file-based by default)
2. **Session Validation**: Always check `hasValidSession()` before accessing data
3. **Token Expiration**: Check `isTokenExpired()` before using tokens
4. **Cleanup**: Use `clear()` method on logout to remove sensitive data

## Common Use Cases

### Middleware Integration
```php
public function handle($request, Closure $next)
{
    if (!ZitadelSession::hasValidSession()) {
        return redirect('/login');
    }
    
    if (ZitadelSession::isTokenExpired()) {
        ZitadelSession::clear();
        return redirect('/login')->with('message', 'Session expired');
    }
    
    return $next($request);
}
```

### API Integration
```php
public function makeApiCall()
{
    $token = ZitadelSession::getAccessToken();
    
    if (!$token || ZitadelSession::isTokenExpired()) {
        throw new Exception('Valid token required');
    }
    
    // Use token for API calls
}
```

## Configuration

Session configuration is handled in `config/session.php`. For Zitadel OAuth, file-based sessions are recommended:

```php
'driver' => 'file',
'lifetime' => 120, // 2 hours
'expire_on_close' => false,
```

## Troubleshooting

### Common Issues

1. **Session Not Valid**: Check if all required session keys are set
2. **Token Expired**: Implement token refresh logic or re-authentication
3. **Missing User Data**: Verify OAuth callback is saving data correctly
4. **Session Lost**: Check session configuration and file permissions

### Debug Steps

1. Check `/session-info` endpoint for session data
2. Verify `hasValidSession()` returns expected result
3. Check session storage directory permissions
4. Review OAuth callback implementation

---

*Last updated: January 2024*