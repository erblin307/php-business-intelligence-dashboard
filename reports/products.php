<?php
declare(strict_types=1);

$pageTitle = 'Product Performance';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$where = 'orders.order_date BETWEEN :date_from AND :date_to AND orders.status <> :cancelled' . reportSalesScope();
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'cancelled' => 'cancelled'] + reportScopeParams();
if ($filters['search'] !== '') {
    $where .= ' AND (products.name LIKE :search OR products.sku LIKE :search)';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT products.name, products.sku, SUM(order_items.quantity) AS units, COALESCE(SUM(order_items.line_total),0) AS revenue, COALESCE(SUM(order_items.quantity * products.cost_price),0) AS cost
    FROM order_items INNER JOIN products ON products.id = order_items.product_id INNER JOIN orders ON orders.id = order_items.order_id WHERE {$where} GROUP BY products.id, products.name, products.sku", $params);
$rows = reportSort($rows, $filters['sort'], ['revenue_desc' => ['revenue', 'desc'], 'units_desc' => ['units', 'desc']]);
$total = 0; foreach ($rows as &$row) { $profit = (float)$row['revenue'] - (float)$row['cost']; $total += (float)$row['revenue']; $row['profit'] = reportMoney($profit); $row['revenue'] = reportMoney($row['revenue']); $row['cost'] = reportMoney($row['cost']); } unset($row);
$summary = [['label' => 'Revenue', 'value' => reportMoney($total)], ['label' => 'Products', 'value' => number_format(count($rows))], ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global']];
reportRenderPage($pageTitle, ['name' => 'Product', 'sku' => 'SKU', 'units' => 'Units', 'revenue' => 'Revenue', 'cost' => 'Cost', 'profit' => 'Profit'], $rows, $summary, ['revenue_desc' => 'Revenue high to low', 'units_desc' => 'Units high to low']);
