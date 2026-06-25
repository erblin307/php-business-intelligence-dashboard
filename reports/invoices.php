<?php
declare(strict_types=1);

$pageTitle = 'Invoice Aging';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$where = 'invoices.invoice_date BETWEEN :date_from AND :date_to' . reportSalesScope('orders');
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to']] + reportScopeParams();
if ($filters['search'] !== '') {
    $where .= ' AND (invoices.invoice_number LIKE :search OR customers.company_name LIKE :search)';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT invoices.invoice_number, customers.company_name, invoices.due_date, invoices.status, invoices.total, invoices.amount_paid, invoices.balance_due,
    DATEDIFF(CURDATE(), invoices.due_date) AS days_overdue
    FROM invoices INNER JOIN orders ON orders.id = invoices.order_id INNER JOIN customers ON customers.id = orders.customer_id WHERE {$where}", $params);
$rows = reportSort($rows, $filters['sort'], ['balance_desc' => ['balance_due', 'desc'], 'due_asc' => ['due_date', 'asc']]);
$balance = 0; foreach ($rows as &$row) { $balance += (float)$row['balance_due']; $row['total'] = reportMoney($row['total']); $row['amount_paid'] = reportMoney($row['amount_paid']); $row['balance_due'] = reportMoney($row['balance_due']); $row['status'] = ucwords(str_replace('_', ' ', $row['status'])); $row['days_overdue'] = max(0, (int)$row['days_overdue']); } unset($row);
$summary = [['label' => 'Open Balance', 'value' => reportMoney($balance), 'tone' => 'warning'], ['label' => 'Invoices', 'value' => number_format(count($rows))], ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global']];
reportRenderPage($pageTitle, ['invoice_number' => 'Invoice', 'company_name' => 'Customer', 'due_date' => 'Due Date', 'status' => 'Status', 'total' => 'Total', 'amount_paid' => 'Paid', 'balance_due' => 'Balance', 'days_overdue' => 'Days Overdue'], $rows, $summary, ['balance_desc' => 'Balance high to low', 'due_asc' => 'Due date oldest']);
