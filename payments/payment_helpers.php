<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../invoices/invoice_helpers.php';

const PAYMENT_METHODS = [
    'cash' => 'Cash',
    'bank_transfer' => 'Bank Transfer',
    'credit_card' => 'Credit Card',
    'paypal' => 'PayPal',
    'other' => 'Other',
];

function paymentFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function paymentPullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function paymentRedirect(string $path): never
{
    redirect('payments/' . ltrim($path, '/'));
}

function paymentCurrentUserId(): int
{
    $user = current_user();

    return (int) ($user['id'] ?? 0);
}

function paymentMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function paymentMethodLabel(string $method): string
{
    return PAYMENT_METHODS[$method] ?? ucwords(str_replace('_', ' ', $method));
}

function paymentScopeSql(string $orderAlias = 'orders'): string
{
    return isSalesAgent() ? " AND {$orderAlias}.user_id = :current_user_id" : '';
}

function paymentScopeParams(): array
{
    return isSalesAgent() ? ['current_user_id' => paymentCurrentUserId()] : [];
}

function paymentInvoices(PDO $pdo): array
{
    $sql = 'SELECT invoices.id, invoices.invoice_number, invoices.total, invoices.amount_paid, invoices.balance_due,
                   customers.company_name
            FROM invoices
            INNER JOIN orders ON orders.id = invoices.order_id
            INNER JOIN customers ON customers.id = orders.customer_id
            WHERE invoices.balance_due > 0' . paymentScopeSql() . '
            ORDER BY invoices.due_date ASC, invoices.id ASC';
    $statement = $pdo->prepare($sql);
    $statement->execute(paymentScopeParams());

    return $statement->fetchAll();
}

function paymentCustomers(PDO $pdo): array
{
    $sql = 'SELECT DISTINCT customers.id, customers.company_name
            FROM customers
            INNER JOIN orders ON orders.customer_id = customers.id
            INNER JOIN invoices ON invoices.order_id = orders.id
            INNER JOIN payments ON payments.invoice_id = invoices.id
            WHERE 1 = 1' . paymentScopeSql() . '
            ORDER BY customers.company_name ASC';
    $statement = $pdo->prepare($sql);
    $statement->execute(paymentScopeParams());

    return $statement->fetchAll();
}

function paymentFind(PDO $pdo, int $id): ?array
{
    $sql = 'SELECT payments.*, invoices.invoice_number, invoices.total, invoices.amount_paid, invoices.balance_due,
                   customers.company_name, customers.contact_name, customers.email
            FROM payments
            INNER JOIN invoices ON invoices.id = payments.invoice_id
            INNER JOIN orders ON orders.id = invoices.order_id
            INNER JOIN customers ON customers.id = orders.customer_id
            WHERE payments.id = :id' . paymentScopeSql();
    $params = ['id' => $id] + paymentScopeParams();
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $payment = $statement->fetch();

    return is_array($payment) ? $payment : null;
}

function recalculateInvoiceAfterPayment(PDO $pdo, int $invoiceId): void
{
    $invoiceStatement = $pdo->prepare(
        'SELECT invoices.id, invoices.total, invoices.due_date
         FROM invoices
         WHERE invoices.id = :id
         FOR UPDATE'
    );
    $invoiceStatement->execute(['id' => $invoiceId]);
    $invoice = $invoiceStatement->fetch();

    if (!$invoice) {
        throw new RuntimeException('Invoice not found.');
    }

    $paidStatement = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0)
         FROM payments
         WHERE invoice_id = :invoice_id
           AND status = :status'
    );
    $paidStatement->execute(['invoice_id' => $invoiceId, 'status' => 'completed']);
    $paidAmount = (float) $paidStatement->fetchColumn();
    $total = (float) $invoice['total'];
    $balanceDue = max(0.0, $total - $paidAmount);
    $status = calculateInvoiceStatus($total, $paidAmount, (string) $invoice['due_date']);

    $update = $pdo->prepare(
        'UPDATE invoices
         SET amount_paid = :amount_paid,
             balance_due = :balance_due,
             status = :status
         WHERE id = :id'
    );
    $update->execute([
        'amount_paid' => $paidAmount,
        'balance_due' => $balanceDue,
        'status' => $status,
        'id' => $invoiceId,
    ]);
}
