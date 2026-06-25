<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

const ORDER_STATUSES = ['pending', 'completed', 'cancelled'];

function orderFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function orderPullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function orderRedirect(string $path): never
{
    redirect('orders/' . ltrim($path, '/'));
}

function orderCurrentUserId(): int
{
    $user = current_user();

    return (int) ($user['id'] ?? 0);
}

function orderMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function orderStatusClass(string $status): string
{
    return match ($status) {
        'completed' => 'success',
        'pending' => 'warning',
        'cancelled' => 'danger',
        default => 'draft',
    };
}

function orderScopeSql(string $alias = 'orders'): string
{
    return isSalesAgent() ? " AND {$alias}.user_id = :current_user_id" : '';
}

function orderScopeParams(): array
{
    return isSalesAgent() ? ['current_user_id' => orderCurrentUserId()] : [];
}

function orderCustomers(PDO $pdo): array
{
    $sql = 'SELECT id, company_name, contact_name FROM customers WHERE status <> :inactive';
    $params = ['inactive' => 'inactive'];

    if (isSalesAgent()) {
        $sql .= ' AND account_owner_id = :current_user_id';
        $params['current_user_id'] = orderCurrentUserId();
    }

    $sql .= ' ORDER BY company_name ASC';
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function orderProducts(PDO $pdo): array
{
    $statement = $pdo->prepare(
        'SELECT id, name, sku, unit_price, stock_quantity
         FROM products
         WHERE status = :status
         ORDER BY name ASC'
    );
    $statement->execute(['status' => 'active']);

    return $statement->fetchAll();
}

function orderFind(PDO $pdo, int $id): ?array
{
    $sql = 'SELECT orders.*, customers.company_name, customers.contact_name, customers.email, users.name AS sales_agent_name
            FROM orders
            INNER JOIN customers ON customers.id = orders.customer_id
            LEFT JOIN users ON users.id = orders.user_id
            WHERE orders.id = :id' . orderScopeSql();
    $params = ['id' => $id] + orderScopeParams();
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $order = $statement->fetch();

    return is_array($order) ? $order : null;
}

function generateOrderNumber(PDO $pdo): string
{
    $prefix = 'ORD-' . date('Y') . '-';

    do {
        $number = $prefix . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        $statement = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE order_number = :order_number');
        $statement->execute(['order_number' => $number]);
    } while ((int) $statement->fetchColumn() > 0);

    return $number;
}

function normalizeOrderInput(array $input): array
{
    $productIds = is_array($input['product_id'] ?? null) ? $input['product_id'] : [];
    $quantities = is_array($input['quantity'] ?? null) ? $input['quantity'] : [];
    $items = [];

    foreach ($productIds as $index => $productId) {
        $id = (int) $productId;
        $quantity = (int) ($quantities[$index] ?? 0);

        if ($id > 0 || $quantity > 0) {
            $items[] = ['product_id' => $id, 'quantity' => $quantity];
        }
    }

    return [
        'customer_id' => (int) ($input['customer_id'] ?? 0),
        'order_date' => cleanInput($input['order_date'] ?? date('Y-m-d'), 10),
        'status' => strtolower(cleanInput($input['status'] ?? 'pending', 30)),
        'discount_total' => cleanInput($input['discount_total'] ?? '0', 40),
        'tax_rate' => cleanInput($input['tax_rate'] ?? '0', 40),
        'notes' => cleanInput($input['notes'] ?? '', 5000),
        'items' => $items,
    ];
}

function validateOrderInput(array $data): array
{
    $errors = [];

    if ($data['customer_id'] <= 0) {
        $errors[] = 'Select a customer.';
    }

    if (!isValidDate($data['order_date'])) {
        $errors[] = 'Enter a valid order date.';
    }

    if (!in_array($data['status'], ORDER_STATUSES, true) || $data['status'] === 'cancelled') {
        $errors[] = 'Select pending or completed for a new order.';
    }

    foreach (['discount_total' => 'Discount', 'tax_rate' => 'Tax rate'] as $field => $label) {
        if (!is_numeric($data[$field]) || (float) $data[$field] < 0) {
            $errors[] = "{$label} must be a valid non-negative number.";
        }
    }

    if ($data['items'] === []) {
        $errors[] = 'Add at least one product.';
    }

    foreach ($data['items'] as $item) {
        if ($item['product_id'] <= 0) {
            $errors[] = 'Select a product for every order line.';
        }

        if ($item['quantity'] <= 0) {
            $errors[] = 'Quantity must be at least 1 for every order line.';
        }
    }

    return $errors;
}
