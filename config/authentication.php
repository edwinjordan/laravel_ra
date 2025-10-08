<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authentication Providers Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for various authentication providers supporting multiple
    | protocols: OAuth2, OIDC, and SAML.
    |
    */

    'providers' => [

        /*
        |--------------------------------------------------------------------------
        | OpenID Connect (OIDC) Providers
        |--------------------------------------------------------------------------
        */
        
        'keycloak' => [
            'enabled' => env('KEYCLOAK_ENABLED', false),
            'issuer' => env('KEYCLOAK_ISSUER', 'https://keycloak.example.com/realms/myrealm'),
            'client_id' => env('KEYCLOAK_CLIENT_ID'),
            'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
            'scopes' => ['openid', 'profile', 'email', 'roles'],
            'pkce_required' => true,
        ],

        'azure' => [
            'enabled' => env('AZURE_AD_ENABLED', false),
            'tenant' => env('AZURE_AD_TENANT', 'common'), // 'common', 'organizations', or specific tenant ID
            'version' => env('AZURE_AD_VERSION', 'v2.0'), // 'v1.0' or 'v2.0'
            'client_id' => env('AZURE_AD_CLIENT_ID'),
            'client_secret' => env('AZURE_AD_CLIENT_SECRET'),
            'scopes' => ['openid', 'profile', 'email', 'User.Read'],
            'domain_hint' => env('AZURE_AD_DOMAIN_HINT'), // Optional: pre-fill login domain
            'post_logout_redirect_uri' => env('AZURE_AD_POST_LOGOUT_REDIRECT_URI', '/'),
        ],

        /*
        |--------------------------------------------------------------------------
        | SAML 2.0 Providers
        |--------------------------------------------------------------------------
        */
        
        'saml' => [
            'enabled' => env('SAML_ENABLED', false),
            
            // Service Provider (SP) Configuration
            'sp_entity_id' => env('SAML_SP_ENTITY_ID', 'https://myapp.com/saml/metadata'),
            'sp_name_id_format' => env('SAML_SP_NAME_ID_FORMAT', 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'),
            
            // Identity Provider (IdP) Configuration
            'idp_entity_id' => env('SAML_IDP_ENTITY_ID'),
            'idp_sso_url' => env('SAML_IDP_SSO_URL'),
            'idp_slo_url' => env('SAML_IDP_SLO_URL'), // Optional
            
            // Security Configuration
            'x509_certificate' => env('SAML_X509_CERTIFICATE'), // IdP certificate for signature verification
            'private_key' => env('SAML_PRIVATE_KEY'), // SP private key for signing requests
            'sign_requests' => env('SAML_SIGN_REQUESTS', true),
            'encrypt_assertions' => env('SAML_ENCRYPT_ASSERTIONS', false),
            
            // Attribute Mapping (SAML attributes to user fields)
            'attribute_mapping' => [
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => 'email',
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name' => 'name',
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => 'first_name',
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => 'last_name',
                'http://schemas.microsoft.com/ws/2008/06/identity/claims/role' => 'roles',
            ],
            
            // Required and Optional Attributes
            'required_attributes' => ['email', 'name'],
            'optional_attributes' => ['first_name', 'last_name', 'roles'],
        ],

        /*
        |--------------------------------------------------------------------------
        | OAuth 2.0 Providers
        |--------------------------------------------------------------------------
        */
        
        'google' => [
            'enabled' => env('GOOGLE_OAUTH_ENABLED', false),
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'scopes' => ['openid', 'profile', 'email'],
            'hosted_domain' => env('GOOGLE_HOSTED_DOMAIN'), // Optional: restrict to G Suite domain
            'revoke_on_logout' => env('GOOGLE_REVOKE_ON_LOGOUT', true),
        ],

        'github' => [
            'enabled' => env('GITHUB_OAUTH_ENABLED', false),
            'client_id' => env('GITHUB_CLIENT_ID'),
            'client_secret' => env('GITHUB_CLIENT_SECRET'),
            'scopes' => ['user:email', 'read:user'],
            'allow_signup' => env('GITHUB_ALLOW_SIGNUP', true),
            'required_organization' => env('GITHUB_REQUIRED_ORG'), // Optional: require org membership
        ],

        /*
        |--------------------------------------------------------------------------
        | Zitadel OIDC Provider
        |--------------------------------------------------------------------------
        */
        
        'zitadel' => [
            'enabled' => env('ZITADEL_CLIENT_ID') !== null,
            'protocol' => 'oidc',
            'issuer' => env('ZITADEL_ISSUER'),
            'client_id' => env('ZITADEL_CLIENT_ID'),
            'client_secret' => env('ZITADEL_CLIENT_SECRET'),
            'redirect_uri' => env('ZITADEL_REDIRECT_URI'),
            'scopes' => ['openid', 'profile', 'email'],
            'pkce_required' => true,
            'discovery_enabled' => true,
            'post_logout_redirect_uri' => env('APP_URL', 'http://127.0.0.1:8000'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global Authentication Settings
    |--------------------------------------------------------------------------
    */
    
    'settings' => [
        
        // Default redirect after successful authentication
        'default_redirect' => '/dashboard',
        
        // Default redirect after logout
        'logout_redirect' => '/login',
        
        // Session settings
        'session_lifetime' => 120, // minutes
        'remember_me_lifetime' => 43200, // minutes (30 days)
        
        // Security settings
        'require_email_verification' => env('AUTH_REQUIRE_EMAIL_VERIFICATION', false),
        'allow_registration' => env('AUTH_ALLOW_REGISTRATION', true),
        'enable_csrf_protection' => true,
        
        // Multi-provider settings
        'allow_multiple_providers' => env('AUTH_ALLOW_MULTIPLE_PROVIDERS', false),
        'link_accounts_by_email' => env('AUTH_LINK_ACCOUNTS_BY_EMAIL', true),
        
        // Logging and monitoring
        'log_authentication_events' => env('AUTH_LOG_EVENTS', true),
        'enable_statistics' => env('AUTH_ENABLE_STATISTICS', true),
        'max_login_attempts' => env('AUTH_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_duration' => env('AUTH_LOCKOUT_DURATION', 900), // seconds (15 minutes)
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider-Specific URLs and Endpoints
    |--------------------------------------------------------------------------
    */
    
    'urls' => [
        
        // Authentication URLs (used by providers)
        'login' => '/login',
        'redirect' => '/auth/{provider}',
        'callback' => '/auth/{provider}/callback',
        'logout' => '/logout',
        'metadata' => '/auth/{provider}/metadata',
        
        // API Endpoints
        'api' => [
            'status' => '/api/auth/status',
            'providers' => '/api/auth/providers',
            'refresh' => '/api/auth/refresh',
            'validate' => '/api/auth/validate/{provider}',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Development and Testing Settings
    |--------------------------------------------------------------------------
    */
    
    'development' => [
        
        // Enable debug routes and endpoints
        'enable_debug_routes' => env('AUTH_DEBUG_ROUTES', env('APP_ENV', 'production') === 'local'),
        
        // Mock providers for testing
        'enable_mock_providers' => env('AUTH_ENABLE_MOCK_PROVIDERS', false),
        
        // Skip SSL verification (for development only)
        'skip_ssl_verification' => env('AUTH_SKIP_SSL_VERIFICATION', false),
        
        // Test users for development
        'test_users' => [
            [
                'email' => 'test@example.com',
                'name' => 'Test User',
                'provider' => 'mock',
            ],
        ],
    ],
];