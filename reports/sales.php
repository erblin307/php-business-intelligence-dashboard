<?php
declare(strict_types=1);

$pageTitle = 'Sales Report';
require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$pdo = require __DIR__ . '/../config/database.php';
$filters = reportInput();
$group = cleanInput($_GET['group'] ?? 'daily', 20);

if (!in_array($group, ['daily', 'monthly', 'agent'], true)) {
    $group = 'daily';
}

$groupSql = $group === 'monthly' ? "DATE_FORMAT(orders.order_date, '%Y-%m')" : ($group === 'agent' ? 'COALESCE(users.name, "Unassigned")' : 'DATE(orders.order_date)');
$label = $group === 'monthly' ? 'Month' : ($group === 'agent' ? 'Sales Agent' : 'Day');
$where = "orders.order_date BETWEEN :date_from AND :date_to AND orders.status <> :cancelled" . reportSalesScope();
$params = ['date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'cancelled' => 'cancelled'] + reportScopeParams();
if ($filters['search'] !== '') {
    $where .= ' AND (orders.order_number LIKE :search OR customers.company_name LIKE :search)';
    $params['search'] = '%' . $filters['search'] . '%';
}
$rows = reportFetch($pdo, "SELECT {$groupSql} AS label, COUNT(*) AS orders_count, COALESCE(SUM(orders.grand_total),0) AS total_sales, COALESCE(AVG(orders.grand_total),0) AS average_order
    FROM orders INNER JOIN customers ON customers.id = orders.customer_id LEFT JOIN users ON users.id = orders.user_id
    WHERE {$where} GROUP BY label ORDER BY label DESC", $params);
$rows = reportSort($rows, $filters['sort'], ['sales_desc' => ['total_sales', 'desc'], 'orders_desc' => ['orders_count', 'desc']]);
foreach ($rows as &$row) {
    $row['total_sales'] = reportMoney($row['total_sales']);
    $row['average_order'] = reportMoney($row['average_order']);
}
unset($row);
$totalSales = reportScalar($pdo, "SELECT COALESCE(SUM(orders.grand_total),0) FROM orders INNER JOIN customers ON customers.id = orders.customer_id WHERE {$where}", $params);
$summary = [
    ['label' => 'Total Sales', 'value' => reportMoney($totalSales)],
    ['label' => 'Rows', 'value' => number_format(count($rows)), 'note' => $label],
    ['label' => 'Scope', 'value' => isSalesAgent() ? 'Own Data' : 'Global', 'note' => 'Access'],
];
reportRenderPage($pageTitle, ['label' => $label, 'orders_count' => 'Orders', 'total_sales' => 'Sales', 'average_order' => 'Avg Order'], $rows, $summary, ['sales_desc' => 'Sales high to low', 'orders_desc' => 'Orders high to low']);
