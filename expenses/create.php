<?php
declare(strict_types=1);

$pageTitle = 'Add Expense';

require_once __DIR__ . '/expense_helpers.php';
require_permission('expenses');

$pdo = require __DIR__ . '/../config/database.php';
$categories = expenseCategories($pdo);
$errors = [];
$expense = [
    'expense_category_id' => 0,
    'title' => '',
    'vendor' => '',
    'amount' => '0.00',
    'expense_date' => date('Y-m-d'),
    'payment_method' => 'bank_transfer',
    'description' => '',
    'notes' => '',
    'status' => 'approved',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$expense, $errors] = expenseValidate($_POST, $pdo);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO expenses
                        (expense_category_id, user_id, title, vendor, description, expense_date, amount, payment_method, notes, status)
                     VALUES
                        (:expense_category_id, :user_id, :title, :vendor, :description, :expense_date, :amount, :payment_method, :notes, :status)'
                );
                $statement->execute([
                    'expense_category_id' => $expense['expense_category_id'],
                    'user_id' => expenseCurrentUserId() ?: null,
                    'title' => $expense['title'],
                    'vendor' => $expense['vendor'] ?: null,
                    'description' => $expense['description'] ?: null,
                    'expense_date' => $expense['expense_date'],
                    'amount' => $expense['amount'],
                    'payment_method' => $expense['payment_method'],
                    'notes' => $expense['notes'] ?: null,
                    'status' => $expense['status'],
                ]);
                logAction($pdo, expenseCurrentUserId() ?: null, 'expense_created', 'expenses', (int) $pdo->lastInsertId());

                expenseFlash('success', 'Expense created successfully.');
                expenseRedirect('index.php');
            } catch (Throwable $exception) {
                error_log($exception->getMessage());
                $errors[] = 'Could not create the expense. Please try again.';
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
        <div><h2>Add Expense</h2><p>Record a business expense.</p></div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('expenses/index.php')) ?>">Back to expenses</a>
    </section>

    <?php if ($errors !== []): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="data-card">
        <form class="record-form" method="post" action="">
            <?= csrfInput() ?>
            <?php require __DIR__ . '/form_fields.php'; ?>
            <div class="form-actions">
                <button type="submit">Create expense</button>
                <a href="<?= e(base_url('expenses/index.php')) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
