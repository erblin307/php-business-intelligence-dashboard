<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$appConfig = app_config();
$timezone = (string) getSetting('timezone', $appConfig['timezone'] ?? 'UTC');
date_default_timezone_set(in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC');

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name((string) ($appConfig['session_name'] ?? 'business_dashboard_session'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (bool) ($appConfig['production'] ?? false),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function session_timeout_seconds(): int
{
    return (int) app_config('session_timeout', 1800);
}

function end_user_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

function session_has_expired(): bool
{
    if (empty($_SESSION['user']) || empty($_SESSION['last_activity'])) {
        return false;
    }

    return (time() - (int) $_SESSION['last_activity']) > session_timeout_seconds();
}

function refresh_session_activity(): void
{
    $_SESSION['last_activity'] = time();
}

function current_user(): ?array
{
    if (session_has_expired()) {
        end_user_session();
        return null;
    }

    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    $loggedIn = current_user() !== null;

    if ($loggedIn) {
        refresh_session_activity();
    }

    return $loggedIn;
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? base_url('dashboard.php');
        redirect('auth/login.php');
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role_name'],
        'role_slug' => $user['role_slug'],
    ];

    refresh_session_activity();
}
