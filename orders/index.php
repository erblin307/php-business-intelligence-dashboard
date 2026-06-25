<?php
declare(strict_types=1);

$pageTitle = 'Orders';

require_once __DIR__ . '/order_helpers.php';
require_permission('orders');

$pdo = require __DIR__ . '/../config/database.php';
$flash = orderPullFlash();
$status = strtolower(cleanInput($_GET['status'] ?? '', 30));
$search = cleanInput($_GET['search'] ?? '', 120);
$where = ['1 = 1'];
$params = [];

if ($status !== '' && in_array($status, ORDER_STATUSES, true)) {
    $where[] = 'orders.status = :status';
    $params['status'] = $status;
}

if ($search !== '') {
    $where[] = '(orders.order_number LIKE :search_order OR customers.company_name LIKE :search_company)';
    $params['search_order'] = '%' . $search . '%';
    $params['search_company'] = '%' . $search . '%';
}

if (isSalesAgent()) {
    $where[] = 'orders.user_id = :current_user_id';
    $params['current_user_id'] = orderCurrentUserId();
}

$whereSql = implode(' AND ', $where);
$statement = $pdo->prepare(
    "SELECT orders.*, customers.company_name
     FROM orders
     INNER JOIN customers ON customers.id = orders.customer_id
     WHERE {$whereSql}
     ORDER BY orders.order_date DESC, orders.id DESC"
);
$statement->execute($params);
$orders = $statement->fetchAll();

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
            <h2>Order Management</h2>
            <p>Create, track, and print customer orders.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('orders/create.php')) ?>">Create order</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Search</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Order number or customer">
        </div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (ORDER_STATUSES as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Orders</h2>
                <p><?= e((string) count($orders)) ?> order<?= count($orders) === 1 ? '' : 's' ?> found</p>
            </div>
        </div>
        <?php if ($orders === []): ?>
            <div class="empty-state"><h3>No orders found</h3><p>Create a new order to get started.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Order</th><th>Customer</th><th>Date</th><th>Status</th><th>Subtotal</th><th>Total</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><strong><?= e($order['order_number']) ?></strong></td>
                            <td><?= e($order['company_name']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $order['order_date']))) ?></td>
                            <td><span class="status-badge status-badge--<?= e(orderStatusClass($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                            <td><?= e(orderMoney($order['subtotal'])) ?></td>
                            <td><?= e(orderMoney($order['grand_total'])) ?></td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('orders/view.php?id=' . (int) $order['id'])) ?>">View</a>
                                    <?php if ($order['status'] !== 'cancelled'): ?>
                                        <form method="post" action="<?= e(base_url('orders/cancel.php')) ?>" onsubmit="return confirm('Cancel this order?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="id" value="<?= e((string) $order['id']) ?>">
                                            <button class="link-button danger-link" type="submit">Cancel</button>
                                        </form>
                                    <?php endif; ?>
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
