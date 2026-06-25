<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

const PRODUCT_STATUSES = ['active', 'inactive', 'discontinued'];
const PRODUCT_PER_PAGE = 10;

function productFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function productPullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function productRedirect(string $path): never
{
    redirect('products/' . ltrim($path, '/'));
}

function productMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function productProfitPerUnit(array $product): float
{
    return (float) $product['unit_price'] - (float) $product['cost_price'];
}

function productProfitMargin(array $product): float
{
    $salePrice = (float) $product['unit_price'];

    if ($salePrice <= 0.0) {
        return 0.0;
    }

    return (productProfitPerUnit($product) / $salePrice) * 100;
}

function productStockValue(array $product): float
{
    return (int) $product['stock_quantity'] * (float) $product['cost_price'];
}

function productIsLowStock(array $product): bool
{
    return (int) $product['stock_quantity'] <= (int) $product['reorder_level'];
}

function productStatusClass(string $status): string
{
    return match ($status) {
        'active' => 'success',
        'inactive' => 'warning',
        'discontinued' => 'danger',
        default => 'draft',
    };
}

function productValidate(array $input, PDO $pdo): array
{
    $data = [
        'category_id' => (int) ($input['category_id'] ?? 0),
        'name' => cleanInput($input['name'] ?? '', 160),
        'sku' => strtoupper(cleanInput($input['sku'] ?? '', 80)),
        'description' => cleanInput($input['description'] ?? '', 5000),
        'cost_price' => cleanInput($input['cost_price'] ?? '0', 40),
        'unit_price' => cleanInput($input['unit_price'] ?? '0', 40),
        'stock_quantity' => cleanInput($input['stock_quantity'] ?? '0', 20),
        'reorder_level' => cleanInput($input['reorder_level'] ?? '0', 20),
        'status' => strtolower(cleanInput($input['status'] ?? 'active', 30)),
    ];
    $errors = [];

    if ($data['name'] === '' || strlen($data['name']) > 160) {
        $errors[] = 'Product name is required and must be 160 characters or fewer.';
    }

    if ($data['sku'] === '' || strlen($data['sku']) > 80) {
        $errors[] = 'SKU is required and must be 80 characters or fewer.';
    }

    if ($data['description'] !== '' && strlen($data['description']) > 5000) {
        $errors[] = 'Description is too long.';
    }

    if (!in_array($data['status'], PRODUCT_STATUSES, true)) {
        $errors[] = 'Select a valid product status.';
    }

    $categoryExists = false;
    if ($data['category_id'] > 0) {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = :id');
        $statement->execute(['id' => $data['category_id']]);
        $categoryExists = (int) $statement->fetchColumn() > 0;
    }

    if (!$categoryExists) {
        $errors[] = 'Select a valid category.';
    }

    foreach (['cost_price' => 'Purchase price', 'unit_price' => 'Sale price'] as $field => $label) {
        if (!is_numeric($data[$field]) || (float) $data[$field] < 0) {
            $errors[] = "{$label} must be a valid non-negative number.";
        } else {
            $data[$field] = number_format((float) $data[$field], 2, '.', '');
        }
    }

    foreach (['stock_quantity' => 'Stock quantity', 'reorder_level' => 'Reorder level'] as $field => $label) {
        if (!ctype_digit($data[$field])) {
            $errors[] = "{$label} must be a whole number.";
        } else {
            $data[$field] = (int) $data[$field];
        }
    }

    return [$data, $errors];
}

function productFind(PDO $pdo, int $id): ?array
{
    $statement = $pdo->prepare(
        'SELECT products.*, categories.name AS category_name
         FROM products
         INNER JOIN categories ON categories.id = products.category_id
         WHERE products.id = :id'
    );
    $statement->execute(['id' => $id]);
    $product = $statement->fetch();

    return is_array($product) ? $product : null;
}

function productCategories(PDO $pdo): array
{
    $statement = $pdo->prepare('SELECT id, name FROM categories ORDER BY name ASC');
    $statement->execute();

    return $statement->fetchAll();
}

function productScalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchColumn();
}

function productQuery(array $overrides = []): string
{
    $query = array_merge($_GET, $overrides);

    foreach ($query as $key => $value) {
        if (is_array($value) || is_object($value) || $value === null || $value === '') {
            unset($query[$key]);
        }
    }

    return http_build_query($query);
}
