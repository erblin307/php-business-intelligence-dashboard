<?php
declare(strict_types=1);

$user = current_user();
$role = $user['role'] ?? 'Guest';
?>
<header class="topbar">
    <div class="topbar__title">
        <button class="topbar__menu" type="button" data-sidebar-toggle aria-controls="app-sidebar" aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>
        <p class="topbar__eyebrow">Business analytics</p>
        <h1><?= e($pageTitle ?? 'Dashboard') ?></h1>
    </div>
    <div class="topbar__actions">
        <button class="theme-toggle" type="button" data-theme-toggle aria-label="Toggle dark mode">
            <span class="theme-toggle__track">
                <span class="theme-toggle__thumb"></span>
            </span>
            <span class="theme-toggle__label">Dark</span>
        </button>
        <div class="topbar__user">
            <span class="user-avatar"><?= e(substr((string) ($user['name'] ?? 'G'), 0, 1)) ?></span>
            <span>
                <strong><?= e($user['name'] ?? 'Guest') ?></strong>
                <small><?= e($role) ?></small>
            </span>
        </div>
        <?php if ($user): ?>
            <form class="logout-form" method="post" action="<?= e(base_url('auth/logout.php')) ?>">
                <?= csrfInput() ?>
                <button class="logout-link" type="submit">Sign out</button>
            </form>
        <?php endif; ?>
    </div>
</header>
