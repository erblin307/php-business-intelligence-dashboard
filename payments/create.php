<?php
declare(strict_types=1);

$pageTitle = 'Add Payment';

require_once __DIR__ . '/payment_helpers.php';
require_permission('payments');

$pdo = require __DIR__ . '/../config/database.php';
$invoices = paymentInvoices($pdo);
$errors = [];
$form = [
    'invoice_id' => intInput($_GET['invoice_id'] ?? 0),
    'payment_reference' => 'PAY-' . date('Ymd') . '-' . random_int(1000, 9999),
    'payment_date' => date('Y-m-d'),
    'amount' => '',
    'method' => 'bank_transfer',
    'notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $form = [
            'invoice_id' => intInput($_POST['invoice_id'] ?? 0),
            'payment_reference' => cleanInput($_POST['payment_reference'] ?? '', 100),
            'payment_date' => cleanInput($_POST['payment_date'] ?? '', 10),
            'amount' => cleanInput($_POST['amount'] ?? '', 40),
            'method' => strtolower(cleanInput($_POST['method'] ?? '', 40)),
            'notes' => cleanInput($_POST['notes'] ?? '', 255),
        ];

        if ($form['invoice_id'] <= 0) {
            $errors[] = 'Select an invoice.';
        }

        if ($form['payment_reference'] === '' || strlen($form['payment_reference']) > 100) {
            $errors[] = 'Reference number is required and must be 100 characters or fewer.';
        }

        if (!isValidDate($form['payment_date'])) {
            $errors[] = 'Enter a valid payment date.';
        }

        if (!is_numeric($form['amount']) || (float) $form['amount'] <= 0) {
            $errors[] = 'Payment amount must be greater than zero.';
        }

        if (!array_key_exists($form['method'], PAYMENT_METHODS)) {
            $errors[] = 'Select a valid payment method.';
        }

        if (strlen($form['notes']) > 255) {
            $errors[] = 'Notes must be 255 characters or fewer.';
        }

        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                $sql = 'SELECT invoices.*, customers.company_name
                        FROM invoices
                        INNER JOIN orders ON orders.id = invoices.order_id
                        INNER JOIN customers ON customers.id = orders.customer_id
                        WHERE invoices.id = :invoice_id
                          AND invoices.balance_due > 0' . paymentScopeSql() . '
                        FOR UPDATE';
                $params = ['invoice_id' => $form['invoice_id']] + paymentScopeParams();
                $statement = $pdo->prepare($sql);
                $statement->execute($params);
                $invoice = $statement->fetch();

                if (!$invoice) {
                    throw new RuntimeException('Select an invoice with an outstanding balance.');
                }

                $amount = round((float) $form['amount'], 2);
                $balanceDue = (float) $invoice['balance_due'];

                if ($amount > $balanceDue) {
                    throw new RuntimeException('Payment amount cannot be greater than the balance due of ' . paymentMoney($balanceDue) . '.');
                }

                $insert = $pdo->prepare(
                    'INSERT INTO payments
                        (invoice_id, payment_reference, payment_date, amount, method, status, notes)
                     VALUES
                        (:invoice_id, :payment_reference, :payment_date, :amount, :method, :status, :notes)'
                );
                $insert->execute([
                    'invoice_id' => (int) $invoice['id'],
                    'payment_reference' => $form['payment_reference'],
                    'payment_date' => $form['payment_date'],
                    'amount' => $amount,
                    'method' => $form['method'],
                    'status' => 'completed',
                    'notes' => $form['notes'] ?: null,
                ]);

                $paymentId = (int) $pdo->lastInsertId();
                recalculateInvoiceAfterPayment($pdo, (int) $invoice['id']);
                logAction($pdo, paymentCurrentUserId() ?: null, 'payment_added', 'payments', $paymentId);

                $pdo->commit();
                paymentFlash('success', 'Payment added successfully.');
                paymentRedirect('view.php?id=' . $paymentId);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($exception->getMessage());
                $errors[] = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : ($exception instanceof PDOException && $exception->getCode() === '23000'
                        ? 'A payment with this reference number already exists.'
                        : 'Could not add the payment. Please try again.');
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
            <h2>Add Payment</h2>
            <p>Record a payment against an outstanding invoice.</p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('payments/index.php')) ?>">Back to payments</a>
    </section>

    <?php if ($errors !== []): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="data-card">
        <?php if ($invoices === []): ?>
            <div class="empty-state"><h3>No open invoices</h3><p>All visible invoices are fully paid.</p></div>
        <?php else: ?>
            <form class="record-form" method="post" action="">
                <?= csrfInput() ?>
                <div class="form-grid">
                    <label class="form-field--wide">
                        Invoice
                        <select name="invoice_id" required>
                            <option value="">Select invoice</option>
                            <?php foreach ($invoices as $invoice): ?>
                                <option value="<?= e((string) $invoice['id']) ?>" <?= (int) $form['invoice_id'] === (int) $invoice['id'] ? 'selected' : '' ?>>
                                    <?= e($invoice['invoice_number']) ?> - <?= e($invoice['company_name']) ?> - Balance <?= e(paymentMoney($invoice['balance_due'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        Reference number
                        <input type="text" name="payment_reference" value="<?= e($form['payment_reference']) ?>" maxlength="100" required>
                    </label>
                    <label>
                        Payment date
                        <input type="date" name="payment_date" value="<?= e($form['payment_date']) ?>" required>
                    </label>
                    <label>
                        Amount
                        <input type="number" name="amount" value="<?= e($form['amount']) ?>" min="0.01" step="0.01" required>
                    </label>
                    <label>
                        Payment method
                        <select name="method" required>
                            <?php foreach (PAYMENT_METHODS as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $form['method'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="form-field--wide">
                        Notes
                        <textarea name="notes" maxlength="255" rows="4"><?= e($form['notes']) ?></textarea>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit">Add payment</button>
                    <a href="<?= e(base_url('payments/index.php')) ?>">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
