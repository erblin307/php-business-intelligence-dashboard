<?php
declare(strict_types=1);

$pageTitle = 'Customer Profile';

require_once __DIR__ . '/customer_helpers.php';
require_permission('customers');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$customer = $id > 0 ? customerFind($pdo, $id) : null;
$flash = customerPullFlash();

if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
}

if (!customerCanView($customer)) {
    http_response_code(403);
    exit('You do not have permission to view this customer.');
}

$ordersStatement = $pdo->prepare(
    'SELECT id, order_number, order_date, status, grand_total
     FROM orders
     WHERE customer_id = :customer_id
     ORDER BY order_date DESC, id DESC'
);
$ordersStatement->execute(['customer_id' => $id]);
$orders = $ordersStatement->fetchAll();

$invoicesStatement = $pdo->prepare(
    'SELECT invoices.id, invoices.invoice_number, invoices.invoice_date, invoices.due_date, invoices.status, invoices.total, invoices.amount_paid, invoices.balance_due
     FROM invoices
     INNER JOIN orders ON orders.id = invoices.order_id
     WHERE orders.customer_id = :customer_id
     ORDER BY invoices.invoice_date DESC, invoices.id DESC'
);
$invoicesStatement->execute(['customer_id' => $id]);
$invoices = $invoicesStatement->fetchAll();

$paymentsStatement = $pdo->prepare(
    'SELECT payments.payment_reference, payments.payment_date, payments.amount, payments.method, payments.status, invoices.invoice_number
     FROM payments
     INNER JOIN invoices ON invoices.id = payments.invoice_id
     INNER JOIN orders ON orders.id = invoices.order_id
     WHERE orders.customer_id = :customer_id
     ORDER BY payments.payment_date DESC, payments.id DESC'
);
$paymentsStatement->execute(['customer_id' => $id]);
$payments = $paymentsStatement->fetchAll();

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
            <h2><?= e($customer['company_name']) ?></h2>
            <p><?= e($customer['contact_name']) ?> &middot; <?= e($customer['email']) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('customers/index.php')) ?>">Back</a>
            <?php if (customerCanManage($customer)): ?>
                <a class="button-link" href="<?= e(base_url('customers/edit.php?id=' . $id)) ?>">Edit</a>
            <?php endif; ?>
        </div>
    </section>

    <section class="profile-grid">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Profile</h2>
                    <p>Customer contact and account details</p>
                </div>
                <span class="status-badge status-badge--<?= e(customerStatusClass($customer['status'])) ?>"><?= e(ucfirst($customer['status'])) ?></span>
            </div>
            <dl class="detail-list">
                <div><dt>Company</dt><dd><?= e($customer['company_name']) ?></dd></div>
                <div><dt>Contact</dt><dd><?= e($customer['contact_name']) ?></dd></div>
                <div><dt>Email</dt><dd><?= e($customer['email']) ?></dd></div>
                <div><dt>Phone</dt><dd><?= e($customer['phone'] ?: '-') ?></dd></div>
                <div><dt>Industry</dt><dd><?= e($customer['industry'] ?: '-') ?></dd></div>
                <div><dt>Owner</dt><dd><?= e($customer['account_owner_name'] ?: '-') ?></dd></div>
                <div><dt>Address</dt><dd><?= e(trim(($customer['billing_address'] ?? '') . ' ' . ($customer['city'] ?? '') . ' ' . ($customer['state'] ?? '') . ' ' . ($customer['country'] ?? '')) ?: '-') ?></dd></div>
            </dl>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Summary</h2>
                    <p>Customer activity totals</p>
                </div>
            </div>
            <div class="mini-metrics">
                <div><span>Orders</span><strong><?= e((string) count($orders)) ?></strong></div>
                <div><span>Invoices</span><strong><?= e((string) count($invoices)) ?></strong></div>
                <div><span>Payments</span><strong><?= e((string) count($payments)) ?></strong></div>
            </div>
        </article>
    </section>

    <section class="data-card history-card">
        <div class="card-heading">
            <div>
                <h2>Order History</h2>
                <p>Orders linked to this customer</p>
            </div>
        </div>
        <?php if ($orders === []): ?>
            <div class="empty-state"><p>No orders found for this customer.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?= e($order['order_number']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $order['order_date']))) ?></td>
                            <td><span class="status-badge status-badge--<?= e(strtolower($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                            <td><?= e(customerMoney($order['grand_total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="table-grid">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Invoice History</h2>
                    <p>Billing records</p>
                </div>
            </div>
            <?php if ($invoices === []): ?>
                <div class="empty-state"><p>No invoices found.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Invoice</th><th>Due</th><th>Status</th><th>Balance</th></tr></thead>
                        <tbody>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <td><?= e($invoice['invoice_number']) ?></td>
                                <td><?= e(date('M j, Y', strtotime((string) $invoice['due_date']))) ?></td>
                                <td><span class="status-badge status-badge--<?= e(strtolower(str_replace('_', '-', $invoice['status']))) ?>"><?= e(ucwords(str_replace('_', ' ', $invoice['status']))) ?></span></td>
                                <td><?= e(customerMoney($invoice['balance_due'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Payment History</h2>
                    <p>Collected payments</p>
                </div>
            </div>
            <?php if ($payments === []): ?>
                <div class="empty-state"><p>No payments found.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Reference</th><th>Date</th><th>Status</th><th>Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?= e($payment['payment_reference']) ?></td>
                                <td><?= e(date('M j, Y', strtotime((string) $payment['payment_date']))) ?></td>
                                <td><span class="status-badge status-badge--<?= e(strtolower($payment['status'])) ?>"><?= e(ucfirst($payment['status'])) ?></span></td>
                                <td><?= e(customerMoney($payment['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
