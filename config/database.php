<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Database Configuration
|--------------------------------------------------------------------------
|
| XAMPP defaults:
| - Host: 127.0.0.1
| - Port: 3306
| - Username: root
| - Password: leave empty unless you set one in phpMyAdmin/MySQL
|
| Laragon defaults are usually the same:
| - Host: 127.0.0.1
| - Port: 3306
| - Username: root
| - Password: leave empty unless you changed it
|
| Create/import the database from database.sql, then set DB_DATABASE to:
| business_intelligence_dashboard
|
| For better security outside local development, set these values as
| environment variables instead of hard-coding real credentials here.
*/

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);

    return $value === false ? $default : $value;
};

$database = [
    'host' => $env('DB_HOST', '127.0.0.1'),
    'port' => (int) $env('DB_PORT', '3306'),
    'name' => $env('DB_DATABASE', 'business_intelligence_dashboard'),
    'user' => $env('DB_USERNAME', 'root'),
    'password' => $env('DB_PASSWORD', ''),
    'charset' => 'utf8mb4',
];

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $database['host'],
    $database['port'],
    $database['name'],
    $database['charset']
);

try {
    $pdo = new PDO($dsn, $database['user'], $database['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ]);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('A database connection error occurred. Please contact the administrator.');
}

return $pdo;
