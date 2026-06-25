<?php
declare(strict_types=1);

function app_config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;

    if ($config === null) {
        $config = require __DIR__ . '/../config/app.php';
    }

    if ($key === null) {
        return $config;
    }

    return $config[$key] ?? $default;
}

function base_url(string $path = ''): string
{
    $baseUrl = rtrim((string) app_config('base_url', ''), '/');
    $path = ltrim($path, '/');

    return $path === '' ? ($baseUrl ?: '/') : $baseUrl . '/' . $path;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getSetting(string $key, mixed $default = null): mixed
{
    static $settings = null;

    if ($settings === null) {
        $settings = [];

        try {
            $pdo = require __DIR__ . '/../config/database.php';
            $statement = $pdo->query('SELECT setting_key, setting_value FROM settings');

            foreach ($statement->fetchAll() as $row) {
                $settings[(string) $row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $exception) {
            error_log('Settings load failed: ' . $exception->getMessage());
        }
    }

    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

function settingCurrency(): string
{
    $currency = strtoupper(trim((string) getSetting('currency', app_config('currency', 'USD'))));

    return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
}

function formatCurrency(float|int|string $amount, ?string $currency = null): string
{
    $symbols = [
        'USD' => '$',
        'EUR' => 'EUR ',
        'GBP' => 'GBP ',
    ];
    $code = strtoupper($currency ?? settingCurrency());
    $prefix = $symbols[$code] ?? $code . ' ';

    return $prefix . number_format((float) $amount, 2);
}

function isValidDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);

    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
}

function cleanInput(mixed $value, int $maxLength = 255): string
{
    if (is_array($value) || is_object($value)) {
        return '';
    }

    return substr(trim((string) $value), 0, $maxLength);
}

function intInput(mixed $value, int $default = 0, int $min = 0, ?int $max = null): int
{
    $value = cleanInput($value, 32);

    if ($value === '') {
        return $default;
    }

    $number = filter_var($value, FILTER_VALIDATE_INT);

    if ($number === false) {
        return $default;
    }

    $number = (int) $number;

    if ($number < $min) {
        return $min;
    }

    if ($max !== null && $number > $max) {
        return $max;
    }

    return $number;
}

function active_nav(string $section): string
{
    $scriptName = strtolower((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $section = strtolower($section);
    $current = basename(dirname($scriptName));

    if ($current === '.' || $current === '') {
        $current = basename($scriptName);
    }

    if ($section === 'dashboard' && str_ends_with($scriptName, 'dashboard.php')) {
        return 'is-active';
    }

    return str_contains($scriptName, '/' . $section . '/') || str_contains($current, $section) ? 'is-active' : '';
}

function redirect(string $path): never
{
    header('Location: ' . base_url($path));
    exit;
}

function role_default_path(string $role): string
{
    return match (strtolower($role)) {
        'admin', 'administrator' => 'dashboard.php',
        'manager' => 'reports/index.php',
        'sales_agent', 'sales agent' => 'orders/index.php',
        default => 'dashboard.php',
    };
}

function redirect_after_login(string $role): never
{
    $path = role_default_path($role);
    $absolutePath = dirname(__DIR__) . '/' . ltrim($path, '/');

    if (!is_file($absolutePath)) {
        $path = 'dashboard.php';
    }

    redirect($path);
}

function client_ip_address(): ?string
{
    $forwardedFor = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');

    if ($forwardedFor !== '') {
        $firstIp = trim(explode(',', $forwardedFor)[0]);

        if (filter_var($firstIp, FILTER_VALIDATE_IP)) {
            return $firstIp;
        }
    }

    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    return filter_var($remoteAddress, FILTER_VALIDATE_IP) ? $remoteAddress : null;
}

function logAction(PDO $pdo, ?int $userId, string $action, string $tableName, int|string|null $recordId = null): void
{
    try {
        static $auditColumns = null;

        if ($auditColumns === null) {
            $auditColumns = [];
            $columns = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);

            foreach ($columns as $column) {
                $auditColumns[(string) $column] = true;
            }
        }

        $tableColumn = isset($auditColumns['table_name']) ? 'table_name' : 'entity_type';
        $recordColumn = isset($auditColumns['record_id']) ? 'record_id' : 'entity_id';
        $fields = ['user_id', 'action', $tableColumn, $recordColumn, 'ip_address'];
        $placeholders = [':user_id', ':action', ':table_name', ':record_id', ':ip_address'];
        $params = [
            'user_id' => $userId ?: null,
            'action' => substr($action, 0, 120),
            'table_name' => substr($tableName, 0, 80),
            'record_id' => $recordId === null || $recordId === '' ? null : (int) $recordId,
            'ip_address' => client_ip_address(),
        ];

        if (isset($auditColumns['user_agent'])) {
            $fields[] = 'user_agent';
            $placeholders[] = ':user_agent';
            $params['user_agent'] = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
        }

        $sql = 'INSERT INTO audit_logs (' . implode(', ', $fields) . ')
                VALUES (' . implode(', ', $placeholders) . ')';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
    } catch (Throwable $exception) {
        error_log('Audit log failed: ' . $exception->getMessage());
    }
}
