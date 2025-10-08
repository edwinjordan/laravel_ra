<?php

namespace App\Services\Authentication\Examples;

use App\Contracts\Authentication\Protocols\SamlProviderInterface;
use App\Contracts\Authentication\Data\AuthenticationRequest;
use App\Contracts\Authentication\Data\AuthenticationResponse;
use App\Contracts\Authentication\Data\UserData;
use App\Contracts\Authentication\Data\SamlConfiguration;
use App\Contracts\Authentication\Data\SamlAssertion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Example SAML provider implementation using the new contracts
 * 
 * This is a reference implementation showing how to implement
 * the SAML provider interface for a generic SAML 2.0 Identity Provider.
 */
class ExampleSamlProvider implements SamlProviderInterface
{
    private array $config;
    private ?SamlConfiguration $samlConfig = null;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function getName(): string
    {
        return $this->config['name'] ?? 'example-saml';
    }

    public function getProtocol(): string
    {
        return 'saml';
    }

    public function getConfiguration(): array
    {
        return $this->config;
    }

    public function isConfigured(): bool
    {
        $required = ['entity_id', 'acs_url', 'sso_url'];
        
        foreach ($required as $key) {
            if (empty($this->config[$key])) {
                return false;
            }
        }
        
        return true;
    }

    public function getSamlConfiguration(): SamlConfiguration
    {
        if (!$this->samlConfig) {
            $this->samlConfig = SamlConfiguration::fromArray($this->config);
        }
        
        return $this->samlConfig;
    }

    public function redirect(?AuthenticationRequest $request = null): RedirectResponse
    {
        $config = $this->getSamlConfiguration();
        
        // Generate SAML AuthnRequest
        $samlRequest = $this->generateAuthenticationRequest([
            'destination' => $config->ssoUrl,
            'force_authn' => $request?->getParameter('force_authn', false),
            'is_passive' => $request?->getParameter('is_passive', false),
        ]);
        
        // Store request ID and RelayState in session
        $requestId = $this->generateRequestId();
        $relayState = $request?->state ?? bin2hex(random_bytes(16));
        
        session([
            'saml_request_id' => $requestId,
            'saml_relay_state' => $relayState,
            'saml_request_time' => time(),
        ]);
        
        Log::info('SAML redirect initiated', [
            'provider' => $this->getName(),
            'sso_url' => $config->ssoUrl,
            'request_id' => $requestId
        ]);
        
        // For HTTP-POST binding
        if ($config->binding === 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST') {
            return $this->createPostRedirect($config->ssoUrl, $samlRequest, $relayState);
        }
        
        // For HTTP-Redirect binding (default)
        $params = [
            'SAMLRequest' => base64_encode(gzdeflate($samlRequest)),
            'RelayState' => $relayState,
        ];
        
        if ($config->shouldSignRequests()) {
            $params['SigAlg'] = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
            $params['Signature'] = $this->signQuery($params);
        }
        
        $redirectUrl = $config->ssoUrl . '?' . http_build_query($params);
        
        return redirect()->away($redirectUrl);
    }

    public function handleCallback(?AuthenticationRequest $request = null): AuthenticationResponse
    {
        try {
            $samlResponse = request()->input('SAMLResponse');
            $relayState = request()->input('RelayState');
            
            if (!$samlResponse) {
                throw new \Exception('No SAML Response received');
            }
            
            // Validate RelayState
            if ($relayState !== session('saml_relay_state')) {
                throw new \Exception('Invalid RelayState parameter');
            }
            
            // Process SAML Response
            $assertion = $this->processAssertion($samlResponse);
            
            // Validate assertion
            if (!$this->validateAssertion($assertion)) {
                throw new \Exception('SAML assertion validation failed');
            }
            
            // Extract user data from assertion
            $userData = $this->extractUserAttributes($assertion);
            
            // Create or get user
            $user = $this->getOrCreateUser($userData);
            
            // Store session data
            session([
                'auth_provider' => $this->getName(),
                'auth_protocol' => $this->getProtocol(),
                'saml_session_index' => $assertion->sessionIndex,
                'saml_name_id' => $assertion->nameId,
                'saml_name_id_format' => $assertion->nameIdFormat,
                'user_data' => $userData->toArray(),
                'saml_auth_time' => time(),
            ]);
            
            Log::info('SAML authentication successful', [
                'provider' => $this->getName(),
                'user_id' => $user->id,
                'name_id' => $assertion->nameId,
                'session_index' => $assertion->sessionIndex
            ]);
            
            return AuthenticationResponse::success(
                $user,
                $userData,
                $this->getName(),
                $this->getProtocol(),
                [
                    'session_index' => $assertion->sessionIndex,
                    'name_id' => $assertion->nameId,
                    'name_id_format' => $assertion->nameIdFormat,
                    'message' => 'Successfully authenticated via SAML'
                ]
            );
            
        } catch (\Exception $e) {
            Log::error('SAML authentication failed', [
                'provider' => $this->getName(),
                'error' => $e->getMessage()
            ]);
            
            return AuthenticationResponse::failure(
                'saml_authentication_failed',
                $e->getMessage(),
                $this->getName(),
                $this->getProtocol()
            );
        }
    }

