<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    redirect('dashboard.php');
}

$user = current_user();
$userId = isset($user['id']) ? (int) $user['id'] : null;

try {
    $pdo = require __DIR__ . '/../config/database.php';
    logAction($pdo, $userId, 'user_logout', 'users', $userId);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
}

end_user_session();

redirect('auth/login.php');
