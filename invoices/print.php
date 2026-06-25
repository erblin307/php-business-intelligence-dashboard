<?php
declare(strict_types=1);

$pageTitle = 'Print Invoice';

require_once __DIR__ . '/invoice_helpers.php';
require_permission('invoices');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$invoice = $id > 0 ? invoiceFind($pdo, $id) : null;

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
    <section class="module-toolbar print-hidden">
        <div>
            <h2>Print Invoice</h2>
            <p><?= e($invoice['invoice_number']) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('invoices/view.php?id=' . $id)) ?>">Back</a>
            <button type="button" class="button-link" onclick="window.print()">Print</button>
        </div>
    </section>

    <?php require __DIR__ . '/invoice_detail.php'; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
