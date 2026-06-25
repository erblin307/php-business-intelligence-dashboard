<?php
declare(strict_types=1);

require_once __DIR__ . '/order_helpers.php';
require_permission('orders');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    orderFlash('error', 'Your session expired. Please try again.');
    orderRedirect('index.php');
}

$id = intInput($_POST['id'] ?? 0);
$pdo = require __DIR__ . '/../config/database.php';
$order = $id > 0 ? orderFind($pdo, $id) : null;

if (!$order) {
    orderFlash('error', 'Order not found.');
    orderRedirect('index.php');
}

if ($order['status'] === 'cancelled') {
    orderFlash('error', 'This order is already cancelled.');
    orderRedirect('view.php?id=' . $id);
}

try {
    $pdo->beginTransaction();

    if ($order['status'] === 'completed') {
        $itemsStatement = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = :order_id');
        $itemsStatement->execute(['order_id' => $id]);
        $restoreStatement = $pdo->prepare(
            'UPDATE products
             SET stock_quantity = stock_quantity + :quantity
             WHERE id = :product_id'
        );

        foreach ($itemsStatement->fetchAll() as $item) {
            $restoreStatement->execute([
                'quantity' => (int) $item['quantity'],
                'product_id' => (int) $item['product_id'],
            ]);
        }
    }

    $statement = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
    $statement->execute(['status' => 'cancelled', 'id' => $id]);

    $pdo->commit();
    orderFlash('success', 'Order cancelled successfully.');
    orderRedirect('view.php?id=' . $id);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($exception->getMessage());
    orderFlash('error', 'Could not cancel the order. Please try again.');
    orderRedirect('view.php?id=' . $id);
}
