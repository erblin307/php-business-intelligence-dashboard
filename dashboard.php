<?php
declare(strict_types=1);

$pageTitle = 'Dashboard';

require_once __DIR__ . '/includes/permissions.php';
requireLogin();
require_permission('dashboard');

$currency = settingCurrency();
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$today = date('Y-m-d');
$dashboardError = '';
$metrics = [
    'total_revenue' => 0.0,
    'current_month_revenue' => 0.0,
    'total_expenses' => 0.0,
    'product_cost' => 0.0,
    'net_profit' => 0.0,
    'total_customers' => 0,
    'new_customers_this_month' => 0,
    'total_orders' => 0,
    'average_order_value' => 0.0,
    'paid_invoices' => 0,
    'pending_invoices' => 0,
    'overdue_invoices' => 0,
    'low_stock_products' => 0,
];

function dashboardScalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchColumn();
}

function dashboardRows(PDO $pdo, string $sql, array $params = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function moneyValue(float|int $amount, string $currency): string
{
    return formatCurrency($amount, $currency);
}

$chartData = [
    'monthlyRevenue' => ['labels' => [], 'values' => []],
    'monthlyProfit' => ['labels' => [], 'values' => []],
    'salesByCategory' => ['labels' => [], 'values' => []],
    'topCustomers' => ['labels' => [], 'values' => []],
    'invoiceStatus' => ['labels' => [], 'values' => []],
    'expenseByCategory' => ['labels' => [], 'values' => []],
    'salesAgentPerformance' => ['labels' => [], 'values' => []],
];

try {
    $pdo = require __DIR__ . '/config/database.php';
    $chartUserId = (int) (current_user()['id'] ?? 0);
    $chartScope = isSalesAgent() ? ' AND orders.user_id = :chart_user_id' : '';
    $chartScopeParams = isSalesAgent() ? ['chart_user_id' => (int) (current_user()['id'] ?? 0)] : [];
    $expenseChartScope = isSalesAgent() ? ' AND expenses.user_id = :expense_chart_user_id' : '';
    $expenseChartParams = isSalesAgent() ? ['expense_chart_user_id' => $chartUserId] : [];
    $revenueInvoiceScope = isSalesAgent() ? ' AND orders.user_id = :revenue_invoice_user_id' : '';
    $revenueOrderScope = isSalesAgent() ? ' AND orders.user_id = :revenue_order_user_id' : '';
    $profitMonthOrderScope = isSalesAgent() ? ' AND orders.user_id = :profit_month_user_id' : '';
    $profitMonthExpenseScope = isSalesAgent() ? ' AND expenses.user_id = :profit_month_expense_user_id' : '';
    $profitRevenueScope = isSalesAgent() ? ' AND orders.user_id = :profit_revenue_user_id' : '';
    $profitCostScope = isSalesAgent() ? ' AND orders.user_id = :profit_cost_user_id' : '';
    $profitExpenseScope = isSalesAgent() ? ' AND expenses.user_id = :profit_expense_user_id' : '';

    $revenueSql = "
        SELECT COALESCE(SUM(revenue), 0)
        FROM (
            SELECT invoices.total AS revenue
            FROM invoices
            WHERE invoices.status = :paid_invoice_status
            UNION ALL
            SELECT orders.grand_total AS revenue
            FROM orders
            WHERE orders.status IN (:fulfilled_order_status, :completed_order_status)
              AND NOT EXISTS (
                  SELECT 1
                  FROM invoices
                  WHERE invoices.order_id = orders.id
                    AND invoices.status = :paid_invoice_status_for_orders
              )
        ) AS revenue_sources
    ";

    $monthlyRevenueSql = "
        SELECT COALESCE(SUM(revenue), 0)
        FROM (
            SELECT invoices.total AS revenue
            FROM invoices
            WHERE invoices.status = :paid_invoice_status
              AND invoices.invoice_date BETWEEN :month_start_invoice AND :month_end_invoice
            UNION ALL
            SELECT orders.grand_total AS revenue
            FROM orders
            WHERE orders.status IN (:fulfilled_order_status, :completed_order_status)
              AND orders.order_date BETWEEN :month_start_order AND :month_end_order
              AND NOT EXISTS (
                  SELECT 1
                  FROM invoices
                  WHERE invoices.order_id = orders.id
                    AND invoices.status = :paid_invoice_status_for_orders
              )
        ) AS revenue_sources
    ";

    $productCostSql = "
        SELECT COALESCE(SUM(order_items.quantity * products.cost_price), 0)
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE EXISTS (
            SELECT 1
            FROM invoices
            WHERE invoices.order_id = orders.id
              AND invoices.status = :paid_invoice_status
        )
        OR (
            orders.status IN (:fulfilled_order_status, :completed_order_status)
            AND NOT EXISTS (
                SELECT 1
                FROM invoices
                WHERE invoices.order_id = orders.id
                  AND invoices.status = :paid_invoice_status_for_orders
            )
        )
    ";

    $metrics['total_revenue'] = (float) dashboardScalar($pdo, $revenueSql, [
        'paid_invoice_status' => 'paid',
        'fulfilled_order_status' => 'fulfilled',
        'completed_order_status' => 'completed',
        'paid_invoice_status_for_orders' => 'paid',
    ]);
    $metrics['current_month_revenue'] = (float) dashboardScalar($pdo, $monthlyRevenueSql, [
        'paid_invoice_status' => 'paid',
        'month_start_invoice' => $monthStart,
        'month_end_invoice' => $monthEnd,
        'fulfilled_order_status' => 'fulfilled',
        'completed_order_status' => 'completed',
        'month_start_order' => $monthStart,
        'month_end_order' => $monthEnd,
        'paid_invoice_status_for_orders' => 'paid',
    ]);
    $metrics['total_expenses'] = (float) dashboardScalar(
        $pdo,
        "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status IN (:approved_status, :paid_status)",
        ['approved_status' => 'approved', 'paid_status' => 'paid']
    );
    $metrics['product_cost'] = (float) dashboardScalar($pdo, $productCostSql, [
        'paid_invoice_status' => 'paid',
        'fulfilled_order_status' => 'fulfilled',
        'completed_order_status' => 'completed',
        'paid_invoice_status_for_orders' => 'paid',
    ]);
    $metrics['net_profit'] = $metrics['total_revenue'] - $metrics['product_cost'] - $metrics['total_expenses'];
    $metrics['total_customers'] = (int) dashboardScalar($pdo, "SELECT COUNT(*) FROM customers");
    $metrics['new_customers_this_month'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*) FROM customers WHERE DATE(created_at) BETWEEN :month_start AND :month_end",
        ['month_start' => $monthStart, 'month_end' => $monthEnd]
    );
    $metrics['total_orders'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*) FROM orders WHERE status <> :cancelled_status",
        ['cancelled_status' => 'cancelled']
    );
    $metrics['average_order_value'] = (float) dashboardScalar(
        $pdo,
        "SELECT COALESCE(AVG(grand_total), 0) FROM orders WHERE status <> :cancelled_status",
        ['cancelled_status' => 'cancelled']
    );
    $metrics['paid_invoices'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*) FROM invoices WHERE status = :paid_status",
        ['paid_status' => 'paid']
    );
    $metrics['pending_invoices'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*)
         FROM invoices
         WHERE status IN (:unpaid_status, :partial_status)
           AND due_date >= :today",
        [
            'unpaid_status' => 'unpaid',
            'partial_status' => 'partially_paid',
            'today' => $today,
        ]
    );
    $metrics['overdue_invoices'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*)
         FROM invoices
         WHERE due_date < :today
           AND status <> :paid_status",
        ['today' => $today, 'paid_status' => 'paid']
    );
    $metrics['low_stock_products'] = (int) dashboardScalar(
        $pdo,
        "SELECT COUNT(*)
         FROM products
         WHERE status = :active_status
           AND stock_quantity <= reorder_level",
        ['active_status' => 'active']
    );

    $revenueRows = dashboardRows(
        $pdo,
        "SELECT DATE_FORMAT(month_date, '%b %Y') AS label, SUM(revenue) AS value
         FROM (
             SELECT invoices.invoice_date AS month_date, invoices.total AS revenue
             FROM invoices
             INNER JOIN orders ON orders.id = invoices.order_id
             WHERE invoices.status = :paid_invoice_status {$revenueInvoiceScope}
             UNION ALL
             SELECT orders.order_date AS month_date, orders.grand_total AS revenue
             FROM orders
             WHERE orders.status IN (:fulfilled_order_status, :completed_order_status)
               {$revenueOrderScope}
               AND NOT EXISTS (
                   SELECT 1
                   FROM invoices
                   WHERE invoices.order_id = orders.id
                     AND invoices.status = :paid_invoice_status_for_orders
               )
         ) AS revenue_sources
         GROUP BY DATE_FORMAT(month_date, '%Y-%m'), DATE_FORMAT(month_date, '%b %Y')
         ORDER BY DATE_FORMAT(month_date, '%Y-%m') ASC
         LIMIT 12",
        [
            'paid_invoice_status' => 'paid',
            'fulfilled_order_status' => 'fulfilled',
            'completed_order_status' => 'completed',
            'paid_invoice_status_for_orders' => 'paid',
        ] + (isSalesAgent() ? ['revenue_invoice_user_id' => $chartUserId, 'revenue_order_user_id' => $chartUserId] : [])
    );

    $profitRows = dashboardRows(
        $pdo,
        "SELECT months.month_key, months.label,
                COALESCE(revenue.total_revenue, 0) - COALESCE(costs.product_cost, 0) - COALESCE(expenses.total_expenses, 0) AS value
         FROM (
             SELECT DATE_FORMAT(order_date, '%Y-%m') AS month_key, DATE_FORMAT(order_date, '%b %Y') AS label
             FROM orders
             WHERE status <> :cancelled_status {$profitMonthOrderScope}
             UNION
             SELECT DATE_FORMAT(expense_date, '%Y-%m') AS month_key, DATE_FORMAT(expense_date, '%b %Y') AS label
             FROM expenses
             WHERE 1 = 1 {$profitMonthExpenseScope}
         ) AS months
         LEFT JOIN (
             SELECT DATE_FORMAT(orders.order_date, '%Y-%m') AS month_key, COALESCE(SUM(orders.grand_total), 0) AS total_revenue
             FROM orders
             WHERE orders.status IN (:fulfilled_order_status, :completed_order_status) {$profitRevenueScope}
             GROUP BY DATE_FORMAT(orders.order_date, '%Y-%m')
         ) AS revenue ON revenue.month_key = months.month_key
         LEFT JOIN (
             SELECT DATE_FORMAT(orders.order_date, '%Y-%m') AS month_key, COALESCE(SUM(order_items.quantity * products.cost_price), 0) AS product_cost
             FROM order_items
             INNER JOIN products ON products.id = order_items.product_id
             INNER JOIN orders ON orders.id = order_items.order_id
             WHERE orders.status IN (:cost_fulfilled_status, :cost_completed_status) {$profitCostScope}
             GROUP BY DATE_FORMAT(orders.order_date, '%Y-%m')
         ) AS costs ON costs.month_key = months.month_key
         LEFT JOIN (
             SELECT DATE_FORMAT(expense_date, '%Y-%m') AS month_key, COALESCE(SUM(amount), 0) AS total_expenses
             FROM expenses
             WHERE status IN (:approved_expense_status, :paid_expense_status) {$profitExpenseScope}
             GROUP BY DATE_FORMAT(expense_date, '%Y-%m')
         ) AS expenses ON expenses.month_key = months.month_key
         ORDER BY months.month_key ASC
         LIMIT 12",
        [
            'cancelled_status' => 'cancelled',
            'fulfilled_order_status' => 'fulfilled',
            'completed_order_status' => 'completed',
            'cost_fulfilled_status' => 'fulfilled',
            'cost_completed_status' => 'completed',
            'approved_expense_status' => 'approved',
            'paid_expense_status' => 'paid',
        ] + (isSalesAgent() ? [
            'profit_month_user_id' => $chartUserId,
            'profit_revenue_user_id' => $chartUserId,
            'profit_cost_user_id' => $chartUserId,
            'profit_month_expense_user_id' => $chartUserId,
            'profit_expense_user_id' => $chartUserId,
        ] : [])
    );

    $categoryRows = dashboardRows(
        $pdo,
        "SELECT categories.name AS label, COALESCE(SUM(order_items.line_total), 0) AS value
         FROM order_items
         INNER JOIN products ON products.id = order_items.product_id
         INNER JOIN categories ON categories.id = products.category_id
         INNER JOIN orders ON orders.id = order_items.order_id
         WHERE orders.status <> :cancelled_status {$chartScope}
         GROUP BY categories.id, categories.name
         ORDER BY value DESC",
        ['cancelled_status' => 'cancelled'] + $chartScopeParams
    );

    $customerRows = dashboardRows(
        $pdo,
        "SELECT customers.company_name AS label, COALESCE(SUM(orders.grand_total), 0) AS value
         FROM orders
         INNER JOIN customers ON customers.id = orders.customer_id
         WHERE orders.status <> :cancelled_status {$chartScope}
         GROUP BY customers.id, customers.company_name
         ORDER BY value DESC
         LIMIT 5",
        ['cancelled_status' => 'cancelled'] + $chartScopeParams
    );

    $invoiceRows = dashboardRows(
        $pdo,
        "SELECT invoices.status AS label, COUNT(*) AS value
         FROM invoices
         INNER JOIN orders ON orders.id = invoices.order_id
         WHERE 1 = 1 {$chartScope}
         GROUP BY invoices.status
         ORDER BY value DESC",
        $chartScopeParams
    );

    $expenseRows = dashboardRows(
        $pdo,
        "SELECT expense_categories.name AS label, COALESCE(SUM(expenses.amount), 0) AS value
         FROM expenses
         INNER JOIN expense_categories ON expense_categories.id = expenses.expense_category_id
         WHERE expenses.status IN (:approved_status, :paid_status) {$expenseChartScope}
         GROUP BY expense_categories.id, expense_categories.name
         ORDER BY value DESC",
        ['approved_status' => 'approved', 'paid_status' => 'paid'] + $expenseChartParams
    );

    $agentRows = dashboardRows(
        $pdo,
        "SELECT COALESCE(users.name, 'Unassigned') AS label, COALESCE(SUM(orders.grand_total), 0) AS value
         FROM orders
         LEFT JOIN users ON users.id = orders.user_id
         WHERE orders.status <> :cancelled_status {$chartScope}
         GROUP BY users.id, users.name
         ORDER BY value DESC",
        ['cancelled_status' => 'cancelled'] + $chartScopeParams
    );

    $chartData = [
        'monthlyRevenue' => [
            'labels' => array_column($revenueRows, 'label'),
            'values' => array_map('floatval', array_column($revenueRows, 'value')),
        ],
        'monthlyProfit' => [
            'labels' => array_column($profitRows, 'label'),
            'values' => array_map('floatval', array_column($profitRows, 'value')),
        ],
        'salesByCategory' => [
            'labels' => array_column($categoryRows, 'label'),
            'values' => array_map('floatval', array_column($categoryRows, 'value')),
        ],
        'topCustomers' => [
            'labels' => array_column($customerRows, 'label'),
            'values' => array_map('floatval', array_column($customerRows, 'value')),
        ],
        'invoiceStatus' => [
            'labels' => array_map(static fn (string $status): string => ucwords(str_replace('_', ' ', $status)), array_column($invoiceRows, 'label')),
            'values' => array_map('intval', array_column($invoiceRows, 'value')),
        ],
        'expenseByCategory' => [
            'labels' => array_column($expenseRows, 'label'),
            'values' => array_map('floatval', array_column($expenseRows, 'value')),
        ],
        'salesAgentPerformance' => [
            'labels' => array_column($agentRows, 'label'),
            'values' => array_map('floatval', array_column($agentRows, 'value')),
        ],
    ];
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    $dashboardError = 'Dashboard metrics are temporarily unavailable.';
}

