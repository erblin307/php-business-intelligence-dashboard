<?php
declare(strict_types=1);

$pageTitle = 'Order Details';

require_once __DIR__ . '/order_helpers.php';
require_permission('orders');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$order = $id > 0 ? orderFind($pdo, $id) : null;
$flash = orderPullFlash();

if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$itemsStatement = $pdo->prepare(
    'SELECT order_items.*, products.name, products.sku
     FROM order_items
     INNER JOIN products ON products.id = order_items.product_id
     WHERE order_items.order_id = :order_id
     ORDER BY order_items.id ASC'
);
$itemsStatement->execute(['order_id' => $id]);
$items = $itemsStatement->fetchAll();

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
            <h2><?= e($order['order_number']) ?></h2>
            <p><?= e($order['company_name']) ?> &middot; <?= e(date('M j, Y', strtotime((string) $order['order_date']))) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('orders/index.php')) ?>">Back</a>
            <button type="button" class="button-link" onclick="window.print()">Print summary</button>
            <?php if ($order['status'] !== 'cancelled'): ?>
                <form method="post" action="<?= e(base_url('orders/cancel.php')) ?>" onsubmit="return confirm('Cancel this order?');">
                    <?= csrfInput() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
                    <button class="button-link danger-button" type="submit">Cancel</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="profile-grid">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Order Summary</h2>
                    <p>Customer and sales details</p>
                </div>
                <span class="status-badge status-badge--<?= e(orderStatusClass($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span>
            </div>
            <dl class="detail-list">
                <div><dt>Order number</dt><dd><?= e($order['order_number']) ?></dd></div>
                <div><dt>Customer</dt><dd><?= e($order['company_name']) ?></dd></div>
                <div><dt>Contact</dt><dd><?= e($order['contact_name']) ?> &middot; <?= e($order['email']) ?></dd></div>
                <div><dt>Sales agent</dt><dd><?= e($order['sales_agent_name'] ?: '-') ?></dd></div>
                <div><dt>Order date</dt><dd><?= e(date('M j, Y', strtotime((string) $order['order_date']))) ?></dd></div>
                <div><dt>Notes</dt><dd><?= e($order['notes'] ?: '-') ?></dd></div>
            </dl>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Totals</h2>
                    <p>Calculated order amounts</p>
                </div>
            </div>
            <dl class="detail-list">
                <div><dt>Subtotal</dt><dd><?= e(orderMoney($order['subtotal'])) ?></dd></div>
                <div><dt>Discount</dt><dd><?= e(orderMoney($order['discount_total'])) ?></dd></div>
                <div><dt>Tax</dt><dd><?= e(orderMoney($order['tax_total'])) ?></dd></div>
                <div><dt>Total amount</dt><dd><strong><?= e(orderMoney($order['grand_total'])) ?></strong></dd></div>
            </dl>
        </article>
    </section>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Items</h2>
                <p>Products included in this order</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Product</th><th>SKU</th><th>Qty</th><th>Unit Price</th><th>Discount</th><th>Tax</th><th>Line Total</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= e($item['name']) ?></td>
                        <td><?= e($item['sku']) ?></td>
                        <td><?= e((string) $item['quantity']) ?></td>
                        <td><?= e(orderMoney($item['unit_price'])) ?></td>
                        <td><?= e(orderMoney($item['discount_amount'])) ?></td>
                        <td><?= e(orderMoney($item['tax_amount'])) ?></td>
                        <td><?= e(orderMoney($item['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
