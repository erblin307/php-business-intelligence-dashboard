<?php
declare(strict_types=1);

$pageTitle = 'Products';

require_once __DIR__ . '/product_helpers.php';
require_permission('products');

$pdo = require __DIR__ . '/../config/database.php';
$flash = productPullFlash();
$categories = productCategories($pdo);
$search = cleanInput($_GET['search'] ?? '', 120);
$categoryId = intInput($_GET['category_id'] ?? 0);
$status = strtolower(cleanInput($_GET['status'] ?? '', 30));
$page = intInput($_GET['page'] ?? 1, 1, 1);
$perPage = PRODUCT_PER_PAGE;
$offset = ($page - 1) * $perPage;
$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = '(products.name LIKE :search_name OR products.sku LIKE :search_sku OR products.description LIKE :search_description)';
    $likeSearch = '%' . $search . '%';
    $params['search_name'] = $likeSearch;
    $params['search_sku'] = $likeSearch;
    $params['search_description'] = $likeSearch;
}

if ($categoryId > 0) {
    $where[] = 'products.category_id = :category_id';
    $params['category_id'] = $categoryId;
}

if ($status !== '' && in_array($status, PRODUCT_STATUSES, true)) {
    $where[] = 'products.status = :status';
    $params['status'] = $status;
}

$whereSql = implode(' AND ', $where);
$countStatement = $pdo->prepare("SELECT COUNT(*) FROM products WHERE {$whereSql}");
$countStatement->execute($params);
$totalProducts = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalProducts / $perPage));

if ($page > $totalPages) {
    productRedirect('index.php?' . productQuery(['page' => $totalPages]));
}

$listSql = "SELECT products.*, categories.name AS category_name
            FROM products
            INNER JOIN categories ON categories.id = products.category_id
            WHERE {$whereSql}
            ORDER BY products.created_at DESC
            LIMIT :limit OFFSET :offset";
$statement = $pdo->prepare($listSql);

foreach ($params as $key => $value) {
    $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
$statement->execute();
$products = $statement->fetchAll();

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
            <h2>Product Management</h2>
            <p>Manage catalog pricing, stock, and profitability.</p>
        </div>
        <a class="button-link" href="<?= e(base_url('products/create.php')) ?>">Add product</a>
    </section>

    <form class="filter-bar" method="get" action="">
        <div>
            <label for="search">Search</label>
            <input id="search" type="search" name="search" value="<?= e($search) ?>" placeholder="Product, SKU, description">
        </div>
        <div>
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e((string) $category['id']) ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (PRODUCT_STATUSES as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="filter-bar__button" type="submit">Filter</button>
    </form>

    <section class="data-card">
        <div class="card-heading">
            <div>
                <h2>Products</h2>
                <p><?= e((string) $totalProducts) ?> product<?= $totalProducts === 1 ? '' : 's' ?> found</p>
            </div>
        </div>

        <?php if ($products === []): ?>
            <div class="empty-state">
                <h3>No products found</h3>
                <p>Try changing the filters or add a new product.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Category</th>
                        <th>SKU</th>
                        <th>Sale Price</th>
                        <th>Purchase Price</th>
                        <th>Stock</th>
                        <th>Margin</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($products as $product): ?>
                        <?php $lowStock = productIsLowStock($product); ?>
                        <tr>
                            <td><strong><?= e($product['name']) ?></strong></td>
                            <td><?= e($product['category_name']) ?></td>
                            <td><?= e($product['sku']) ?></td>
                            <td><?= e(productMoney($product['unit_price'])) ?></td>
                            <td><?= e(productMoney($product['cost_price'])) ?></td>
                            <td>
                                <?= e((string) $product['stock_quantity']) ?>
                                <?php if ($lowStock): ?>
                                    <span class="status-badge status-badge--danger">Low stock</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e(number_format(productProfitMargin($product), 1)) ?>%</td>
                            <td><span class="status-badge status-badge--<?= e(productStatusClass($product['status'])) ?>"><?= e(ucfirst($product['status'])) ?></span></td>
                            <td>
                                <div class="table-actions">
                                    <a href="<?= e(base_url('products/view.php?id=' . (int) $product['id'])) ?>">View</a>
                                    <a href="<?= e(base_url('products/edit.php?id=' . (int) $product['id'])) ?>">Edit</a>
                                    <?php if (canDelete()): ?>
                                        <form method="post" action="<?= e(base_url('products/delete.php')) ?>" onsubmit="return confirm('Delete this product?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="id" value="<?= e((string) $product['id']) ?>">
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

            <nav class="pagination" aria-label="Product pages">
                <?php if ($page > 1): ?>
                    <a href="?<?= e(productQuery(['page' => $page - 1])) ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="?<?= e(productQuery(['page' => $page + 1])) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