$profitTone = $metrics['net_profit'] >= 0 ? 'positive' : 'danger';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/includes/topbar.php';

$kpiCards = [
    ['label' => 'Total Revenue', 'value' => moneyValue($metrics['total_revenue'], $currency), 'trend' => 'Paid invoices + completed orders', 'tone' => 'positive'],
    ['label' => 'Monthly Revenue', 'value' => moneyValue($metrics['current_month_revenue'], $currency), 'trend' => date('F Y'), 'tone' => 'positive'],
    ['label' => 'Net Profit', 'value' => moneyValue($metrics['net_profit'], $currency), 'trend' => 'After costs and expenses', 'tone' => $profitTone],
    ['label' => 'Total Customers', 'value' => number_format($metrics['total_customers']), 'trend' => number_format($metrics['new_customers_this_month']) . ' new this month', 'tone' => 'positive'],
    ['label' => 'Total Orders', 'value' => number_format($metrics['total_orders']), 'trend' => 'AOV ' . moneyValue($metrics['average_order_value'], $currency), 'tone' => 'positive'],
    ['label' => 'Paid Invoices', 'value' => number_format($metrics['paid_invoices']), 'trend' => 'Fully collected', 'tone' => 'positive'],
    ['label' => 'Pending Invoices', 'value' => number_format($metrics['pending_invoices']), 'trend' => 'Awaiting payment', 'tone' => 'warning'],
    ['label' => 'Overdue Invoices', 'value' => number_format($metrics['overdue_invoices']), 'trend' => 'Past due and unpaid', 'tone' => 'danger'],
    ['label' => 'Total Expenses', 'value' => moneyValue($metrics['total_expenses'], $currency), 'trend' => 'Approved and paid', 'tone' => 'warning'],
    ['label' => 'Low Stock Products', 'value' => number_format($metrics['low_stock_products']), 'trend' => 'At or below reorder level', 'tone' => 'danger'],
];

