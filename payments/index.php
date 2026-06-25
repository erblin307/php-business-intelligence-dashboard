<?php
declare(strict_types=1);

$pageTitle = 'Payments';

require_once __DIR__ . '/payment_helpers.php';
require_permission('payments');

$pdo = require __DIR__ . '/../config/database.php';
$flash = paymentPullFlash();
$customers = paymentCustomers($pdo);
$method = strtolower(cleanInput($_GET['method'] ?? '', 40));
$customerId = intInput($_GET['customer_id'] ?? 0);
$dateFrom = cleanInput($_GET['date_from'] ?? '', 10);
$dateTo = cleanInput($_GET['date_to'] ?? '', 10);
$where = ['1 = 1'];
$params = [];

if ($method !== '' && array_key_exists($method, PAYMENT_METHODS)) {
    $where[] = 'payments.method = :method';
    $params['method'] = $method;
}

if ($customerId > 0) {
    $where[] = 'customers.id = :customer_id';
    $params['customer_id'] = $customerId;
}

if ($dateFrom !== '' && isValidDate($dateFrom)) {
    $where[] = 'payments.payment_date >= :date_from';
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '' && isValidDate($dateTo)) {
    $where[] = 'payments.payment_date <= :date_to';
    $params['date_to'] = $dateTo;
}

if (isSalesAgent()) {
    $where[] = 'orders.user_id = :current_user_id';
    $params['current_user_id'] = paymentCurrentUserId();
}

$whereSql = implode(' AND ', $where);
$statement = $pdo->prepare(
    "SELECT payments.*, invoices.invoice_number, customers.company_name
     FROM payments
     INNER JOIN invoices ON invoices.id = payments.invoice_id
     INNER JOIN orders ON orders.id = invoices.order_id
     INNER JOIN customers ON customers.id = orders.customer_id
     WHERE {$whereSql}
     ORDER BY payments.payment_date DESC, payments.id DESC"
);
$statement->execute($params);
$payments = $statement->fetchAll();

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
            <h2>Payment Management</h2>
            <p>Record and review customer invoice payments.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('payments/create.php')) ?>">Add payment</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="method">Method</label>
            <select id="method" name="method">
                <option value="">All methods</option>
                <?php foreach (PAYMENT_METHODS as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $method === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="customer_id">Customer</label>
            <select id="customer_id" name="customer_id">
                <option value="">All customers</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?= e((string) $customer['id']) ?>" <?= $customerId === (int) $customer['id'] ? 'selected' : '' ?>><?= e($customer['company_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="date_from">From</label>
            <input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div>
            <label for="date_to">To</label>
            <input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Payment History</h2>
                <p><?= e((string) count($payments)) ?> payment<?= count($payments) === 1 ? '' : 's' ?> found</p>
            </div>
        </div>
        <?php if ($payments === []): ?>
            <div class="empty-state"><h3>No payments found</h3><p>Add a payment to an unpaid invoice.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Reference</th><th>Invoice</th><th>Customer</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><strong><?= e($payment['payment_reference']) ?></strong></td>
                            <td><?= e($payment['invoice_number']) ?></td>
                            <td><?= e($payment['company_name']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $payment['payment_date']))) ?></td>
                            <td><?= e(paymentMethodLabel($payment['method'])) ?></td>
                            <td><?= e(paymentMoney($payment['amount'])) ?></td>
                            <td><span class="status-badge status-badge--<?= e($payment['status'] === 'completed' ? 'success' : 'warning') ?>"><?= e(ucfirst($payment['status'])) ?></span></td>
                            <td><a href="<?= e(base_url('payments/view.php?id=' . (int) $payment['id'])) ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
