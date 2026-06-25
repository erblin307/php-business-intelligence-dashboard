<?php
declare(strict_types=1);

$pageTitle = 'Expenses';

require_once __DIR__ . '/expense_helpers.php';
require_permission('expenses');

$pdo = require __DIR__ . '/../config/database.php';
$flash = expensePullFlash();
$categories = expenseCategories($pdo);
$categoryId = intInput($_GET['category_id'] ?? 0);
$dateFrom = cleanInput($_GET['date_from'] ?? '', 10);
$dateTo = cleanInput($_GET['date_to'] ?? '', 10);
$search = cleanInput($_GET['search'] ?? '', 120);
$where = ['1 = 1'];
$params = [];

if ($categoryId > 0) {
    $where[] = 'expenses.expense_category_id = :category_id';
    $params['category_id'] = $categoryId;
}

if ($dateFrom !== '' && isValidDate($dateFrom)) {
    $where[] = 'expenses.expense_date >= :date_from';
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '' && isValidDate($dateTo)) {
    $where[] = 'expenses.expense_date <= :date_to';
    $params['date_to'] = $dateTo;
}

if ($search !== '') {
    $where[] = 'expenses.title LIKE :search';
    $params['search'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);
$statement = $pdo->prepare(
    "SELECT expenses.*, expense_categories.name AS category_name
     FROM expenses
     INNER JOIN expense_categories ON expense_categories.id = expenses.expense_category_id
     WHERE {$whereSql}
     ORDER BY expenses.expense_date DESC, expenses.id DESC"
);
$statement->execute($params);
$expenses = $statement->fetchAll();

$monthlyStatement = $pdo->prepare(
    "SELECT DATE_FORMAT(expense_date, '%Y-%m') AS month_label, COALESCE(SUM(amount), 0) AS total
     FROM expenses
     GROUP BY DATE_FORMAT(expense_date, '%Y-%m')
     ORDER BY month_label DESC
     LIMIT 6"
);
$monthlyStatement->execute();
$monthlySummary = $monthlyStatement->fetchAll();

$categoryStatement = $pdo->prepare(
    'SELECT expense_categories.name, COALESCE(SUM(expenses.amount), 0) AS total
     FROM expense_categories
     LEFT JOIN expenses ON expenses.expense_category_id = expense_categories.id
     GROUP BY expense_categories.id, expense_categories.name
     ORDER BY total DESC'
);
$categoryStatement->execute();
$categorySummary = $categoryStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <?php if ($flash): ?>
        <div class="alert alert--<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="module-toolbar">
        <div>
            <h2>Expense Management</h2>
            <p>Track operational spending and category trends.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('expenses/create.php')) ?>">Add expense</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Search title</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Expense title">
        </div>
        <div>
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="date_from">From</label>
            <input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div>
            <label for="date_to">To</label>
            <input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="dashboard-grid">
        <article class="data-card">
            <div class="card-heading"><div><h2>Monthly Summary</h2><p>Last six expense months</p></div></div>
            <?php if ($monthlySummary === []): ?>
                <div class="empty-state"><p>No monthly expense data yet.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Month</th><th>Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($monthlySummary as $row): ?>
                            <tr><td><?= e($row['month_label']) ?></td><td><?= e(expenseMoney($row['total'])) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
        <article class="data-card">
            <div class="card-heading"><div><h2>By Category</h2><p>Expense totals by category</p></div></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Category</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($categorySummary as $row): ?>
                        <tr><td><?= e($row['name']) ?></td><td><?= e(expenseMoney($row['total'])) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Expenses</h2>
                <p><?= e((string) count($expenses)) ?> expense<?= count($expenses) === 1 ? '' : 's' ?> found</p>
            </div>
        </div>
        <?php if ($expenses === []): ?>
            <div class="empty-state"><h3>No expenses found</h3><p>Add an expense or adjust your filters.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Title</th><th>Category</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td><strong><?= e($expense['title']) ?></strong><br><small><?= e($expense['vendor'] ?: '') ?></small></td>
                            <td><?= e($expense['category_name']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $expense['expense_date']))) ?></td>
                            <td><?= e(expenseMethodLabel($expense['payment_method'])) ?></td>
                            <td><?= e(expenseMoney($expense['amount'])) ?></td>
                            <td><span class="status-badge status-badge--<?= e(expenseStatusClass($expense['status'])) ?>"><?= e(ucfirst($expense['status'])) ?></span></td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('expenses/edit.php?id=' . (int) $expense['id'])) ?>">Edit</a>
                                    <?php if (canDelete()): ?>
                                        <form method="post" action="<?= e(base_url('expenses/delete.php')) ?>" onsubmit="return confirm('Delete this expense?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="id" value="<?= e((string) $expense['id']) ?>">
                                            <button class="link-button danger-link" type="submit">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