$recentInvoices = [
    ['invoice' => 'INV-2026-0001', 'customer' => 'Northstar Retail Group', 'amount' => '$4,962.60', 'status' => 'Paid'],
    ['invoice' => 'INV-2026-0003', 'customer' => 'Summit Health Partners', 'amount' => '$6,642.00', 'status' => 'Partial'],
    ['invoice' => 'INV-2026-0004', 'customer' => 'CedarWorks Manufacturing', 'amount' => '$3,556.44', 'status' => 'Sent'],
    ['invoice' => 'INV-2026-0005', 'customer' => 'BrightPath Consulting', 'amount' => '$3,022.92', 'status' => 'Draft'],
];

$topProducts = [
    ['product' => 'Business Insights Pro', 'sales' => '$6,986', 'stock' => 'Healthy'],
    ['product' => 'Executive Reporting Package', 'sales' => '$5,000', 'stock' => 'Healthy'],
    ['product' => 'Data Migration Service', 'sales' => '$3,200', 'stock' => 'Low'],
    ['product' => 'Managed Data Connector', 'sales' => '$2,850', 'stock' => 'Low'],
];
$chartJson = json_encode($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

if ($chartJson === false) {
    $chartJson = '{}';
}
?>
<main class="content">
    <?php if ($dashboardError !== ''): ?>
        <div class="alert alert--error"><?= e($dashboardError) ?></div>
    <?php endif; ?>

    <section class="filter-bar" aria-label="Dashboard filters">
        <div>
            <label for="date-range">Period</label>
            <select id="date-range" name="date_range">
                <option>Last 30 days</option>
                <option>This quarter</option>
                <option>This year</option>
            </select>
        </div>
        <div>
            <label for="segment">Segment</label>
            <select id="segment" name="segment">
                <option>All customers</option>
                <option>Enterprise</option>
                <option>Mid-market</option>
            </select>
        </div>
        <div>
            <label for="currency">Currency</label>
            <input id="currency" type="text" value="<?= e($currency) ?>" readonly>
        </div>
        <button class="filter-bar__button" type="button">Apply</button>
    </section>

    <section class="kpi-grid" aria-label="Key performance indicators">
        <?php foreach ($kpiCards as $card): ?>
            <article class="kpi-card">
                <span><?= e($card['label']) ?></span>
                <strong><?= e($card['value']) ?></strong>
                <small class="metric-trend metric-trend--<?= e($card['tone']) ?>"><?= e($card['trend']) ?></small>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="dashboard-grid" aria-label="Revenue and performance charts">
        <article class="chart-card chart-card--wide">
            <div class="card-heading">
                <div>
                    <h2>Monthly Revenue Trend</h2>
                    <p>Revenue by month</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="monthlyRevenueChart"></canvas></div>
        </article>

        <article class="chart-card chart-card--wide">
            <div class="card-heading">
                <div>
                    <h2>Monthly Profit Trend</h2>
                    <p>Revenue less costs and expenses</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="monthlyProfitChart"></canvas></div>
        </article>

        <article class="chart-card">
            <div class="card-heading">
                <div>
                    <h2>Sales by Product Category</h2>
                    <p>Revenue grouped by category</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="salesByCategoryChart"></canvas></div>
        </article>

        <article class="chart-card">
            <div class="card-heading">
                <div>
                    <h2>Top 5 Customers by Revenue</h2>
                    <p>Highest value customer accounts</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="topCustomersChart"></canvas></div>
        </article>

        <article class="chart-card">
            <div class="card-heading">
                <div>
                    <h2>Invoice Status Distribution</h2>
                    <p>Current invoice state mix</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="invoiceStatusChart"></canvas></div>
        </article>

        <article class="chart-card">
            <div class="card-heading">
                <div>
                    <h2>Expense by Category</h2>
                    <p>Approved and paid expenses</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="expenseByCategoryChart"></canvas></div>
        </article>

        <article class="chart-card chart-card--wide">
            <div class="card-heading">
                <div>
                    <h2>Sales Agent Performance</h2>
                    <p>Revenue by assigned sales agent</p>
                </div>
            </div>
            <div class="chart-container"><canvas id="salesAgentPerformanceChart"></canvas></div>
        </article>
    </section>

    <section class="table-grid" aria-label="Operational data">
        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Recent Invoices</h2>
                    <p>Latest billing activity</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentInvoices as $invoice): ?>
                        <tr>
                            <td><?= e($invoice['invoice']) ?></td>
                            <td><?= e($invoice['customer']) ?></td>
                            <td><?= e($invoice['amount']) ?></td>
                            <td><span class="status-badge status-badge--<?= e(strtolower($invoice['status'])) ?>"><?= e($invoice['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>

        <article class="data-card">
            <div class="card-heading">
                <div>
                    <h2>Top Products</h2>
                    <p>Sales and inventory signals</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Sales</th>
                        <th>Stock</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topProducts as $product): ?>
                        <tr>
                            <td><?= e($product['product']) ?></td>
                            <td><?= e($product['sales']) ?></td>
                            <td><span class="status-badge status-badge--<?= e(strtolower($product['stock'])) ?>"><?= e($product['stock']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
    <script>
        window.dashboardCurrency = <?= json_encode($currency, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        window.dashboardCharts = <?= $chartJson ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="<?= e(base_url('assets/js/charts.js')) ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
