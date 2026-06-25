<?php
declare(strict_types=1);

$pageTitle = 'Edit Product';

require_once __DIR__ . '/product_helpers.php';
require_permission('products');

$pdo = require __DIR__ . '/../config/database.php';
$categories = productCategories($pdo);
$id = intInput($_GET['id'] ?? $_POST['id'] ?? 0);
$product = $id > 0 ? productFind($pdo, $id) : null;
$errors = [];

if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$submitted, $errors] = productValidate($_POST, $pdo);
        $product = array_merge($product, $submitted);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'UPDATE products
                     SET category_id = :category_id,
                         name = :name,
                         sku = :sku,
                         description = :description,
                         cost_price = :cost_price,
                         unit_price = :unit_price,
                         stock_quantity = :stock_quantity,
                         reorder_level = :reorder_level,
                         status = :status
                     WHERE id = :id'
                );
                $statement->execute([
                    'category_id' => $submitted['category_id'],
                    'name' => $submitted['name'],
                    'sku' => $submitted['sku'],
                    'description' => $submitted['description'] ?: null,
                    'cost_price' => $submitted['cost_price'],
                    'unit_price' => $submitted['unit_price'],
                    'stock_quantity' => $submitted['stock_quantity'],
                    'reorder_level' => $submitted['reorder_level'],
                    'status' => $submitted['status'],
                    'id' => $id,
                ]);
                $auditUser = current_user();
                logAction($pdo, isset($auditUser['id']) ? (int) $auditUser['id'] : null, 'product_updated', 'products', $id);

                productFlash('success', 'Product updated successfully.');
                productRedirect('view.php?id=' . $id);
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $errors[] = $exception->getCode() === '23000'
                    ? 'A product with this SKU already exists.'
                    : 'Could not update the product. Please try again.';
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
            <h2>Edit Product</h2>
            <p><?= e($product['name']) ?></p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('products/view.php?id=' . $id)) ?>">Back to details</a>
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
            <input type="hidden" name="id" value="<?= e((string) $id) ?>">
            <?php require __DIR__ . '/form_fields.php'; ?>
            <div class="form-actions">
                <button type="submit">Save changes</button>
                <a href="<?= e(base_url('products/view.php?id=' . $id)) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
