<?php
declare(strict_types=1);

$pageTitle = 'Payment Details';

require_once __DIR__ . '/payment_helpers.php';
require_permission('payments');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$payment = $id > 0 ? paymentFind($pdo, $id) : null;
$flash = paymentPullFlash();

if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}

$historySql = 'SELECT payments.*
               FROM payments
               INNER JOIN invoices ON invoices.id = payments.invoice_id
               INNER JOIN orders ON orders.id = invoices.order_id
               WHERE payments.invoice_id = :invoice_id' . paymentScopeSql() . '
               ORDER BY payments.payment_date DESC, payments.id DESC';
$historyParams = ['invoice_id' => (int) $payment['invoice_id']] + paymentScopeParams();
$historyStatement = $pdo->prepare($historySql);
$historyStatement->execute($historyParams);
$paymentHistory = $historyStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <?php if ($flash): ?>
        <div class="alert alert--<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="module-toolbar">
        <div>
            <h2><?= e($payment['payment_reference']) ?></h2>
            <p><?= e($payment['company_name']) ?> &middot; <?= e($payment['invoice_number']) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('payments/index.php')) ?>">Back</a>
            <a class="button-link" href="<?= e(base_url('payments/create.php?invoice_id=' . (int) $payment['invoice_id'])) ?>">Add another payment</a>
        </div>
    </section>

    <section class="profile-grid">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Payment</h2>
                    <p>Transaction details</p>
                </div>
                <span class="status-badge status-badge--<?= e($payment['status'] === 'completed' ? 'success' : 'warning') ?>"><?= e(ucfirst($payment['status'])) ?></span>
            </div>
            <dl class="detail-list">
                <div><dt>Reference</dt><dd><?= e($payment['payment_reference']) ?></dd></div>
                <div><dt>Payment date</dt><dd><?= e(date('M j, Y', strtotime((string) $payment['payment_date']))) ?></dd></div>
                <div><dt>Method</dt><dd><?= e(paymentMethodLabel($payment['method'])) ?></dd></div>
                <div><dt>Amount</dt><dd><strong><?= e(paymentMoney($payment['amount'])) ?></strong></dd></div>
                <div><dt>Notes</dt><dd><?= e($payment['notes'] ?: '-') ?></dd></div>
            </dl>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Invoice</h2>
                    <p>Customer and balance context</p>
                </div>
            </div>
            <dl class="detail-list">
                <div><dt>Invoice</dt><dd><a href="<?= e(base_url('invoices/view.php?id=' . (int) $payment['invoice_id'])) ?>"><?= e($payment['invoice_number']) ?></a></dd></div>
                <div><dt>Customer</dt><dd><?= e($payment['company_name']) ?></dd></div>
                <div><dt>Contact</dt><dd><?= e($payment['contact_name']) ?> &middot; <?= e($payment['email']) ?></dd></div>
                <div><dt>Invoice total</dt><dd><?= e(paymentMoney($payment['total'])) ?></dd></div>
                <div><dt>Paid total</dt><dd><?= e(paymentMoney($payment['amount_paid'])) ?></dd></div>
                <div><dt>Balance due</dt><dd><?= e(paymentMoney($payment['balance_due'])) ?></dd></div>
            </dl>
        </article>
    </section>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Payment History</h2>
                <p>All payments for this invoice</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Reference</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($paymentHistory as $history): ?>
                    <tr>
                        <td><?= e($history['payment_reference']) ?></td>
                        <td><?= e(date('M j, Y', strtotime((string) $history['payment_date']))) ?></td>
                        <td><?= e(paymentMethodLabel($history['method'])) ?></td>
                        <td><?= e(paymentMoney($history['amount'])) ?></td>
                        <td><span class="status-badge status-badge--<?= e($history['status'] === 'completed' ? 'success' : 'warning') ?>"><?= e(ucfirst($history['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
