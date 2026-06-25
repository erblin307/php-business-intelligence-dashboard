<div class="form-grid">
    <label>
        Title
        <input type="text" name="title" value="<?= e($expense['title'] ?? '') ?>" maxlength="160" required>
    </label>
    <label>
        Category
        <select name="expense_category_id" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e((string) $category['id']) ?>" <?= (int) ($expense['expense_category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Amount
        <input type="number" name="amount" value="<?= e($expense['amount'] ?? '0.00') ?>" min="0.01" step="0.01" required>
    </label>
    <label>
        Expense date
        <input type="date" name="expense_date" value="<?= e($expense['expense_date'] ?? date('Y-m-d')) ?>" required>
    </label>
    <label>
        Payment method
        <select name="payment_method" required>
            <?php foreach (EXPENSE_METHODS as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= ($expense['payment_method'] ?? 'bank_transfer') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Status
        <select name="status" required>
            <?php foreach (EXPENSE_STATUSES as $status): ?>
                <option value="<?= e($status) ?>" <?= ($expense['status'] ?? 'approved') === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Vendor
        <input type="text" name="vendor" value="<?= e($expense['vendor'] ?? '') ?>" maxlength="160">
    </label>
    <label>
        Description
        <input type="text" name="description" value="<?= e($expense['description'] ?? '') ?>" maxlength="255">
    </label>
    <label class="form-field--wide">
        Notes
        <textarea name="notes" rows="4"><?= e($expense['notes'] ?? '') ?></textarea>
    </label>
</div>
