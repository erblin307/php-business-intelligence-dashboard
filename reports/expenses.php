<?php
declare(strict_types=1);

$pageTitle = 'Expense Report';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$where = 'expenses.expense_date BETWEEN :date_from AND :date_to';
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to']];
if (isSalesAgent()) {
    $where .= ' AND expenses.user_id = :current_user_id';
    $params['current_user_id'] = (int) (current_user()['id'] ?? 0);
}
if ($filters['search'] !== '') {
    $where .= ' AND (expenses.title LIKE :search OR expense_categories.name LIKE :search)';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT expenses.title, expense_categories.name AS category, expenses.expense_date, expenses.payment_method, expenses.status, expenses.amount
    FROM expenses INNER JOIN expense_categories ON expense_categories.id = expenses.expense_category_id WHERE {$where}", $params);
$rows = reportSort($rows, $filters['sort'], ['amount_desc' => ['amount', 'desc'], 'date_desc' => ['expense_date', 'desc']]);
$total = 0; foreach ($rows as &$row) { $total += (float)$row['amount']; $row['payment_method'] = ucwords(str_replace('_', ' ', $row['payment_method'])); $row['amount'] = reportMoney($row['amount']); } unset($row);
$summary = [['label' => 'Expenses', 'value' => reportMoney($total), 'tone' => 'warning'], ['label' => 'Rows', 'value' => number_format(count($rows))], ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global']];
reportRenderPage($pageTitle, ['title' => 'Title', 'category' => 'Category', 'expense_date' => 'Date', 'payment_method' => 'Method', 'status' => 'Status', 'amount' => 'Amount'], $rows, $summary, ['amount_desc' => 'Amount high to low', 'date_desc' => 'Date newest']);
