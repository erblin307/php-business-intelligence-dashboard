<?php
declare(strict_types=1);

$pageTitle = 'Reports';

require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$reports = [
    ['title' => 'Daily Sales Report', 'href' => 'sales.php?group=daily'],
    ['title' => 'Monthly Sales Report', 'href' => 'sales.php?group=monthly'],
    ['title' => 'Profit and Loss Report', 'href' => 'profit_loss.php'],
    ['title' => 'Customer Revenue Report', 'href' => 'customers.php'],
    ['title' => 'Product Performance Report', 'href' => 'products.php'],
    ['title' => 'Invoice Aging Report', 'href' => 'invoices.php'],
    ['title' => 'Payment Collection Report', 'href' => 'payments.php'],
    ['title' => 'Expense Report', 'href' => 'expenses.php'],
    ['title' => 'Sales Agent Performance Report', 'href' => 'sales.php?group=agent'],
];

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>Reports</h2>
            <p>Business intelligence reports with exports and print views.</p>
        </div>
    </section>
    <section class="kpi-grid">
        <?php foreach ($reports as $report): ?>
            <?php if ($report['href'] === 'profit_loss.php' && !canAccessGlobalProfitReports()) { continue; } ?>
            <article class="kpi-card">
                <span><?= e($report['title']) ?></span>
                <strong>Open</strong>
                <a class="button-link" href="<?= e(base_url('reports/' . $report['href'])) ?>">View report</a>
            </article>
        <?php endforeach; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
