<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

const EXPENSE_STATUSES = ['pending', 'approved', 'rejected', 'paid'];
const EXPENSE_METHODS = [
    'cash' => 'Cash',
    'bank_transfer' => 'Bank Transfer',
    'credit_card' => 'Credit Card',
    'paypal' => 'PayPal',
    'other' => 'Other',
];

function expenseFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function expensePullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function expenseRedirect(string $path): never
{
    redirect('expenses/' . ltrim($path, '/'));
}

function expenseCurrentUserId(): int
{
    $user = current_user();

    return (int) ($user['id'] ?? 0);
}

function expenseMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function expenseMethodLabel(string $method): string
{
    return EXPENSE_METHODS[$method] ?? ucwords(str_replace('_', ' ', $method));
}

function expenseStatusClass(string $status): string
{
    return match ($status) {
        'paid', 'approved' => 'success',
        'pending' => 'warning',
        'rejected' => 'danger',
        default => 'draft',
    };
}

function expenseCategories(PDO $pdo): array
{
    $statement = $pdo->prepare('SELECT id, name FROM expense_categories ORDER BY name ASC');
    $statement->execute();

    return $statement->fetchAll();
}

function expenseFind(PDO $pdo, int $id): ?array
{
    $statement = $pdo->prepare(
        'SELECT expenses.*, expense_categories.name AS category_name, users.name AS submitted_by
         FROM expenses
         INNER JOIN expense_categories ON expense_categories.id = expenses.expense_category_id
         LEFT JOIN users ON users.id = expenses.user_id
         WHERE expenses.id = :id'
    );
    $statement->execute(['id' => $id]);
    $expense = $statement->fetch();

    return is_array($expense) ? $expense : null;
}

function expenseValidate(array $input, PDO $pdo): array
{
    $data = [
        'expense_category_id' => (int) ($input['expense_category_id'] ?? 0),
        'title' => cleanInput($input['title'] ?? '', 160),
        'vendor' => cleanInput($input['vendor'] ?? '', 160),
        'amount' => cleanInput($input['amount'] ?? '0', 40),
        'expense_date' => cleanInput($input['expense_date'] ?? '', 10),
        'payment_method' => strtolower(cleanInput($input['payment_method'] ?? 'bank_transfer', 40)),
        'description' => cleanInput($input['description'] ?? '', 5000),
        'notes' => cleanInput($input['notes'] ?? '', 5000),
        'status' => strtolower(cleanInput($input['status'] ?? 'approved', 30)),
    ];
    $errors = [];

    if ($data['title'] === '' || strlen($data['title']) > 160) {
        $errors[] = 'Title is required and must be 160 characters or fewer.';
    }

    if ($data['vendor'] !== '' && strlen($data['vendor']) > 160) {
        $errors[] = 'Vendor must be 160 characters or fewer.';
    }

    if (!is_numeric($data['amount']) || (float) $data['amount'] <= 0) {
        $errors[] = 'Amount must be greater than zero.';
    } else {
        $data['amount'] = number_format((float) $data['amount'], 2, '.', '');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['expense_date'])) {
        $errors[] = 'Enter a valid expense date.';
    }

    if (!array_key_exists($data['payment_method'], EXPENSE_METHODS)) {
        $errors[] = 'Select a valid payment method.';
    }

    if (!in_array($data['status'], EXPENSE_STATUSES, true)) {
        $errors[] = 'Select a valid status.';
    }

    if (strlen($data['description']) > 255) {
        $errors[] = 'Description must be 255 characters or fewer.';
    }

    $categoryStatement = $pdo->prepare('SELECT COUNT(*) FROM expense_categories WHERE id = :id');
    $categoryStatement->execute(['id' => $data['expense_category_id']]);
    if ((int) $categoryStatement->fetchColumn() === 0) {
        $errors[] = 'Select a valid category.';
    }

    return [$data, $errors];
}
