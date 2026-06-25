<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

if (is_logged_in()) {
    $user = current_user();
    redirect_after_login((string) ($user['role_slug'] ?? ''));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email = strtolower(cleanInput($_POST['email'] ?? '', 190));
        $password = is_string($_POST['password'] ?? null) ? (string) $_POST['password'] : '';

        if ($email === '' || $password === '') {
            $error = 'Please enter your email and password.';
        } else {
            try {
                $pdo = require __DIR__ . '/../config/database.php';

                $statement = $pdo->prepare(
                    'SELECT users.id, users.name, users.email, users.password_hash, roles.name AS role_name, roles.slug AS role_slug
                     FROM users
                     INNER JOIN roles ON roles.id = users.role_id
                     WHERE users.email = :email
                       AND users.status = :status
                     LIMIT 1'
                );
                $statement->execute([
                    'email' => $email,
                    'status' => 'active',
                ]);
                $user = $statement->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    login_user($user);

                    $updateLogin = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
                    $updateLogin->execute(['id' => (int) $user['id']]);
                    logAction($pdo, (int) $user['id'], 'user_login', 'users', (int) $user['id']);

                    redirect_after_login((string) $user['role_slug']);
                }

                $error = 'Invalid email or password.';
            } catch (Throwable $exception) {
                error_log($exception->getMessage());
                $error = 'We could not sign you in right now. Please try again later.';
            }
        }
    }
}

$pageTitle = 'Sign in';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e((string) app_config('name')) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <h1><?= e((string) app_config('name')) ?></h1>
        <p>Sign in to continue.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert--error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="">
            <?= csrfInput() ?>
            <label>
                Email
                <input type="email" name="email" autocomplete="email" required>
            </label>
            <label>
                Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>
