<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // 'zitadel' => [
    //     'client_id' => env('ZITADEL_CLIENT_ID'),
    //     'client_secret' => env('ZITADEL_CLIENT_SECRET'),
    //     'redirect' => env('ZITADEL_REDIRECT_URI'),
    //     'base_url' => env('ZITADEL_ISSUER', 'https://apps-example-a8qrce.us1.zitadel.cloud'),
    // ],

    'zitadel' => [
        'client_id' => env('ZITADEL_CLIENT_ID'),
        'client_secret' => env('ZITADEL_CLIENT_SECRET'),
        'redirect' => env('ZITADEL_REDIRECT_URI', env('APP_URL') . '/auth/zitadel/callback'),
        'base_url' => env('ZITADEL_ISSUER', 'https://dev-apps-dwjvvp.us1.zitadel.cloud'),
        'scopes' => ['openid', 'profile', 'email'],
        'name' => 'Zitadel',
        'protocol' => 'oidc',
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL') . '/auth/google/callback'),
        'scopes' => ['openid', 'profile', 'email'],
        'name' => 'Google',
        'protocol' => 'oauth2',
    ],

];
