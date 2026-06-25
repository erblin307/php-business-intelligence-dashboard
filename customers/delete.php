<?php
declare(strict_types=1);

require_once __DIR__ . '/customer_helpers.php';
require_permission('customers');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!canDelete()) {
    http_response_code(403);
    exit('You do not have permission to delete customers.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    customerFlash('error', 'Your session expired. Please try again.');
    customerRedirect('index.php');
}

$id = intInput($_POST['id'] ?? 0);
$pdo = require __DIR__ . '/../config/database.php';
$customer = $id > 0 ? customerFind($pdo, $id) : null;

if (!$customer) {
    customerFlash('error', 'Customer not found.');
    customerRedirect('index.php');
}

try {
    $hasOrders = (int) customerScalar($pdo, 'SELECT COUNT(*) FROM orders WHERE customer_id = :customer_id', ['customer_id' => $id]);

    if ($hasOrders > 0) {
        customerFlash('error', 'This customer has order history and cannot be deleted.');
        customerRedirect('view.php?id=' . $id);
    }

    $statement = $pdo->prepare('DELETE FROM customers WHERE id = :id');
    $statement->execute(['id' => $id]);
    logAction($pdo, customerCurrentUserId() ?: null, 'customer_deleted', 'customers', $id);

    customerFlash('success', 'Customer deleted successfully.');
    customerRedirect('index.php');
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    customerFlash('error', 'Could not delete the customer. Please try again.');
    customerRedirect('view.php?id=' . $id);
}
