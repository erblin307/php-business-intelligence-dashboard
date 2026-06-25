<?php
declare(strict_types=1);

$pageTitle = 'Create Order';

require_once __DIR__ . '/order_helpers.php';
require_permission('orders');

$pdo = require __DIR__ . '/../config/database.php';
$customers = orderCustomers($pdo);
$products = orderProducts($pdo);
$defaultTaxPercentage = max(0.0, min(100.0, (float) getSetting('tax_percentage', 0)));
$errors = [];
$orderData = [
    'customer_id' => 0,
    'order_date' => date('Y-m-d'),
    'status' => 'pending',
    'discount_total' => '0.00',
    'tax_rate' => number_format($defaultTaxPercentage, 2, '.', ''),
    'notes' => '',
    'items' => [['product_id' => 0, 'quantity' => 1]],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $orderData = normalizeOrderInput($_POST);
        $errors = validateOrderInput($orderData);

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $customerSql = 'SELECT id FROM customers WHERE id = :id AND status <> :inactive';
                $customerParams = ['id' => $orderData['customer_id'], 'inactive' => 'inactive'];

                if (isSalesAgent()) {
                    $customerSql .= ' AND account_owner_id = :current_user_id';
                    $customerParams['current_user_id'] = orderCurrentUserId();
                }

                $customerStatement = $pdo->prepare($customerSql);
                $customerStatement->execute($customerParams);

                if (!$customerStatement->fetch()) {
                    throw new RuntimeException('Select a valid customer.');
                }

                $productIds = array_values(array_unique(array_column($orderData['items'], 'product_id')));
                $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                $productStatement = $pdo->prepare(
                    "SELECT id, name, unit_price, stock_quantity
                     FROM products
                     WHERE status = 'active'
                       AND id IN ({$placeholders})
                     FOR UPDATE"
                );
                $productStatement->execute($productIds);
                $availableProducts = [];

                foreach ($productStatement->fetchAll() as $product) {
                    $availableProducts[(int) $product['id']] = $product;
                }

                $quantityByProduct = [];
                foreach ($orderData['items'] as $item) {
                    $productId = (int) $item['product_id'];
                    $quantityByProduct[$productId] = ($quantityByProduct[$productId] ?? 0) + (int) $item['quantity'];
                }

                foreach ($quantityByProduct as $productId => $quantity) {
                    if (!isset($availableProducts[$productId])) {
                        throw new RuntimeException('One selected product is unavailable.');
                    }

                    if ($quantity > (int) $availableProducts[$productId]['stock_quantity']) {
                        throw new RuntimeException($availableProducts[$productId]['name'] . ' only has ' . $availableProducts[$productId]['stock_quantity'] . ' units available.');
                    }
                }

                $subtotal = 0.0;
                $preparedItems = [];

                foreach ($orderData['items'] as $item) {
                    $product = $availableProducts[(int) $item['product_id']];
                    $quantity = (int) $item['quantity'];
                    $unitPrice = (float) $product['unit_price'];
                    $lineSubtotal = $unitPrice * $quantity;
                    $subtotal += $lineSubtotal;
                    $preparedItems[] = [
                        'product_id' => (int) $product['id'],
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'line_subtotal' => $lineSubtotal,
                    ];
                }

                $discountTotal = min((float) $orderData['discount_total'], $subtotal);
                $taxableAmount = max(0.0, $subtotal - $discountTotal);
                $taxTotal = round($taxableAmount * ((float) $orderData['tax_rate'] / 100), 2);
                $grandTotal = round($taxableAmount + $taxTotal, 2);
                $orderNumber = generateOrderNumber($pdo);

                $orderStatement = $pdo->prepare(
                    'INSERT INTO orders
                        (customer_id, user_id, order_number, order_date, status, subtotal, discount_total, tax_total, grand_total, notes)
                     VALUES
                        (:customer_id, :user_id, :order_number, :order_date, :status, :subtotal, :discount_total, :tax_total, :grand_total, :notes)'
                );
                $orderStatement->execute([
                    'customer_id' => $orderData['customer_id'],
                    'user_id' => orderCurrentUserId() ?: null,
                    'order_number' => $orderNumber,
                    'order_date' => $orderData['order_date'],
                    'status' => $orderData['status'],
                    'subtotal' => $subtotal,
                    'discount_total' => $discountTotal,
                    'tax_total' => $taxTotal,
                    'grand_total' => $grandTotal,
                    'notes' => $orderData['notes'] ?: null,
                ]);
                $orderId = (int) $pdo->lastInsertId();

                $itemStatement = $pdo->prepare(
                    'INSERT INTO order_items
                        (order_id, product_id, quantity, unit_price, discount_amount, tax_amount, line_total)
                     VALUES
                        (:order_id, :product_id, :quantity, :unit_price, :discount_amount, :tax_amount, :line_total)'
                );
                $stockStatement = $pdo->prepare(
                    'UPDATE products
                     SET stock_quantity = stock_quantity - :quantity
                     WHERE id = :product_id
                       AND stock_quantity >= :quantity'
                );

                foreach ($preparedItems as $item) {
                    $lineDiscount = $subtotal > 0 ? round($discountTotal * ($item['line_subtotal'] / $subtotal), 2) : 0.0;
                    $lineTax = $taxableAmount > 0 ? round($taxTotal * (($item['line_subtotal'] - $lineDiscount) / $taxableAmount), 2) : 0.0;
                    $lineTotal = round($item['line_subtotal'] - $lineDiscount + $lineTax, 2);

                    $itemStatement->execute([
                        'order_id' => $orderId,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'discount_amount' => $lineDiscount,
                        'tax_amount' => $lineTax,
                        'line_total' => $lineTotal,
                    ]);

                    if ($orderData['status'] === 'completed') {
                        $stockStatement->execute([
                            'quantity' => $item['quantity'],
                            'product_id' => $item['product_id'],
                        ]);

                        if ($stockStatement->rowCount() !== 1) {
                            throw new RuntimeException('Stock changed while saving. Please review quantities and try again.');
                        }
                    }
                }

                logAction($pdo, orderCurrentUserId() ?: null, 'order_created', 'orders', $orderId);
                $pdo->commit();
                orderFlash('success', 'Order created successfully.');
                orderRedirect('view.php?id=' . $orderId);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Could not create the order. Please try again.';
                error_log($exception->getMessage());
                $errors[] = $message;
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>Create Order</h2>
            <p>Add products, validate stock, and calculate totals.</p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('orders/index.php')) ?>">Back to orders</a>
    </section>

    <?php if ($errors !== []): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="data-card">
        <form class="record-form order-form" method="post" action="" data-order-form>
            <?= csrfInput() ?>
            <div class="form-grid">
                <label>
                    Customer
                    <select name="customer_id" required>
                        <option value="">Select customer</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?= e((string) $customer['id']) ?>" <?= (int) $orderData['customer_id'] === (int) $customer['id'] ? 'selected' : '' ?>><?= e($customer['company_name']) ?> - <?= e($customer['contact_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Order date
                    <input type="date" name="order_date" value="<?= e($orderData['order_date']) ?>" required>
                </label>
                <label>
                    Status
                    <select name="status" required>
                        <option value="pending" <?= $orderData['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="completed" <?= $orderData['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </label>
                <label>
                    Discount
                    <input type="number" name="discount_total" value="<?= e($orderData['discount_total']) ?>" min="0" step="0.01" data-order-discount>
                </label>
                <label>
                    Tax rate (%)
                    <input type="number" name="tax_rate" value="<?= e($orderData['tax_rate']) ?>" min="0" step="0.01" data-order-tax-rate>
                </label>
                <label class="form-field--wide">
                    Notes
                    <textarea name="notes" rows="3"><?= e($orderData['notes']) ?></textarea>
                </label>
            </div>

            <div class="order-items" data-order-items>
                <div class="card-heading">
                    <div>
                        <h2>Order Items</h2>
                        <p>Select products and quantities.</p>
                    </div>
                    <button type="button" class="button-link button-link--secondary" data-add-order-row>Add product</button>
                </div>

                <?php foreach ($orderData['items'] as $item): ?>
                    <div class="order-item-row" data-order-row>
                        <label>
                            Product
                            <select name="product_id[]" data-product-select required>
                                <option value="" data-price="0" data-stock="0">Select product</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= e((string) $product['id']) ?>" data-price="<?= e((string) $product['unit_price']) ?>" data-stock="<?= e((string) $product['stock_quantity']) ?>" <?= (int) $item['product_id'] === (int) $product['id'] ? 'selected' : '' ?>>
                                        <?= e($product['name']) ?> (<?= e($product['sku']) ?>) - <?= e(orderMoney($product['unit_price'])) ?> / Stock <?= e((string) $product['stock_quantity']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>
                            Quantity
                            <input type="number" name="quantity[]" value="<?= e((string) $item['quantity']) ?>" min="1" step="1" data-quantity-input required>
                        </label>
                        <div class="line-total" data-line-total>$0.00</div>
                        <button type="button" class="link-button danger-link" data-remove-order-row>Remove</button>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="order-summary">
                <div><span>Subtotal</span><strong data-order-subtotal>$0.00</strong></div>
                <div><span>Discount</span><strong data-order-discount-display>$0.00</strong></div>
                <div><span>Tax</span><strong data-order-tax-display>$0.00</strong></div>
                <div><span>Total</span><strong data-order-total>$0.00</strong></div>
            </div>

            <div class="form-actions">
                <button type="submit">Save order</button>
                <a href="<?= e(base_url('orders/index.php')) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
