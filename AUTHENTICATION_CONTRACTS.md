# Authentication Contracts Documentation

This document describes the flexible authentication contract system for Laravel that supports multiple authentication protocols including OAuth2, OIDC, and SAML.

## Architecture Overview

The authentication system is built around contracts (interfaces) that provide a flexible and extensible way to support multiple authentication providers and protocols.

### Core Contracts

1. **AuthenticationProviderInterface** - Base interface for all authentication providers
2. **AuthenticationManagerInterface** - Manages multiple providers and handles unified operations
3. **AuthenticationProviderFactoryInterface** - Factory for creating provider instances
4. **Protocol-specific interfaces** - OIDC, SAML, OAuth2 specific contracts

### Data Transfer Objects (DTOs)

- **AuthenticationRequest** - Standardized request data
- **AuthenticationResponse** - Standardized response data  
- **UserData** - User information from providers
- **OidcConfiguration** - OIDC-specific configuration
- **OidcTokenResponse** - OIDC token response data
- **SamlConfiguration** - SAML-specific configuration
- **SamlAssertion** - SAML assertion data

### Exception Contracts

- **AuthenticationExceptionInterface** - Base authentication exception
- **ProviderConfigurationExceptionInterface** - Configuration errors
- **AuthenticationFlowExceptionInterface** - Authentication flow errors
- **TokenValidationExceptionInterface** - Token validation errors
- **OidcExceptionInterface** - OIDC-specific errors
- **SamlExceptionInterface** - SAML-specific errors

## Usage Examples

### 1. Implementing an OIDC Provider

```php
use App\Contracts\Authentication\Protocols\OidcProviderInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;

class MyOidcProvider implements OidcProviderInterface
{
    public function getName(): string
    {
        return 'my-oidc-provider';
    }

    public function getProtocol(): string
    {
        return 'oidc';
    }

    public function redirect(?AuthenticationRequest $request = null): RedirectResponse
    {
        // Implement OIDC redirect logic
        $config = $this->getOidcConfiguration();
        $pkce = $this->generatePkceChallenge();
        
        // Build authorization URL and redirect
        return redirect()->away($authUrl);
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        // Handle OIDC callback
        $tokenResponse = $this->exchangeCodeForTokens($code, $codeVerifier);
        $userInfo = $this->getUserInfo($tokenResponse->accessToken);
        $userData = UserData::fromArray($userInfo, $this->getName());
        $user = $this->getOrCreateUser($userData);
        
        return AuthenticationResponse::success($user, $userData, $this->getName(), $this->getProtocol());
    }

    // Implement other required methods...
}
```

### 2. Implementing a SAML Provider

```php
use App\Contracts\Authentication\Protocols\SamlProviderInterface;

class MySamlProvider implements SamlProviderInterface
{
    public function getName(): string
    {
        return 'my-saml-provider';
    }

    public function getProtocol(): string
    {
        return 'saml';
    }

    public function redirect(?AuthenticationRequest $request = null): RedirectResponse
    {
        // Generate SAML AuthnRequest
        $samlRequest = $this->generateAuthenticationRequest();
        
        // Redirect to SAML IdP
        return redirect()->away($ssoUrl);
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        // Process SAML Response
        $samlResponse = request()->input('SAMLResponse');
        $assertion = $this->processAssertion($samlResponse);
        
        if (!$this->validateAssertion($assertion)) {
            return AuthenticationResponse::failure('saml_validation_failed', 'Invalid SAML assertion');
        }
        
        $userData = $assertion->toUserData($this->getAttributeMapping());
        $user = $this->getOrCreateUser($userData);
        
        return AuthenticationResponse::success($user, $userData, $this->getName(), $this->getProtocol());
    }

    // Implement other required methods...
}
```

### 3. Using the Authentication Manager

```php
use App\Contracts\Authentication\AuthenticationManagerInterface;

class AuthController extends Controller
{
    public function __construct(
        private AuthenticationManagerInterface $authManager
    ) {}

    public function redirectToProvider(string $provider)
    {
        return $this->authManager->initiateAuthentication($provider);
    }

    public function handleCallback(string $provider)
    {
        $response = $this->authManager->handleAuthentication($provider);
        
        if ($response->success) {
            Auth::login($response->user);
            return redirect()->route('dashboard');
        }
        
        return redirect()->route('login')->with('error', $response->errorMessage);
    }

    public function logout()
    {
        $this->authManager->logout();
        Auth::logout();
        
        return redirect()->route('login');
    }
}
```

### 4. Provider Registration

```php
// In a Service Provider
use App\Contracts\Authentication\AuthenticationProviderRegistryInterface;

class AuthenticationServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $registry = $this->app->make(AuthenticationProviderRegistryInterface::class);
        
        // Register OIDC provider
        $registry->registerProvider('keycloak', new KeycloakOidcProvider([
            'issuer' => 'https://keycloak.example.com/realms/myrealm',
            'client_id' => 'my-client',
            'client_secret' => 'secret',
            'redirect_uri' => route('auth.callback', ['provider' => 'keycloak']),
        ]));
        
        // Register SAML provider
        $registry->registerProvider('adfs', new AdfsSamlProvider([
            'entity_id' => 'https://myapp.com/saml/metadata',
            'acs_url' => route('auth.callback', ['provider' => 'adfs']),
            'sso_url' => 'https://adfs.example.com/adfs/ls/',
            'x509_certificate' => 'cert-content',
        ]));
    }
}
```

## Configuration Examples

### OIDC Provider Configuration

```php
[
    'name' => 'keycloak',
    'protocol' => 'oidc',
    'issuer' => 'https://keycloak.example.com/realms/myrealm',
    'client_id' => 'my-client-id',
    'client_secret' => 'my-client-secret',
    'redirect_uri' => 'https://myapp.com/auth/keycloak/callback',
    'post_logout_redirect_uri' => 'https://myapp.com/',
    'scopes' => ['openid', 'profile', 'email'],
    'pkce_required' => true,
]
```

### SAML Provider Configuration

```php
[
    'name' => 'adfs',
    'protocol' => 'saml',
    'entity_id' => 'https://myapp.com/saml/metadata',
    'acs_url' => 'https://myapp.com/auth/saml/callback',
    'sso_url' => 'https://adfs.example.com/adfs/ls/',
    'slo_url' => 'https://adfs.example.com/adfs/ls/',
    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
    'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
    'sign_requests' => true,
    'x509_certificate' => 'certificate-content',
    'private_key' => 'private-key-content',
    'attribute_mapping' => [
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => 'email',
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name' => 'name',
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => 'first_name',
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => 'last_name',
    ]
]
```

## Benefits

1. **Protocol Flexibility** - Easy to add support for new authentication protocols
2. **Provider Flexibility** - Multiple providers per protocol (e.g., multiple OIDC providers)
3. **Type Safety** - Strong typing with DTOs and contracts
4. **Error Handling** - Standardized exception handling across all providers
5. **Testability** - Easy to mock and test with contracts
6. **Extensibility** - Add new capabilities without breaking existing code
7. **Configuration Management** - Centralized provider configuration and validation

## Migration from Existing System

To migrate your existing OAuth providers to this system:

1. Implement the appropriate contract interface (OidcProviderInterface, OAuth2ProviderInterface, etc.)
2. Update your controller to use the AuthenticationManager
3. Register your providers with the registry
4. Update your routes to use the new contract-based system

The system maintains backward compatibility during migration.