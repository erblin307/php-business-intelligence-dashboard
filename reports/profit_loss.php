<?php
declare(strict_types=1);

$pageTitle = 'Profit and Loss';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports.global_profit');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to']];
$revenue = (float) reportScalar($pdo, 'SELECT COALESCE(SUM(total),0) FROM invoices WHERE invoice_date BETWEEN :date_from AND :date_to AND status = "paid"', $params);
$cost = (float) reportScalar($pdo, 'SELECT COALESCE(SUM(order_items.quantity * products.cost_price),0) FROM order_items INNER JOIN products ON products.id = order_items.product_id INNER JOIN orders ON orders.id = order_items.order_id WHERE orders.order_date BETWEEN :date_from AND :date_to AND orders.status <> "cancelled"', $params);
$expenses = (float) reportScalar($pdo, 'SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN :date_from AND :date_to AND status IN ("approved","paid")', $params);
$grossProfit = $revenue - $cost;
$netProfit = $grossProfit - $expenses;
$rows = [
    ['account' => 'Revenue', 'amount' => reportMoney($revenue)],
    ['account' => 'Product Cost', 'amount' => reportMoney($cost)],
    ['account' => 'Gross Profit', 'amount' => reportMoney($grossProfit)],
    ['account' => 'Expenses', 'amount' => reportMoney($expenses)],
    ['account' => 'Net Profit', 'amount' => reportMoney($netProfit)],
];
$summary = [
    ['label' => 'Revenue', 'value' => reportMoney($revenue)],
    ['label' => 'Expenses', 'value' => reportMoney($expenses), 'tone' => 'warning'],
    ['label' => 'Net Profit', 'value' => reportMoney($netProfit), 'tone' => $netProfit >= 0 ? 'positive' : 'danger'],
];
reportRenderPage($pageTitle, ['account' => 'Account', 'amount' => 'Amount'], $rows, $summary, []);
