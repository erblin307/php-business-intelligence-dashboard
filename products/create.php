<?php
declare(strict_types=1);

$pageTitle = 'Add Product';

require_once __DIR__ . '/product_helpers.php';
require_permission('products');

$pdo = require __DIR__ . '/../config/database.php';
$categories = productCategories($pdo);
$errors = [];
$product = [
    'category_id' => 0,
    'name' => '',
    'sku' => '',
    'description' => '',
    'cost_price' => '0.00',
    'unit_price' => '0.00',
    'stock_quantity' => 0,
    'reorder_level' => 0,
    'status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$product, $errors] = productValidate($_POST, $pdo);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO products
                        (category_id, name, sku, description, cost_price, unit_price, stock_quantity, reorder_level, status)
                     VALUES
                        (:category_id, :name, :sku, :description, :cost_price, :unit_price, :stock_quantity, :reorder_level, :status)'
                );
                $statement->execute([
                    'category_id' => $product['category_id'],
                    'name' => $product['name'],
                    'sku' => $product['sku'],
                    'description' => $product['description'] ?: null,
                    'cost_price' => $product['cost_price'],
                    'unit_price' => $product['unit_price'],
                    'stock_quantity' => $product['stock_quantity'],
                    'reorder_level' => $product['reorder_level'],
                    'status' => $product['status'],
                ]);

                $productId = (int) $pdo->lastInsertId();
                $auditUser = current_user();
                logAction($pdo, isset($auditUser['id']) ? (int) $auditUser['id'] : null, 'product_created', 'products', $productId);

                productFlash('success', 'Product created successfully.');
                productRedirect('view.php?id=' . $productId);
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $errors[] = $exception->getCode() === '23000'
                    ? 'A product with this SKU already exists.'
                    : 'Could not create the product. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>Add Product</h2>
            <p>Create a product with pricing and stock controls.</p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('products/index.php')) ?>">Back to products</a>
    </section>

    <?php if ($errors !== []): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="data-card">
        <form class="record-form" method="post" action="">
            <?= csrfInput() ?>
            <?php require __DIR__ . '/form_fields.php'; ?>
            <div class="form-actions">
                <button type="submit">Create product</button>
                <a href="<?= e(base_url('products/index.php')) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
