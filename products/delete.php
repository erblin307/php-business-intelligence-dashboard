<?php
declare(strict_types=1);

require_once __DIR__ . '/product_helpers.php';
require_permission('products');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!canDelete()) {
    http_response_code(403);
    exit('You do not have permission to delete products.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    productFlash('error', 'Your session expired. Please try again.');
    productRedirect('index.php');
}

$id = intInput($_POST['id'] ?? 0);
$pdo = require __DIR__ . '/../config/database.php';
$product = $id > 0 ? productFind($pdo, $id) : null;

if (!$product) {
    productFlash('error', 'Product not found.');
    productRedirect('index.php');
}

try {
    $orderItems = (int) productScalar($pdo, 'SELECT COUNT(*) FROM order_items WHERE product_id = :product_id', ['product_id' => $id]);

    if ($orderItems > 0) {
        productFlash('error', 'This product has order history and cannot be deleted.');
        productRedirect('view.php?id=' . $id);
    }

    $statement = $pdo->prepare('DELETE FROM products WHERE id = :id');
    $statement->execute(['id' => $id]);
    $auditUser = current_user();
    logAction($pdo, isset($auditUser['id']) ? (int) $auditUser['id'] : null, 'product_deleted', 'products', $id);

    productFlash('success', 'Product deleted successfully.');
    productRedirect('index.php');
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    productFlash('error', 'Could not delete the product. Please try again.');
    productRedirect('view.php?id=' . $id);
}
