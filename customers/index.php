<?php
declare(strict_types=1);

$pageTitle = 'Customers';

require_once __DIR__ . '/customer_helpers.php';
require_permission('customers');

$pdo = require __DIR__ . '/../config/database.php';
$flash = customerPullFlash();
$search = cleanInput($_GET['search'] ?? '', 120);
$status = strtolower(cleanInput($_GET['status'] ?? '', 30));
$sort = strtolower(cleanInput($_GET['sort'] ?? 'newest', 20));
$page = intInput($_GET['page'] ?? 1, 1, 1);
$perPage = CUSTOMER_PER_PAGE;
$offset = ($page - 1) * $perPage;
$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = '(customers.company_name LIKE :search_company OR customers.contact_name LIKE :search_contact OR customers.email LIKE :search_email OR customers.phone LIKE :search_phone)';
    $likeSearch = '%' . $search . '%';
    $params['search_company'] = $likeSearch;
    $params['search_contact'] = $likeSearch;
    $params['search_email'] = $likeSearch;
    $params['search_phone'] = $likeSearch;
}

if ($status !== '' && in_array($status, CUSTOMER_STATUSES, true)) {
    $where[] = 'customers.status = :status';
    $params['status'] = $status;
}

if (isSalesAgent()) {
    $where[] = 'customers.account_owner_id = :current_user_id';
    $params['current_user_id'] = customerCurrentUserId();
}

$orderBy = $sort === 'oldest' ? 'customers.created_at ASC' : 'customers.created_at DESC';
$whereSql = implode(' AND ', $where);

$countStatement = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE {$whereSql}");
$countStatement->execute($params);
$totalCustomers = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalCustomers / $perPage));

if ($page > $totalPages) {
    customerRedirect('index.php?' . customerQuery(['page' => $totalPages]));
}

$listSql = "SELECT customers.*, users.name AS account_owner_name,
                   (SELECT COUNT(*) FROM orders WHERE orders.customer_id = customers.id) AS order_count,
                   (SELECT COALESCE(SUM(orders.grand_total), 0) FROM orders WHERE orders.customer_id = customers.id) AS order_total
            FROM customers
            LEFT JOIN users ON users.id = customers.account_owner_id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT :limit OFFSET :offset";
$listStatement = $pdo->prepare($listSql);

foreach ($params as $key => $value) {
    $listStatement->bindValue(':' . $key, $value);
}

$listStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStatement->execute();
$customers = $listStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <?php if ($flash): ?>
        <div class="alert alert--<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="module-toolbar">
        <div>
            <h2>Customer Management</h2>
            <p>Search, filter, and manage customer accounts.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('customers/create.php')) ?>">Add customer</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Search</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Company, contact, email, phone">
        </div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (CUSTOMER_STATUSES as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="sort">Created date</label>
            <select id="sort" name="sort">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
                <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
            </select>
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Customers</h2>
                <p><?= e((string) $totalCustomers) ?> record<?= $totalCustomers === 1 ? '' : 's' ?> found</p>
            </div>
        </div>

        <?php if ($customers === []): ?>
            <div class="empty-state">
                <h3>No customers found</h3>
                <p>Try a different search or add a new customer.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Company</th>
                        <th>Contact</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Orders</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($customers as $customer): ?>
                        <tr>
                            <td><strong><?= e($customer['company_name']) ?></strong></td>
                            <td><?= e($customer['contact_name']) ?></td>
                            <td><?= e($customer['email']) ?></td>
                            <td><?= e($customer['phone'] ?: '-') ?></td>
                            <td><span class="status-badge status-badge--<?= e(customerStatusClass($customer['status'])) ?>"><?= e(ucfirst($customer['status'])) ?></span></td>
                            <td><?= e((string) $customer['order_count']) ?></td>
                            <td><?= e(date('M j, Y', strtotime((string) $customer['created_at']))) ?></td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('customers/view.php?id=' . (int) $customer['id'])) ?>">View</a>
                                    <a href="<?= e(base_url('customers/edit.php?id=' . (int) $customer['id'])) ?>">Edit</a>
                                    <?php if (canDelete()): ?>
                                        <form method="post" action="<?= e(base_url('customers/delete.php')) ?>" onsubmit="return confirm('Delete this customer?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="id" value="<?= e((string) $customer['id']) ?>">
                                            <button class="link-button danger-link" type="submit">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <nav class="pagination" aria-label="Customer pages">
                <?php if ($page > 1): ?>
                    <a href="?<?= e(customerQuery(['page' => $page - 1])) ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="?<?= e(customerQuery(['page' => $page + 1])) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