    public function generateAuthenticationRequest(array $options = []): string
    {
        $config = $this->getSamlConfiguration();
        $requestId = $this->generateRequestId();
        $issueInstant = gmdate('Y-m-d\TH:i:s\Z');
        
        $authnRequest = sprintf('
            <saml2p:AuthnRequest
                xmlns:saml2p="urn:oasis:names:tc:SAML:2.0:protocol"
                xmlns:saml2="urn:oasis:names:tc:SAML:2.0:assertion"
                ID="%s"
                Version="2.0"
                IssueInstant="%s"
                Destination="%s"
                ProtocolBinding="%s"
                AssertionConsumerServiceURL="%s"
                %s
                %s>
                <saml2:Issuer>%s</saml2:Issuer>
                <saml2p:NameIDPolicy Format="%s" AllowCreate="true"/>
                %s
            </saml2p:AuthnRequest>',
            $requestId,
            $issueInstant,
            $config->ssoUrl,
            $config->binding,
            $config->acsUrl,
            isset($options['force_authn']) && $options['force_authn'] ? 'ForceAuthn="true"' : '',
            isset($options['is_passive']) && $options['is_passive'] ? 'IsPassive="true"' : '',
            htmlspecialchars($config->entityId),
            $config->nameIdFormat,
            $this->generateRequestedAuthnContext()
        );
        
        return trim($authnRequest);
    }

    public function processAssertion(string $samlResponse): SamlAssertion
    {
        // Decode SAML Response
        $decodedResponse = base64_decode($samlResponse);
        
        // Parse XML
        $dom = new \DOMDocument();
        $dom->loadXML($decodedResponse);
        
        // Extract assertion data (simplified)
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('saml2p', 'urn:oasis:names:tc:SAML:2.0:protocol');
        $xpath->registerNamespace('saml2', 'urn:oasis:names:tc:SAML:2.0:assertion');
        
        // Get NameID
        $nameIdNode = $xpath->query('//saml2:NameID')->item(0);
        $nameId = $nameIdNode ? $nameIdNode->nodeValue : '';
        $nameIdFormat = $nameIdNode ? $nameIdNode->getAttribute('Format') : '';
        
        // Get SessionIndex
        $sessionIndexNode = $xpath->query('//saml2:AuthnStatement/@SessionIndex')->item(0);
        $sessionIndex = $sessionIndexNode ? $sessionIndexNode->nodeValue : null;
        
        // Get Issuer
        $issuerNode = $xpath->query('//saml2:Issuer')->item(0);
        $issuer = $issuerNode ? $issuerNode->nodeValue : '';
        
        // Get Conditions
        $notBeforeNode = $xpath->query('//saml2:Conditions/@NotBefore')->item(0);
        $notOnOrAfterNode = $xpath->query('//saml2:Conditions/@NotOnOrAfter')->item(0);
        
        // Get Attributes
        $attributes = [];
        $attributeNodes = $xpath->query('//saml2:Attribute');
        foreach ($attributeNodes as $attributeNode) {
            $name = $attributeNode->getAttribute('Name');
            $values = [];
            $valueNodes = $xpath->query('.//saml2:AttributeValue', $attributeNode);
            foreach ($valueNodes as $valueNode) {
                $values[] = $valueNode->nodeValue;
            }
            $attributes[$name] = count($values) === 1 ? $values[0] : $values;
        }
        
        return SamlAssertion::fromArray([
            'name_id' => $nameId,
            'name_id_format' => $nameIdFormat,
            'session_index' => $sessionIndex,
            'issuer' => $issuer,
            'attributes' => $attributes,
            'not_before' => $notBeforeNode ? $notBeforeNode->nodeValue : null,
            'not_on_or_after' => $notOnOrAfterNode ? $notOnOrAfterNode->nodeValue : null,
            'is_valid' => true, // Would perform actual validation
            'raw_assertion' => ['xml' => $decodedResponse]
        ]);
    }

