<?php
declare(strict_types=1);

$pageTitle = 'Create Invoice';

require_once __DIR__ . '/invoice_helpers.php';
require_permission('invoices');

$pdo = require __DIR__ . '/../config/database.php';
$orders = invoiceOrdersAvailable($pdo);
$defaultDueDays = max(1, min(365, (int) getSetting('default_invoice_due_days', 30)));
$errors = [];
$form = [
    'order_id' => intInput($_GET['order_id'] ?? 0),
    'invoice_date' => date('Y-m-d'),
    'due_date' => date('Y-m-d', strtotime('+' . $defaultDueDays . ' days')),
    'amount_paid' => '0.00',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $form = [
            'order_id' => intInput($_POST['order_id'] ?? 0),
            'invoice_date' => cleanInput($_POST['invoice_date'] ?? '', 10),
            'due_date' => cleanInput($_POST['due_date'] ?? '', 10),
            'amount_paid' => cleanInput($_POST['amount_paid'] ?? '0', 40),
        ];

        if ($form['order_id'] <= 0) {
            $errors[] = 'Select an order.';
        }

        if (!isValidDate($form['invoice_date'])) {
            $errors[] = 'Enter a valid invoice date.';
        }

        if (!isValidDate($form['due_date'])) {
            $errors[] = 'Enter a valid due date.';
        }

        if (!is_numeric($form['amount_paid']) || (float) $form['amount_paid'] < 0) {
            $errors[] = 'Paid amount must be a valid non-negative number.';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $sql = 'SELECT orders.*, customers.company_name
                        FROM orders
                        INNER JOIN customers ON customers.id = orders.customer_id
                        LEFT JOIN invoices ON invoices.order_id = orders.id
                        WHERE orders.id = :order_id
                          AND orders.status <> :cancelled
                          AND invoices.id IS NULL' . invoiceScopeSql();
                $params = [
                    'order_id' => $form['order_id'],
                    'cancelled' => 'cancelled',
                ] + invoiceScopeParams();
                $statement = $pdo->prepare($sql);
                $statement->execute($params);
                $order = $statement->fetch();

                if (!$order) {
                    throw new RuntimeException('Select a valid order that has not already been invoiced.');
                }

                $total = (float) $order['grand_total'];
                $paidAmount = min((float) $form['amount_paid'], $total);
                $balanceDue = max(0.0, $total - $paidAmount);
                $status = calculateInvoiceStatus($total, $paidAmount, $form['due_date']);
                $invoiceNumber = generateInvoiceNumber($pdo);

                $insert = $pdo->prepare(
                    'INSERT INTO invoices
                        (order_id, invoice_number, invoice_date, due_date, status, subtotal, tax_total, total, amount_paid, balance_due)
                     VALUES
                        (:order_id, :invoice_number, :invoice_date, :due_date, :status, :subtotal, :tax_total, :total, :amount_paid, :balance_due)'
                );
                $insert->execute([
                    'order_id' => (int) $order['id'],
                    'invoice_number' => $invoiceNumber,
                    'invoice_date' => $form['invoice_date'],
                    'due_date' => $form['due_date'],
                    'status' => $status,
                    'subtotal' => (float) $order['subtotal'] - (float) $order['discount_total'],
                    'tax_total' => $order['tax_total'],
                    'total' => $total,
                    'amount_paid' => $paidAmount,
                    'balance_due' => $balanceDue,
                ]);

                $invoiceId = (int) $pdo->lastInsertId();
                logAction($pdo, invoiceCurrentUserId() ?: null, 'invoice_generated', 'invoices', $invoiceId);
                $pdo->commit();

                invoiceFlash('success', 'Invoice generated successfully.');
                invoiceRedirect('view.php?id=' . $invoiceId);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($exception->getMessage());
                $errors[] = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Could not create the invoice. Please try again.';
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
            <h2>Create Invoice</h2>
            <p>Generate an invoice from an existing order.</p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('invoices/index.php')) ?>">Back to invoices</a>
    </section>

    <?php if ($errors !== []): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="data-card">
        <?php if ($orders === []): ?>
            <div class="empty-state"><h3>No available orders</h3><p>All eligible orders already have invoices.</p></div>
        <?php else: ?>
            <form class="record-form" method="post" action="">
                <?= csrfInput() ?>
                <div class="form-grid">
                    <label>
                        Order
                        <select name="order_id" required>
                            <option value="">Select order</option>
                            <?php foreach ($orders as $order): ?>
                                <option value="<?= e((string) $order['id']) ?>" <?= (int) $form['order_id'] === (int) $order['id'] ? 'selected' : '' ?>>
                                    <?= e($order['order_number']) ?> - <?= e($order['company_name']) ?> - <?= e(invoiceMoney($order['grand_total'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        Invoice date
                        <input type="date" name="invoice_date" value="<?= e($form['invoice_date']) ?>" required>
                    </label>
                    <label>
                        Due date
                        <input type="date" name="due_date" value="<?= e($form['due_date']) ?>" required>
                    </label>
                    <label>
                        Paid amount
                        <input type="number" name="amount_paid" value="<?= e($form['amount_paid']) ?>" min="0" step="0.01">
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit">Generate invoice</button>
                    <a href="<?= e(base_url('invoices/index.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
