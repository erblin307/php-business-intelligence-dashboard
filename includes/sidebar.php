<?php
declare(strict_types=1);

$navigationItems = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php', 'section' => 'dashboard', 'abbr' => 'DB'],
    ['label' => 'Customers', 'href' => 'customers/index.php', 'section' => 'customers', 'abbr' => 'CU'],
    ['label' => 'Products', 'href' => 'products/index.php', 'section' => 'products', 'abbr' => 'PR'],
    ['label' => 'Orders', 'href' => 'orders/index.php', 'section' => 'orders', 'abbr' => 'OR'],
    ['label' => 'Invoices', 'href' => 'invoices/index.php', 'section' => 'invoices', 'abbr' => 'IN'],
    ['label' => 'Payments', 'href' => 'payments/index.php', 'section' => 'payments', 'abbr' => 'PA'],
    ['label' => 'Expenses', 'href' => 'expenses/index.php', 'section' => 'expenses', 'abbr' => 'EX'],
    ['label' => 'Reports', 'href' => 'reports/index.php', 'section' => 'reports', 'abbr' => 'RE'],
    ['label' => 'Users', 'href' => 'users/index.php', 'section' => 'users', 'abbr' => 'US'],
    ['label' => 'Settings', 'href' => 'settings/index.php', 'section' => 'settings', 'abbr' => 'SE'],
    ['label' => 'Audit Logs', 'href' => 'audit_logs/index.php', 'section' => 'audit_logs', 'abbr' => 'AL'],
];

$visibleNavigationItems = array_filter(
    $navigationItems,
    static fn (array $item): bool => canAccess($item['section'])
);
?>
<div class="sidebar-backdrop" data-sidebar-close></div>
<aside class="sidebar" id="app-sidebar" aria-label="Main navigation">
    <div class="sidebar__header">
        <a class="sidebar__brand" href="<?= e(base_url('dashboard.php')) ?>">
            <span class="sidebar__mark">BI</span>
            <span><?= e((string) app_config('name')) ?></span>
        </a>
        <button class="sidebar__close" type="button" data-sidebar-close aria-label="Close navigation">x</button>
    </div>
    <nav class="sidebar__nav">
        <?php foreach ($visibleNavigationItems as $item): ?>
            <a class="sidebar__link <?= e(active_nav($item['section'])) ?>" href="<?= e(base_url($item['href'])) ?>">
                <span class="sidebar__abbr" aria-hidden="true"><?= e($item['abbr']) ?></span>
                <?= e($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
