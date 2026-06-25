<?php
declare(strict_types=1);

$pageTitle = 'Product Details';

require_once __DIR__ . '/product_helpers.php';
require_permission('products');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? 0);
$product = $id > 0 ? productFind($pdo, $id) : null;
$flash = productPullFlash();

if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

$salesStatement = $pdo->prepare(
    'SELECT order_items.quantity,
            order_items.unit_price,
            order_items.line_total,
            orders.order_number,
            orders.order_date,
            orders.status,
            customers.company_name
     FROM order_items
     INNER JOIN orders ON orders.id = order_items.order_id
     INNER JOIN customers ON customers.id = orders.customer_id
     WHERE order_items.product_id = :product_id
     ORDER BY orders.order_date DESC, order_items.id DESC'
);
$salesStatement->execute(['product_id' => $id]);
$salesHistory = $salesStatement->fetchAll();

$unitsSold = (int) productScalar($pdo, 'SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE product_id = :product_id', ['product_id' => $id]);
$salesRevenue = (float) productScalar($pdo, 'SELECT COALESCE(SUM(line_total), 0) FROM order_items WHERE product_id = :product_id', ['product_id' => $id]);
$profitPerUnit = productProfitPerUnit($product);
$profitMargin = productProfitMargin($product);
$stockValue = productStockValue($product);
$lowStock = productIsLowStock($product);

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
            <h2><?= e($product['name']) ?></h2>
            <p><?= e($product['sku']) ?> &middot; <?= e($product['category_name']) ?></p>
        </div>
        <div class="toolbar-actions">
            <a class="button-link button-link--secondary" href="<?= e(base_url('products/index.php')) ?>">Back</a>
            <a class="button-link" href="<?= e(base_url('products/edit.php?id=' . $id)) ?>">Edit</a>
            <?php if (canDelete()): ?>
                <form method="post" action="<?= e(base_url('products/delete.php')) ?>" onsubmit="return confirm('Delete this product?');">
                    <?= csrfInput() ?>
                    <input type="hidden" name="id" value="<?= e((string) $id) ?>">
                    <button class="button-link danger-button" type="submit">Delete</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="kpi-grid">
        <article class="kpi-card">
            <span>Profit per unit</span>
            <strong><?= e(productMoney($profitPerUnit)) ?></strong>
            <small class="metric-trend metric-trend--<?= $profitPerUnit >= 0 ? 'positive' : 'danger' ?>">Sale - purchase</small>
        </article>
        <article class="kpi-card">
            <span>Profit margin</span>
            <strong><?= e(number_format($profitMargin, 1)) ?>%</strong>
            <small class="metric-trend metric-trend--<?= $profitMargin >= 0 ? 'positive' : 'danger' ?>">Per sale</small>
        </article>
        <article class="kpi-card">
            <span>Stock value</span>
            <strong><?= e(productMoney($stockValue)) ?></strong>
            <small class="metric-trend metric-trend--<?= $lowStock ? 'danger' : 'positive' ?>"><?= $lowStock ? 'Low stock' : 'Healthy stock' ?></small>
        </article>
    </section>

    <section class="profile-grid">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Product Details</h2>
                    <p>Pricing, category, and stock controls</p>
                </div>
                <span class="status-badge status-badge--<?= e(productStatusClass($product['status'])) ?>"><?= e(ucfirst($product['status'])) ?></span>
            </div>
            <dl class="detail-list">
                <div><dt>Category</dt><dd><?= e($product['category_name']) ?></dd></div>
                <div><dt>SKU</dt><dd><?= e($product['sku']) ?></dd></div>
                <div><dt>Purchase price</dt><dd><?= e(productMoney($product['cost_price'])) ?></dd></div>
                <div><dt>Sale price</dt><dd><?= e(productMoney($product['unit_price'])) ?></dd></div>
                <div><dt>Stock quantity</dt><dd><?= e((string) $product['stock_quantity']) ?></dd></div>
                <div><dt>Reorder level</dt><dd><?= e((string) $product['reorder_level']) ?></dd></div>
                <div><dt>Description</dt><dd><?= e($product['description'] ?: '-') ?></dd></div>
            </dl>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Sales Summary</h2>
                    <p>Historical product movement</p>
                </div>
            </div>
            <div class="mini-metrics">
                <div><span>Units sold</span><strong><?= e((string) $unitsSold) ?></strong></div>
                <div><span>Revenue</span><strong><?= e(productMoney($salesRevenue)) ?></strong></div>
                <div><span>Rows</span><strong><?= e((string) count($salesHistory)) ?></strong></div>
            </div>
        </article>
    </section>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Sales History</h2>
                <p>Orders containing this product</p>
            </div>
        </div>
        <?php if ($salesHistory === []): ?>
            <div class="empty-state"><p>No order history found for this product.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th>Qty</th>
                        <th>Line Total</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($salesHistory as $sale): ?>
                        <tr>
                            <td><?= e($sale['order_number']) ?></td>
                            <td><?= e($sale['company_name']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $sale['order_date']))) ?></td>
                            <td><?= e((string) $sale['quantity']) ?></td>
                            <td><?= e(productMoney($sale['line_total'])) ?></td>
                            <td><span class="status-badge status-badge--<?= e(strtolower($sale['status'])) ?>"><?= e(ucfirst($sale['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
