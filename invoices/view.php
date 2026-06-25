<?php
declare(strict_types=1);

$pageTitle = 'Invoice Details';

require_once __DIR__ . '/invoice_helpers.php';
require_permission('invoices');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$invoice = $id > 0 ? invoiceFind($pdo, $id) : null;
$flash = invoicePullFlash();

if (!$invoice) {
    http_response_code(404);
    exit('Invoice not found.');
}

$items = invoiceItems($pdo, $id);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <?php if ($flash): ?>
        <div class="alert alert--<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="module-toolbar print-hidden">
        <div>
            <h2><?= e($invoice['invoice_number']) ?></h2>
            <p><?= e($invoice['company_name']) ?> &middot; Balance <?= e(invoiceMoney($invoice['balance_due'])) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('invoices/index.php')) ?>">Back</a>
            <a class="button-link" href="<?= e(base_url('invoices/print.php?id=' . $id)) ?>">Print</a>
        </div>
    </section>

    <?php require __DIR__ . '/invoice_detail.php'; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
