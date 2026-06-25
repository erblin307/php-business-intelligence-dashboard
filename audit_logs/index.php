<?php
declare(strict_types=1);

$pageTitle = 'Audit Logs';

require_once __DIR__ . '/../includes/permissions.php';
requireRole('admin');

$pdo = require __DIR__ . '/../config/database.php';
$columns = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
$columnMap = array_fill_keys(array_map('strval', $columns), true);
$tableColumn = isset($columnMap['table_name']) ? 'table_name' : 'entity_type';
$recordColumn = isset($columnMap['record_id']) ? 'record_id' : 'entity_id';
$page = intInput($_GET['page'] ?? 1, 1, 1);
$perPage = 15;
$offset = ($page - 1) * $perPage;
$filters = [
    'user_id' => intInput($_GET['user_id'] ?? 0),
    'action' => cleanInput($_GET['action'] ?? '', 120),
    'table_name' => cleanInput($_GET['table_name'] ?? '', 80),
    'date_from' => cleanInput($_GET['date_from'] ?? '', 10),
    'date_to' => cleanInput($_GET['date_to'] ?? '', 10),
];
$where = [];
$params = [];

if ($filters['user_id'] > 0) {
    $where[] = 'audit_logs.user_id = :user_id';
    $params['user_id'] = $filters['user_id'];
}

if ($filters['action'] !== '') {
    $where[] = 'audit_logs.action = :action';
    $params['action'] = $filters['action'];
}

if ($filters['table_name'] !== '') {
    $where[] = "audit_logs.{$tableColumn} = :table_name";
    $params['table_name'] = $filters['table_name'];
}

if ($filters['date_from'] !== '' && isValidDate($filters['date_from'])) {
    $where[] = 'DATE(audit_logs.created_at) >= :date_from';
    $params['date_from'] = $filters['date_from'];
}

if ($filters['date_to'] !== '' && isValidDate($filters['date_to'])) {
    $where[] = 'DATE(audit_logs.created_at) <= :date_to';
    $params['date_to'] = $filters['date_to'];
}

$whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
$countStatement = $pdo->prepare("SELECT COUNT(*) FROM audit_logs {$whereSql}");
$countStatement->execute($params);
$totalRows = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT audit_logs.id,
               audit_logs.user_id,
               audit_logs.action,
               audit_logs.{$tableColumn} AS table_name,
               audit_logs.{$recordColumn} AS record_id,
               audit_logs.ip_address,
               audit_logs.created_at,
               users.name AS user_name,
               users.email AS user_email
        FROM audit_logs
        LEFT JOIN users ON users.id = audit_logs.user_id
        {$whereSql}
        ORDER BY audit_logs.created_at DESC, audit_logs.id DESC
        LIMIT {$perPage} OFFSET {$offset}";
$statement = $pdo->prepare($sql);
$statement->execute($params);
$logs = $statement->fetchAll();

$users = $pdo->query('SELECT id, name, email FROM users ORDER BY name ASC')->fetchAll();
$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
$tables = $pdo->query("SELECT DISTINCT {$tableColumn} FROM audit_logs ORDER BY {$tableColumn} ASC")->fetchAll(PDO::FETCH_COLUMN);

$queryWithoutPage = $_GET;
unset($queryWithoutPage['page']);

function auditLogsPageUrl(int $page, array $query): string
{
    $query['page'] = $page;

    foreach ($query as $key => $value) {
        if (is_array($value) || is_object($value) || $value === null || $value === '') {
            unset($query[$key]);
        }
    }

    return '?' . http_build_query($query);
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>Audit Logs</h2>
            <p>Review security and business activity across the dashboard.</p>
        </div>
    </section>

    <section class="filter-bar" aria-label="Audit log filters">
        <form method="get" action="">
            <div>
                <label for="user_id">User</label>
                <select id="user_id" name="user_id">
                    <option value="">All users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= e((string) $user['id']) ?>" <?= $filters['user_id'] === (int) $user['id'] ? 'selected' : '' ?>>
                            <?= e($user['name']) ?> (<?= e($user['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="action">Action</label>
                <select id="action" name="action">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?= e((string) $action) ?>" <?= $filters['action'] === (string) $action ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', (string) $action))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="table_name">Table</label>
                <select id="table_name" name="table_name">
                    <option value="">All tables</option>
                    <?php foreach ($tables as $table): ?>
                        <option value="<?= e((string) $table) ?>" <?= $filters['table_name'] === (string) $table ? 'selected' : '' ?>>
                            <?= e((string) $table) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="date_from">From</label>
                <input id="date_from" type="date" name="date_from" value="<?= e($filters['date_from']) ?>">
            </div>
            <div>
                <label for="date_to">To</label>
                <input id="date_to" type="date" name="date_to" value="<?= e($filters['date_to']) ?>">
            </div>
            <button class="filter-bar__button" type="submit">Filter</button>
            <a class="button-link button-link--secondary" href="<?= e(base_url('audit_logs/index.php')) ?>">Reset</a>
        </form>
    </section>

    <section class="data-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Table</th>
                        <th>Record</th>
                        <th>IP address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($logs === []): ?>
                        <tr>
                            <td colspan="6" class="empty-state">No audit logs match these filters.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= e(date('M j, Y g:i A', strtotime((string) $log['created_at']))) ?></td>
                            <td>
                                <?= e($log['user_name'] ?: 'System') ?><br>
                                <small><?= e($log['user_email'] ?? '') ?></small>
                            </td>
                            <td><span class="status-badge status-badge--active"><?= e(ucwords(str_replace('_', ' ', (string) $log['action']))) ?></span></td>
                            <td><?= e($log['table_name']) ?></td>
                            <td><?= e($log['record_id'] ?? '-') ?></td>
                            <td><?= e($log['ip_address'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Audit log pagination">
                <?php if ($page > 1): ?>
                    <a href="<?= e(auditLogsPageUrl($page - 1, $queryWithoutPage)) ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= e(auditLogsPageUrl($page + 1, $queryWithoutPage)) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
