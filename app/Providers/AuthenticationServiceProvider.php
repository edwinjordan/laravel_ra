<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Log;
use App\Contracts\Authentication\AuthenticationManagerInterface;
use App\Services\Authentication\AuthenticationManager;
use App\Services\Authentication\Examples\ExampleOidcProvider;
use App\Services\Authentication\Examples\AzureAdOidcProvider;
use App\Services\Authentication\Examples\ExampleSamlProvider;
use App\Services\Authentication\Examples\GoogleOAuth2Provider;
use App\Services\Authentication\Examples\GitHubOAuth2Provider;

/**
 * Service provider for authentication contracts and implementations
 */
class AuthenticationServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Bind the authentication manager interface to concrete implementation
        $this->app->singleton(AuthenticationManagerInterface::class, function ($app) {
            return new AuthenticationManager();
        });

        // Keep backward compatibility with existing AuthProviderManager
        $this->app->alias(AuthenticationManagerInterface::class, 'auth.provider.manager');
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->registerAuthenticationProviders();
    }

    /**
     * Register authentication providers with the manager
     */
    private function registerAuthenticationProviders(): void
    {
        $manager = $this->app->make(AuthenticationManagerInterface::class);

        // Register OIDC Providers
        if (config('auth.providers.keycloak.enabled', false)) {
            $manager->registerProvider('keycloak', new ExampleOidcProvider([
                'name' => 'keycloak',
                'issuer' => config('auth.providers.keycloak.issuer'),
                'client_id' => config('auth.providers.keycloak.client_id'),
                'client_secret' => config('auth.providers.keycloak.client_secret'),
                'redirect_uri' => route('auth.callback', ['provider' => 'keycloak']),
                'scopes' => config('auth.providers.keycloak.scopes', ['openid', 'profile', 'email']),
            ]));
        }

        if (config('auth.providers.azure.enabled', false)) {
            $manager->registerProvider('azure', new AzureAdOidcProvider([
                'name' => 'azure',
                'tenant' => config('auth.providers.azure.tenant', 'common'),
                'client_id' => config('auth.providers.azure.client_id'),
                'client_secret' => config('auth.providers.azure.client_secret'),
                'redirect_uri' => route('auth.callback', ['provider' => 'azure']),
                'post_logout_redirect_uri' => config('auth.providers.azure.post_logout_redirect_uri', url('/')),
                'scopes' => config('auth.providers.azure.scopes', ['openid', 'profile', 'email', 'User.Read']),
                'domain_hint' => config('auth.providers.azure.domain_hint'),
            ]));
        }

        // Register SAML Providers
        if (config('auth.providers.saml.enabled', false)) {
            $manager->registerProvider('saml', new ExampleSamlProvider([
                'name' => 'saml',
                'entity_id' => config('auth.providers.saml.sp_entity_id'),
                'acs_url' => route('auth.callback', ['provider' => 'saml']),
                'sso_url' => config('auth.providers.saml.idp_sso_url'),
                'slo_url' => config('auth.providers.saml.idp_slo_url'),
                'idp_entity_id' => config('auth.providers.saml.idp_entity_id'),
                'x509_certificate' => config('auth.providers.saml.x509_certificate'),
                'private_key' => config('auth.providers.saml.private_key'),
                'attribute_mapping' => config('auth.providers.saml.attribute_mapping', []),
                'sign_requests' => config('auth.providers.saml.sign_requests', true),
                'encrypt_assertions' => config('auth.providers.saml.encrypt_assertions', false),
            ]));
        }

        // Register OAuth2 Providers
        if (config('auth.providers.google.enabled', false)) {
            $manager->registerProvider('google', new GoogleOAuth2Provider([
                'name' => 'google',
                'client_id' => config('auth.providers.google.client_id'),
                'client_secret' => config('auth.providers.google.client_secret'),
                'redirect_uri' => route('auth.callback', ['provider' => 'google']),
                'hosted_domain' => config('auth.providers.google.hosted_domain'),
                'scopes' => config('auth.providers.google.scopes', ['openid', 'profile', 'email']),
                'revoke_on_logout' => config('auth.providers.google.revoke_on_logout', true),
            ]));
        }

        if (config('auth.providers.github.enabled', false)) {
            $manager->registerProvider('github', new GitHubOAuth2Provider([
                'name' => 'github',
                'client_id' => config('auth.providers.github.client_id'),
                'client_secret' => config('auth.providers.github.client_secret'),
                'redirect_uri' => route('auth.callback', ['provider' => 'github']),
                'scopes' => config('auth.providers.github.scopes', ['user:email', 'read:user']),
                'required_organization' => config('auth.providers.github.required_organization'),
                'allow_signup' => config('auth.providers.github.allow_signup', true),
            ]));
        }

        // Register Zitadel OIDC provider
        if (config('services.zitadel.client_id')) {
            $zitadelConfig = [
                'name' => 'zitadel',
                'issuer' => config('services.zitadel.base_url'), // Use base_url from services config
                'client_id' => config('services.zitadel.client_id'),
                'client_secret' => config('services.zitadel.client_secret'),
                'redirect_uri' => config('services.zitadel.redirect'),  // Use redirect from services config
                'scopes' => config('services.zitadel.scopes', ['openid', 'profile', 'email']),
            ];
            
            $manager->registerProvider('zitadel', new ExampleOidcProvider($zitadelConfig));
        }

        // Register Google OAuth2 provider (from services config)
        if (config('services.google.client_id')) {
            $manager->registerProvider('google', new GoogleOAuth2Provider([
                'name' => 'google',
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'scopes' => config('services.google.scopes', ['openid', 'profile', 'email']),
            ]));
        }
    }
}