    public function validateAssertion(SamlAssertion $assertion): bool
    {
        // In a real implementation, this would:
        // 1. Validate XML signature
        // 2. Check conditions (NotBefore, NotOnOrAfter, Audience)
        // 3. Validate issuer
        // 4. Check assertion structure
        
        // Basic time validation
        if (!$assertion->isCurrentlyValid()) {
            Log::warning('SAML assertion time validation failed', [
                'provider' => $this->getName(),
                'name_id' => $assertion->nameId
            ]);
            return false;
        }
        
        // Check issuer
        $expectedIssuer = $this->config['idp_entity_id'] ?? null;
        if ($expectedIssuer && $assertion->issuer !== $expectedIssuer) {
            Log::warning('SAML assertion issuer validation failed', [
                'provider' => $this->getName(),
                'expected' => $expectedIssuer,
                'actual' => $assertion->issuer
            ]);
            return false;
        }
        
        return true;
    }

    public function extractUserAttributes(SamlAssertion $assertion): UserData
    {
        $config = $this->getSamlConfiguration();
        return $assertion->toUserData($config->attributeMapping);
    }

    public function getOrCreateUser(UserData $userData): User
    {
        $identifier = $userData->email ?? $userData->id;
        
        return User::firstOrCreate(
            ['email' => $identifier],
            [
                'name' => $userData->getDisplayName(),
                'email' => $userData->email ?? $identifier,
                'email_verified_at' => now(), // SAML assertions are trusted
            ]
        );
    }

    public function generateLogoutRequest(string $nameId, string $sessionIndex = null): string
    {
        $config = $this->getSamlConfiguration();
        $requestId = $this->generateRequestId();
        $issueInstant = gmdate('Y-m-d\TH:i:s\Z');
        
        $logoutRequest = sprintf('
            <saml2p:LogoutRequest
                xmlns:saml2p="urn:oasis:names:tc:SAML:2.0:protocol"
                xmlns:saml2="urn:oasis:names:tc:SAML:2.0:assertion"
                ID="%s"
                Version="2.0"
                IssueInstant="%s"
                Destination="%s">
                <saml2:Issuer>%s</saml2:Issuer>
                <saml2:NameID Format="%s">%s</saml2:NameID>
                %s
            </saml2p:LogoutRequest>',
            $requestId,
            $issueInstant,
            $config->sloUrl,
            htmlspecialchars($config->entityId),
            session('saml_name_id_format', $config->nameIdFormat),
            htmlspecialchars($nameId),
            $sessionIndex ? "<saml2p:SessionIndex>{$sessionIndex}</saml2p:SessionIndex>" : ''
        );
        
        return trim($logoutRequest);
    }

    public function getLogoutUrl(): ?string
    {
        $config = $this->getSamlConfiguration();
        
        if (!$config->sloUrl) {
            return null;
        }
        
        $nameId = session('saml_name_id');
        $sessionIndex = session('saml_session_index');
        
        if (!$nameId) {
            return null;
        }
        
        $logoutRequest = $this->generateLogoutRequest($nameId, $sessionIndex);
        $relayState = bin2hex(random_bytes(16));
        
        session(['saml_logout_relay_state' => $relayState]);
        
        $params = [
            'SAMLRequest' => base64_encode(gzdeflate($logoutRequest)),
            'RelayState' => $relayState,
        ];
        
        if ($config->shouldSignRequests()) {
            $params['SigAlg'] = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
            $params['Signature'] = $this->signQuery($params);
        }
        
        return $config->sloUrl . '?' . http_build_query($params);
    }

    public function logout(): void
    {
        session()->forget([
            'auth_provider',
            'auth_protocol',
            'saml_session_index',
            'saml_name_id',
            'saml_name_id_format',
            'user_data',
            'saml_auth_time',
            'saml_request_id',
            'saml_relay_state',
            'saml_logout_relay_state',
        ]);
    }

    public function clearSession(): void
    {
        $this->logout();
    }

    // Helper methods
    private function generateRequestId(): string
    {
        return '_' . bin2hex(random_bytes(16));
    }

    private function generateRequestedAuthnContext(): string
    {
        return '<saml2p:RequestedAuthnContext Comparison="exact">
                    <saml2:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml2:AuthnContextClassRef>
                </saml2p:RequestedAuthnContext>';
    }

    private function createPostRedirect(string $ssoUrl, string $samlRequest, string $relayState): RedirectResponse
    {
        $encodedRequest = base64_encode($samlRequest);
        
        $form = sprintf('
            <html>
            <body onload="document.forms[0].submit()">
                <form method="post" action="%s">
                    <input type="hidden" name="SAMLRequest" value="%s">
                    <input type="hidden" name="RelayState" value="%s">
                    <noscript>
                        <input type="submit" value="Continue">
                    </noscript>
                </form>
            </body>
            </html>',
            htmlspecialchars($ssoUrl),
            htmlspecialchars($encodedRequest),
            htmlspecialchars($relayState)
        );
        
        return response($form)->header('Content-Type', 'text/html');
    }

