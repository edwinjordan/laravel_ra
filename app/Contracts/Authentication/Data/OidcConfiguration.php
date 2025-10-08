<?php

namespace App\Contracts\Authentication\Data;

/**
 * Data Transfer Object for OIDC configuration
 */
readonly class OidcConfiguration
{
    public function __construct(
        public string $issuer,
        public string $authorizationEndpoint,
        public string $tokenEndpoint,
        public string $userinfoEndpoint,
        public ?string $jwksUri = null,
        public ?string $introspectionEndpoint = null,
        public ?string $revocationEndpoint = null,
        public ?string $endSessionEndpoint = null,
        public array $responseTypesSupported = [],
        public array $grantTypesSupported = [],
        public array $subjectTypesSupported = [],
        public array $idTokenSigningAlgValuesSupported = [],
        public array $scopesSupported = [],
        public array $claimsSupported = [],
        public array $codeChallengeMethodsSupported = [],
        public bool $pkceRequired = false,
        public array $metadata = []
    ) {}

    /**
     * Create from discovery document
     */
    public static function fromDiscoveryDocument(array $discovery): self
    {
        return new self(
            issuer: $discovery['issuer'],
            authorizationEndpoint: $discovery['authorization_endpoint'],
            tokenEndpoint: $discovery['token_endpoint'],
            userinfoEndpoint: $discovery['userinfo_endpoint'],
            jwksUri: $discovery['jwks_uri'] ?? null,
            introspectionEndpoint: $discovery['introspection_endpoint'] ?? null,
            revocationEndpoint: $discovery['revocation_endpoint'] ?? null,
            endSessionEndpoint: $discovery['end_session_endpoint'] ?? null,
            responseTypesSupported: $discovery['response_types_supported'] ?? [],
            grantTypesSupported: $discovery['grant_types_supported'] ?? [],
            subjectTypesSupported: $discovery['subject_types_supported'] ?? [],
            idTokenSigningAlgValuesSupported: $discovery['id_token_signing_alg_values_supported'] ?? [],
            scopesSupported: $discovery['scopes_supported'] ?? [],
            claimsSupported: $discovery['claims_supported'] ?? [],
            codeChallengeMethodsSupported: $discovery['code_challenge_methods_supported'] ?? [],
            pkceRequired: in_array('S256', $discovery['code_challenge_methods_supported'] ?? []),
            metadata: $discovery
        );
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'issuer' => $this->issuer,
            'authorization_endpoint' => $this->authorizationEndpoint,
            'token_endpoint' => $this->tokenEndpoint,
            'userinfo_endpoint' => $this->userinfoEndpoint,
            'jwks_uri' => $this->jwksUri,
            'introspection_endpoint' => $this->introspectionEndpoint,
            'revocation_endpoint' => $this->revocationEndpoint,
            'end_session_endpoint' => $this->endSessionEndpoint,
            'response_types_supported' => $this->responseTypesSupported,
            'grant_types_supported' => $this->grantTypesSupported,
            'subject_types_supported' => $this->subjectTypesSupported,
            'id_token_signing_alg_values_supported' => $this->idTokenSigningAlgValuesSupported,
            'scopes_supported' => $this->scopesSupported,
            'claims_supported' => $this->claimsSupported,
            'code_challenge_methods_supported' => $this->codeChallengeMethodsSupported,
            'pkce_required' => $this->pkceRequired,
            'metadata' => $this->metadata
        ];
    }

    /**
     * Check if response type is supported
     */
    public function supportsResponseType(string $responseType): bool
    {
        return in_array($responseType, $this->responseTypesSupported, true);
    }

    /**
     * Check if grant type is supported
     */
    public function supportsGrantType(string $grantType): bool
    {
        return in_array($grantType, $this->grantTypesSupported, true);
    }

    /**
     * Check if scope is supported
     */
    public function supportsScope(string $scope): bool
    {
        return in_array($scope, $this->scopesSupported, true);
    }

    /**
     * Check if signing algorithm is supported
     */
    public function supportsSigningAlgorithm(string $algorithm): bool
    {
        return in_array($algorithm, $this->idTokenSigningAlgValuesSupported, true);
    }
}