<?php
declare(strict_types=1);

$pageTitle = 'Invoices';

require_once __DIR__ . '/invoice_helpers.php';
require_permission('invoices');

$pdo = require __DIR__ . '/../config/database.php';
$flash = invoicePullFlash();
$customers = invoiceCustomers($pdo);
$search = cleanInput($_GET['search'] ?? '', 120);
$status = strtolower(cleanInput($_GET['status'] ?? '', 30));
$customerId = intInput($_GET['customer_id'] ?? 0);
$dateFrom = cleanInput($_GET['date_from'] ?? '', 10);
$dateTo = cleanInput($_GET['date_to'] ?? '', 10);
$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = 'invoices.invoice_number LIKE :search';
    $params['search'] = '%' . $search . '%';
}

if ($status !== '' && in_array($status, INVOICE_STATUSES, true)) {
    $where[] = 'invoices.status = :status';
    $params['status'] = $status;
}

if ($customerId > 0) {
    $where[] = 'customers.id = :customer_id';
    $params['customer_id'] = $customerId;
}

if ($dateFrom !== '' && isValidDate($dateFrom)) {
    $where[] = 'invoices.invoice_date >= :date_from';
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '' && isValidDate($dateTo)) {
    $where[] = 'invoices.invoice_date <= :date_to';
    $params['date_to'] = $dateTo;
}

if (isSalesAgent()) {
    $where[] = 'orders.user_id = :current_user_id';
    $params['current_user_id'] = invoiceCurrentUserId();
}

$whereSql = implode(' AND ', $where);
$statement = $pdo->prepare(
    "SELECT invoices.*, orders.order_number, customers.company_name
     FROM invoices
     INNER JOIN orders ON orders.id = invoices.order_id
     INNER JOIN customers ON customers.id = orders.customer_id
     WHERE {$whereSql}
     ORDER BY invoices.invoice_date DESC, invoices.id DESC"
);
$statement->execute($params);
$invoices = $statement->fetchAll();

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
            <h2>Invoice Management</h2>
            <p>Generate, track, and print customer invoices.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('invoices/create.php')) ?>">Create invoice</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Invoice</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Invoice number">
        </div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (INVOICE_STATUSES as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(invoiceStatusLabel($option)) ?></option>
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
                <h2>Invoices</h2>
                <p><?= e((string) count($invoices)) ?> invoice<?= count($invoices) === 1 ? '' : 's' ?> found</p>
            </div>
        </div>

        <?php if ($invoices === []): ?>
            <div class="empty-state"><h3>No invoices found</h3><p>Create an invoice from an order to get started.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Invoice</th><th>Order</th><th>Customer</th><th>Due</th><th>Status</th><th>Total</th><th>Paid</th><th>Balance</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($invoices as $invoice): ?>
                        <?php $isOverdue = $invoice['due_date'] < date('Y-m-d') && (float) $invoice['balance_due'] > 0; ?>
                        <tr>
                            <td><strong><?= e($invoice['invoice_number']) ?></strong></td>
                            <td><?= e($invoice['order_number']) ?></td>
                            <td><?= e($invoice['company_name']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $invoice['due_date']))) ?></td>
                            <td>
                                <span class="status-badge status-badge--<?= e(invoiceStatusClass($invoice['status'])) ?>"><?= e(invoiceStatusLabel($invoice['status'])) ?></span>
                                <?php if ($isOverdue): ?><span class="status-badge status-badge--danger">Overdue</span><?php endif; ?>
                            </td>
                            <td><?= e(invoiceMoney($invoice['total'])) ?></td>
                            <td><?= e(invoiceMoney($invoice['amount_paid'])) ?></td>
                            <td><?= e(invoiceMoney($invoice['balance_due'])) ?></td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('invoices/view.php?id=' . (int) $invoice['id'])) ?>">View</a>
                                    <a href="<?= e(base_url('invoices/print.php?id=' . (int) $invoice['id'])) ?>">Print</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