    private function signQuery(array $params): string
    {
        // In a real implementation, this would sign the query string
        // using the private key from configuration
        $config = $this->getSamlConfiguration();
        
        if (!$config->privateKey) {
            return '';
        }
        
        // Simplified signing (in real implementation, use proper crypto)
        $queryString = http_build_query($params);
        return base64_encode(hash('sha256', $queryString . $config->privateKey, true));
    }

    // Implement remaining interface methods
    public function validateAuthentication(): bool
    {
        return $this->hasValidSession();
    }

    public function hasValidSession(): bool
    {
        return session('auth_provider') === $this->getName() &&
               session('saml_name_id') !== null;
    }

    public function isTokenExpired(): bool
    {
        // SAML assertions don't have refresh tokens, check auth time
        $authTime = session('saml_auth_time');
        $maxAge = $this->config['max_session_age'] ?? 3600; // 1 hour default
        
        return $authTime && (time() - $authTime) > $maxAge;
    }

    public function getSessionUser(): ?UserData
    {
        $userData = session('user_data');
        return $userData ? UserData::fromArray($userData, $this->getName()) : null;
    }

    public function refreshAuthentication(): ?AuthenticationResponse
    {
        // SAML doesn't support token refresh, return null
        return null;
    }

    public function getServiceProviderMetadata(): string
    {
        $config = $this->getSamlConfiguration();
        
        return sprintf('
            <?xml version="1.0" encoding="UTF-8"?>
            <md:EntityDescriptor
                xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
                entityID="%s">
                <md:SPSSODescriptor
                    protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"
                    %s>
                    %s
                    <md:NameIDFormat>%s</md:NameIDFormat>
                    <md:AssertionConsumerService
                        Binding="%s"
                        Location="%s"
                        index="0"
                        isDefault="true"/>
                </md:SPSSODescriptor>
            </md:EntityDescriptor>',
            htmlspecialchars($config->entityId),
            $config->shouldSignRequests() ? 'AuthnRequestsSigned="true"' : '',
            $config->x509Certificate ? sprintf('<md:KeyDescriptor use="signing"><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:X509Data><ds:X509Certificate>%s</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor>', $config->x509Certificate) : '',
            $config->nameIdFormat,
            $config->binding,
            $config->acsUrl
        );
    }

    public function getIdentityProviderMetadata(): array
    {
        return $this->config['idp_metadata'] ?? [];
    }

    public function processLogoutResponse(string $samlResponse): bool
    {
        // Process SAML LogoutResponse
        return true; // Simplified
    }

    public function getBinding(): string
    {
        return $this->getSamlConfiguration()->binding;
    }

    public function getSsoServiceUrl(): string
    {
        return $this->getSamlConfiguration()->ssoUrl;
    }

    public function getSloServiceUrl(): ?string
    {
        return $this->getSamlConfiguration()->sloUrl;
    }

    public function getSessionIndex(): ?string
    {
        return session('saml_session_index');
    }

    public function getNameId(): ?string
    {
        return session('saml_name_id');
    }

    public function getAttributeMapping(): array
    {
        return $this->getSamlConfiguration()->attributeMapping;
    }

    public function requiresEncryption(): bool
    {
        return $this->getSamlConfiguration()->encryptAssertions;
    }

    public function requiresSigning(): bool
    {
        return $this->getSamlConfiguration()->signRequests;
    }

    public function getSupportedNameIdFormats(): array
    {
        return [
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
            'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
        ];
    }

    public function getCertificate(): ?string
    {
        return $this->getSamlConfiguration()->x509Certificate;
    }

    public function getPrivateKey(): ?string
    {
        return $this->getSamlConfiguration()->privateKey;
    }

    public function getMetadata(): array
    {
        return [
            'sp_metadata_xml' => $this->getServiceProviderMetadata(),
            'idp_metadata' => $this->getIdentityProviderMetadata(),
        ];
    }

    public function getSupportedScopes(): array
    {
        // SAML doesn't use scopes, return empty array
        return [];
    }

    public function getCapabilities(): array
    {
        $config = $this->getSamlConfiguration();
        
        return [
            'sso' => true,
            'slo' => !empty($config->sloUrl),
            'token_refresh' => false,
            'signing' => $config->signRequests,
            'encryption' => $config->encryptAssertions,
        ];
    }
}