<?php
declare(strict_types=1);

$pageTitle = 'Edit Expense';

require_once __DIR__ . '/expense_helpers.php';
require_permission('expenses');

$pdo = require __DIR__ . '/../config/database.php';
$categories = expenseCategories($pdo);
$id = intInput($_GET['id'] ?? $_POST['id'] ?? 0);
$expense = $id > 0 ? expenseFind($pdo, $id) : null;
$errors = [];

if (!$expense) {
    http_response_code(404);
    exit('Expense not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$submitted, $errors] = expenseValidate($_POST, $pdo);
        $expense = array_merge($expense, $submitted);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'UPDATE expenses
                     SET expense_category_id = :expense_category_id,
                         title = :title,
                         vendor = :vendor,
                         description = :description,
                         expense_date = :expense_date,
                         amount = :amount,
                         payment_method = :payment_method,
                         notes = :notes,
                         status = :status
                     WHERE id = :id'
                );
                $statement->execute([
                    'expense_category_id' => $submitted['expense_category_id'],
                    'title' => $submitted['title'],
                    'vendor' => $submitted['vendor'] ?: null,
                    'description' => $submitted['description'] ?: null,
                    'expense_date' => $submitted['expense_date'],
                    'amount' => $submitted['amount'],
                    'payment_method' => $submitted['payment_method'],
                    'notes' => $submitted['notes'] ?: null,
                    'status' => $submitted['status'],
                    'id' => $id,
                ]);

                expenseFlash('success', 'Expense updated successfully.');
                expenseRedirect('index.php');
            } catch (Throwable $exception) {
                error_log($exception->getMessage());
                $errors[] = 'Could not update the expense. Please try again.';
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
        <div><h2>Edit Expense</h2><p><?= e($expense['title']) ?></p></div>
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
            <input type="hidden" name="id" value="<?= e((string) $id) ?>">
            <?php require __DIR__ . '/form_fields.php'; ?>
            <div class="form-actions">
                <button type="submit">Save changes</button>
                <a href="<?= e(base_url('expenses/index.php')) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
