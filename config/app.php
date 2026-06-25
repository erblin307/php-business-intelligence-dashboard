<?php
declare(strict_types=1);

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);

    return $value === false ? $default : $value;
};

$envBool = static function (string $key, bool $default = false) use ($env): bool {
    $value = filter_var($env($key, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

    return $value ?? $default;
};

return [
    'name' => 'Business Intelligence Dashboard',
    'base_url' => $env('APP_BASE_URL', 'http://localhost/business-dashboard'),
    'currency' => 'USD',
    'timezone' => $env('APP_TIMEZONE', 'UTC'),
    'debug' => $envBool('APP_DEBUG'),
    'production' => $envBool('APP_PRODUCTION'),
    'session_name' => 'business_dashboard_session',
    'session_timeout' => 1800,
];
