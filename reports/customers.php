<?php
declare(strict_types=1);

$pageTitle = 'Customer Revenue';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$where = 'orders.order_date BETWEEN :date_from AND :date_to AND orders.status <> :cancelled' . reportSalesScope();
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'cancelled' => 'cancelled'] + reportScopeParams();
if ($filters['search'] !== '') {
    $where .= ' AND customers.company_name LIKE :search';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT customers.company_name, COUNT(orders.id) AS orders_count, COALESCE(SUM(orders.grand_total),0) AS revenue
    FROM customers INNER JOIN orders ON orders.customer_id = customers.id WHERE {$where} GROUP BY customers.id, customers.company_name", $params);
$rows = reportSort($rows, $filters['sort'], ['revenue_desc' => ['revenue', 'desc'], 'name_asc' => ['company_name', 'asc']]);
$total = 0; foreach ($rows as &$row) { $total += (float) $row['revenue']; $row['revenue'] = reportMoney($row['revenue']); } unset($row);
$summary = [['label' => 'Revenue', 'value' => reportMoney($total)], ['label' => 'Customers', 'value' => number_format(count($rows))], ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global']];
reportRenderPage($pageTitle, ['company_name' => 'Customer', 'orders_count' => 'Orders', 'revenue' => 'Revenue'], $rows, $summary, ['revenue_desc' => 'Revenue high to low', 'name_asc' => 'Customer A-Z']);
