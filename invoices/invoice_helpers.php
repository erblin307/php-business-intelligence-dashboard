<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

const INVOICE_STATUSES = ['unpaid', 'partially_paid', 'paid', 'overdue'];

function invoiceFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function invoicePullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function invoiceRedirect(string $path): never
{
    redirect('invoices/' . ltrim($path, '/'));
}

function invoiceCurrentUserId(): int
{
    $user = current_user();

    return (int) ($user['id'] ?? 0);
}

function invoiceMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function invoiceStatusLabel(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function invoiceStatusClass(string $status): string
{
    return match ($status) {
        'paid' => 'success',
        'partially_paid' => 'warning',
        'overdue' => 'danger',
        'unpaid' => 'warning',
        default => 'draft',
    };
}

function calculateInvoiceStatus(float $total, float $paidAmount, string $dueDate): string
{
    $balanceDue = max(0.0, $total - $paidAmount);

    if ($balanceDue <= 0.0) {
        return 'paid';
    }

    if ($dueDate < date('Y-m-d')) {
        return 'overdue';
    }

    if ($paidAmount > 0.0 && $paidAmount < $total) {
        return 'partially_paid';
    }

    return 'unpaid';
}

function generateInvoiceNumber(PDO $pdo): string
{
    $rawPrefix = strtoupper(trim((string) getSetting('invoice_prefix', 'INV')));
    $prefix = preg_replace('/[^A-Z0-9-]/', '', $rawPrefix) ?: 'INV';
    $prefix = rtrim($prefix, '-') . '-' . date('Y') . '-';

    do {
        $number = $prefix . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        $statement = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE invoice_number = :invoice_number');
        $statement->execute(['invoice_number' => $number]);
    } while ((int) $statement->fetchColumn() > 0);

    return $number;
}

function invoiceScopeSql(string $orderAlias = 'orders'): string
{
    return isSalesAgent() ? " AND {$orderAlias}.user_id = :current_user_id" : '';
}

function invoiceScopeParams(): array
{
    return isSalesAgent() ? ['current_user_id' => invoiceCurrentUserId()] : [];
}

function invoiceFind(PDO $pdo, int $id): ?array
{
    $sql = 'SELECT invoices.*, orders.order_number, orders.order_date, orders.discount_total, orders.grand_total,
                   customers.company_name, customers.contact_name, customers.email, customers.billing_address,
                   customers.city, customers.state, customers.country
            FROM invoices
            INNER JOIN orders ON orders.id = invoices.order_id
            INNER JOIN customers ON customers.id = orders.customer_id
            WHERE invoices.id = :id' . invoiceScopeSql();
    $params = ['id' => $id] + invoiceScopeParams();
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $invoice = $statement->fetch();

    return is_array($invoice) ? $invoice : null;
}

function invoiceOrdersAvailable(PDO $pdo): array
{
    $sql = 'SELECT orders.id, orders.order_number, orders.order_date, orders.grand_total, customers.company_name
            FROM orders
            INNER JOIN customers ON customers.id = orders.customer_id
            LEFT JOIN invoices ON invoices.order_id = orders.id
            WHERE orders.status <> :cancelled
              AND invoices.id IS NULL' . invoiceScopeSql() . '
            ORDER BY orders.order_date DESC, orders.id DESC';
    $params = ['cancelled' => 'cancelled'] + invoiceScopeParams();
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function invoiceCustomers(PDO $pdo): array
{
    $sql = 'SELECT DISTINCT customers.id, customers.company_name
            FROM customers
            INNER JOIN orders ON orders.customer_id = customers.id
            INNER JOIN invoices ON invoices.order_id = orders.id
            WHERE 1 = 1' . invoiceScopeSql() . '
            ORDER BY customers.company_name ASC';
    $statement = $pdo->prepare($sql);
    $statement->execute(invoiceScopeParams());

    return $statement->fetchAll();
}

function invoiceItems(PDO $pdo, int $invoiceId): array
{
    $statement = $pdo->prepare(
        'SELECT order_items.*, products.name, products.sku
         FROM invoices
         INNER JOIN order_items ON order_items.order_id = invoices.order_id
         INNER JOIN products ON products.id = order_items.product_id
         WHERE invoices.id = :invoice_id
         ORDER BY order_items.id ASC'
    );
    $statement->execute(['invoice_id' => $invoiceId]);

    return $statement->fetchAll();
}
