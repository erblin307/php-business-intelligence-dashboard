<?php
declare(strict_types=1);

$pageTitle = 'Payment Collection';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$where = 'payments.payment_date BETWEEN :date_from AND :date_to AND payments.status = :status' . reportSalesScope('orders');
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'status' => 'completed'] + reportScopeParams();
if ($filters['search'] !== '') {
    $where .= ' AND (payments.payment_reference LIKE :search OR customers.company_name LIKE :search OR invoices.invoice_number LIKE :search)';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT payments.payment_reference, payments.payment_date, customers.company_name, invoices.invoice_number, payments.method, payments.amount
    FROM payments INNER JOIN invoices ON invoices.id = payments.invoice_id INNER JOIN orders ON orders.id = invoices.order_id INNER JOIN customers ON customers.id = orders.customer_id WHERE {$where}", $params);
$rows = reportSort($rows, $filters['sort'], ['amount_desc' => ['amount', 'desc'], 'date_desc' => ['payment_date', 'desc']]);
$total = 0; foreach ($rows as &$row) { $total += (float)$row['amount']; $row['method'] = ucwords(str_replace('_', ' ', $row['method'])); $row['amount'] = reportMoney($row['amount']); } unset($row);
$summary = [['label' => 'Collected', 'value' => reportMoney($total)], ['label' => 'Payments', 'value' => number_format(count($rows))], ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global']];
reportRenderPage($pageTitle, ['payment_reference' => 'Reference', 'payment_date' => 'Date', 'company_name' => 'Customer', 'invoice_number' => 'Invoice', 'method' => 'Method', 'amount' => 'Amount'], $rows, $summary, ['amount_desc' => 'Amount high to low', 'date_desc' => 'Date newest']);
