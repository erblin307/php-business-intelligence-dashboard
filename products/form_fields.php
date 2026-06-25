<div class="form-grid">
    <label>
        Product name
        <input type="text" name="name" value="<?= e($product['name'] ?? '') ?>" maxlength="160" required>
    </label>
    <label>
        SKU
        <input type="text" name="sku" value="<?= e($product['sku'] ?? '') ?>" maxlength="80" required>
    </label>
    <label>
        Category
        <select name="category_id" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e((string) $category['id']) ?>" <?= (int) ($product['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Status
        <select name="status" required>
            <?php foreach (PRODUCT_STATUSES as $option): ?>
                <option value="<?= e($option) ?>" <?= ($product['status'] ?? 'active') === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Purchase price
        <input type="number" name="cost_price" value="<?= e($product['cost_price'] ?? '0.00') ?>" min="0" step="0.01" required>
    </label>
    <label>
        Sale price
        <input type="number" name="unit_price" value="<?= e($product['unit_price'] ?? '0.00') ?>" min="0" step="0.01" required>
    </label>
    <label>
        Stock quantity
        <input type="number" name="stock_quantity" value="<?= e($product['stock_quantity'] ?? '0') ?>" min="0" step="1" required>
    </label>
    <label>
        Reorder level
        <input type="number" name="reorder_level" value="<?= e($product['reorder_level'] ?? '0') ?>" min="0" step="1" required>
    </label>
    <label class="form-field--wide">
        Description
        <textarea name="description" maxlength="5000" rows="5"><?= e($product['description'] ?? '') ?></textarea>
    </label>
</div>
