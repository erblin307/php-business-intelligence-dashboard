<?php
declare(strict_types=1);

$pageTitle = 'Users';

require_once __DIR__ . '/../includes/permissions.php';
require_permission('users.manage');

$pdo = require __DIR__ . '/../config/database.php';
$search = cleanInput($_GET['search'] ?? '', 120);
$role = cleanInput($_GET['role'] ?? '', 40);
$status = cleanInput($_GET['status'] ?? '', 30);
$roles = $pdo->query('SELECT name, slug FROM roles ORDER BY name ASC')->fetchAll();
$roleSlugs = array_map(static fn (array $roleRow): string => (string) $roleRow['slug'], $roles);
$statuses = ['active', 'inactive', 'suspended'];
$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = '(users.name LIKE :search_name OR users.email LIKE :search_email)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_email'] = '%' . $search . '%';
}

if ($role !== '' && in_array($role, $roleSlugs, true)) {
    $where[] = 'roles.slug = :role';
    $params['role'] = $role;
}

if ($status !== '' && in_array($status, $statuses, true)) {
    $where[] = 'users.status = :status';
    $params['status'] = $status;
}

$whereSql = implode(' AND ', $where);
$statement = $pdo->prepare(
    "SELECT users.id, users.name, users.email, users.status, users.last_login_at, users.created_at, roles.name AS role_name, roles.slug AS role_slug
     FROM users
     INNER JOIN roles ON roles.id = users.role_id
     WHERE {$whereSql}
     ORDER BY users.created_at DESC, users.id DESC"
);
$statement->execute($params);
$users = $statement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>User Management</h2>
            <p>Review dashboard user accounts and access roles.</p>
        </div>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Search</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Name or email">
        </div>
        <div>
            <label for="role">Role</label>
            <select id="role" name="role">
                <option value="">All roles</option>
                <?php foreach ($roles as $roleOption): ?>
                    <option value="<?= e($roleOption['slug']) ?>" <?= $role === $roleOption['slug'] ? 'selected' : '' ?>><?= e($roleOption['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $statusOption): ?>
                    <option value="<?= e($statusOption) ?>" <?= $status === $statusOption ? 'selected' : '' ?>><?= e(ucfirst($statusOption)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Users</h2>
                <p><?= e((string) count($users)) ?> user<?= count($users) === 1 ? '' : 's' ?> found</p>
            </div>
        </div>

        <?php if ($users === []): ?>
            <div class="empty-state"><h3>No users found</h3><p>Try adjusting the filters.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th>Created</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><strong><?= e($user['name']) ?></strong></td>
                            <td><?= e($user['email']) ?></td>
                            <td><?= e($user['role_name']) ?></td>
                            <td><span class="status-badge status-badge--<?= e($user['status']) ?>"><?= e(ucfirst($user['status'])) ?></span></td>
                            <td><?= e($user['last_login_at'] ? date('M j, Y g:i A', strtotime((string) $user['last_login_at'])) : '-') ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $user['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
