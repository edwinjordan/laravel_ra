<?php
// Read .env values directly
function getEnvValue($key, $default = null) {
    $envFile = file_get_contents('.env');
    if (preg_match("/^$key=(.*)$/m", $envFile, $matches)) {
        return trim($matches[1]);
    }
    return $default;
}

// Simulate the config that would be passed to ExampleOidcProvider
$config = [
    'name' => 'zitadel',
    'issuer' => getEnvValue('ZITADEL_ISSUER', 'https://dev-apps-dwjvvp.us1.zitadel.cloud'),
    'client_id' => getEnvValue('ZITADEL_CLIENT_ID'),
    'client_secret' => getEnvValue('ZITADEL_CLIENT_SECRET'),
    'redirect_uri' => getEnvValue('ZITADEL_REDIRECT_URI', 'http://127.0.0.1:8000/auth/zitadel/callback'),
    'scopes' => ['openid', 'profile', 'email'],
];

echo "Config array:\n";
foreach ($config as $key => $value) {
    if (is_array($value)) {
        echo "$key: [array]\n";
        continue;
    }
    $status = is_null($value) ? 'NULL' : (empty($value) ? 'EMPTY' : 'SET (' . substr($value, 0, 30) . '...)');
    echo "$key: $status\n";
}

echo "\nTesting isConfigured logic:\n";
$required = ['issuer', 'client_id', 'client_secret', 'redirect_uri'];
$configValid = true;
foreach ($required as $key) {
    $hasKey = isset($config[$key]);
    $isEmpty = empty($config[$key]);
    $value = $config[$key] ?? 'NOT_SET';
    echo "$key: exists=" . ($hasKey ? 'yes' : 'no') . ", empty=" . ($isEmpty ? 'yes' : 'no') . "\n";
    if ($isEmpty) {
        $configValid = false;
    }
}

echo "\nConfiguration valid: " . ($configValid ? 'YES' : 'NO') . "\n";