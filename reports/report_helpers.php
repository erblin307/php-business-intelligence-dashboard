<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';

const REPORT_PAGE_SIZE = 15;

function reportMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function reportInput(): array
{
    $dateFrom = cleanInput($_GET['date_from'] ?? date('Y-m-01'), 10);
    $dateTo = cleanInput($_GET['date_to'] ?? date('Y-m-d'), 10);

    return [
        'date_from' => isValidDate($dateFrom) ? $dateFrom : date('Y-m-01'),
        'date_to' => isValidDate($dateTo) ? $dateTo : date('Y-m-d'),
        'search' => cleanInput($_GET['search'] ?? '', 120),
        'sort' => cleanInput($_GET['sort'] ?? '', 40),
        'page' => intInput($_GET['page'] ?? 1, 1, 1),
    ];
}

function reportQuery(array $overrides = []): string
{
    $query = array_merge($_GET, $overrides);

    foreach ($query as $key => $value) {
        if (is_array($value) || is_object($value) || $value === null || $value === '') {
            unset($query[$key]);
        }
    }

    return http_build_query($query);
}

function reportSalesScope(string $alias = 'orders'): string
{
    return isSalesAgent() ? " AND {$alias}.user_id = :current_user_id" : '';
}

function reportScopeParams(): array
{
    $user = current_user();

    return isSalesAgent() ? ['current_user_id' => (int) ($user['id'] ?? 0)] : [];
}

function reportFetch(PDO $pdo, string $sql, array $params): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function reportScalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchColumn();
}

function reportPaginate(array $rows, int $page): array
{
    $totalRows = count($rows);
    $totalPages = max(1, (int) ceil($totalRows / REPORT_PAGE_SIZE));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * REPORT_PAGE_SIZE;

    return [
        'rows' => array_slice($rows, $offset, REPORT_PAGE_SIZE),
        'page' => $page,
        'total_pages' => $totalPages,
        'total_rows' => $totalRows,
    ];
}

function reportSort(array $rows, string $sort, array $allowed): array
{
    if (!isset($allowed[$sort])) {
        return $rows;
    }

    [$key, $direction] = $allowed[$sort];

    usort($rows, static function (array $a, array $b) use ($key, $direction): int {
        $left = $a[$key] ?? null;
        $right = $b[$key] ?? null;
        $comparison = is_numeric($left) && is_numeric($right)
            ? ((float) $left <=> (float) $right)
            : strcmp((string) $left, (string) $right);

        return $direction === 'desc' ? -$comparison : $comparison;
    });

    return $rows;
}

function reportRenderFilters(array $filters, array $sortOptions, string $title): void
{
    ?>
    <section class="module-toolbar print-hidden">
        <div>
            <h2><?= e($title) ?></h2>
            <p>Filter, print, or export this report.</p>
        </div>
        <div class="toolbar-actions">
            <button type="button" class="button-link button-link--secondary" onclick="window.print()">Print</button>
            <a class="button-link" href="<?= e(base_url('reports/export_csv.php?' . reportQuery(['report' => basename($_SERVER['SCRIPT_NAME'], '.php')]))) ?>">Export CSV</a>
        </div>
    </section>
    <form class="filter-bar print-hidden" method="get" action="">
        <div>
            <label for="date_from">From</label>
            <input id="date_from" type="date" name="date_from" value="<?= e($filters['date_from']) ?>">
        </div>
        <div>
            <label for="date_to">To</label>
            <input id="date_to" type="date" name="date_to" value="<?= e($filters['date_to']) ?>">
        </div>
        <div>
            <label for="search">Search</label>
            <input id="search" type="search" name="search" value="<?= e($filters['search']) ?>" placeholder="Search report">
        </div>
        <div>
            <label for="sort">Sort</label>
            <select id="sort" name="sort">
                <option value="">Default</option>
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="filter-bar__button" type="submit">Apply</button>
    </form>
    <?php
}

function reportRenderSummary(array $summary): void
{
    ?>
    <section class="kpi-grid">
        <?php foreach ($summary as $card): ?>
            <article class="kpi-card">
                <span><?= e($card['label']) ?></span>
                <strong><?= e($card['value']) ?></strong>
                <small class="metric-trend metric-trend--<?= e($card['tone'] ?? 'positive') ?>"><?= e($card['note'] ?? 'Total') ?></small>
            </article>
        <?php endforeach; ?>
    </section>
    <?php
}

function reportRenderTable(array $columns, array $rows, array $pagination): void
{
    ?>
    <section class="data-card">
        <?php if ($rows === []): ?>
            <div class="empty-state"><h3>No report data</h3><p>Try changing the date range or search terms.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><?php foreach ($columns as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><?php foreach (array_keys($columns) as $key): ?><td><?= e($row[$key] ?? '') ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <nav class="pagination print-hidden">
                <?php if ($pagination['page'] > 1): ?><a href="?<?= e(reportQuery(['page' => $pagination['page'] - 1])) ?>">Previous</a><?php endif; ?>
                <span>Page <?= e((string) $pagination['page']) ?> of <?= e((string) $pagination['total_pages']) ?></span>
                <?php if ($pagination['page'] < $pagination['total_pages']): ?><a href="?<?= e(reportQuery(['page' => $pagination['page'] + 1])) ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
    <?php
}

function reportRenderPage(string $title, array $columns, array $rows, array $summary, array $sortOptions): void
{
    $filters = reportInput();
    $pagination = reportPaginate($rows, $filters['page']);

    require __DIR__ . '/../includes/header.php';
    require __DIR__ . '/../includes/sidebar.php';
    require __DIR__ . '/../includes/topbar.php';
    ?>
    <main class="content">
        <?php reportRenderFilters($filters, $sortOptions, $title); ?>
        <?php reportRenderSummary($summary); ?>
        <?php reportRenderTable($columns, $pagination['rows'], $pagination); ?>
    <?php require __DIR__ . '/../includes/footer.php'; ?>
    <?php
}
