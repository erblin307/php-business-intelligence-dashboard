<?php
declare(strict_types=1);

require_once __DIR__ . '/expense_helpers.php';
require_permission('expenses');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!canDelete()) {
    http_response_code(403);
    exit('You do not have permission to delete expenses.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    expenseFlash('error', 'Your session expired. Please try again.');
    expenseRedirect('index.php');
}

$id = intInput($_POST['id'] ?? 0);
$pdo = require __DIR__ . '/../config/database.php';
$expense = $id > 0 ? expenseFind($pdo, $id) : null;

if (!$expense) {
    expenseFlash('error', 'Expense not found.');
    expenseRedirect('index.php');
}

try {
    $statement = $pdo->prepare('DELETE FROM expenses WHERE id = :id');
    $statement->execute(['id' => $id]);

    expenseFlash('success', 'Expense deleted successfully.');
    expenseRedirect('index.php');
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    expenseFlash('error', 'Could not delete the expense. Please try again.');
    expenseRedirect('index.php');
}
