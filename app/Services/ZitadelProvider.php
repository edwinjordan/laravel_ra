<?php

namespace App\Services;

use SocialiteProviders\Manager\OAuth2\AbstractProvider;
use SocialiteProviders\Manager\OAuth2\User;

class ZitadelProvider extends AbstractProvider
{
    public const IDENTIFIER = 'ZITADEL';

    protected $scopes = ['openid', 'profile', 'email'];

    protected function getAuthUrl($state)
    {
        return $this->buildAuthUrlFromBase(
            env('ZITADEL_ISSUER') . '/oauth/v2/authorize',
            $state
        );
    }

    protected function getTokenUrl()
    {
        return env('ZITADEL_ISSUER') . '/oauth/v2/token';
    }

    protected function getUserByToken($token)
    {
        $response = $this->getHttpClient()->get(env('ZITADEL_ISSUER') . '/oidc/v1/userinfo', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
            ],
        ]);

        return json_decode((string) $response->getBody(), true);
    }

    protected function mapUserToObject(array $user)
    {
        return (new User())->setRaw($user)->map([
            'id'       => $user['sub'] ?? null,
            'nickname' => $user['preferred_username'] ?? null,
            'name'     => $user['name'] ?? null,
            'email'    => $user['email'] ?? null,
        ]);
    }

    public function handle()
    {
        $this->extendSocialite('zitadel', __CLASS__);
    }
}
