<div class="form-grid">
    <label>
        Company name
        <input type="text" name="company_name" value="<?= e($customer['company_name'] ?? '') ?>" maxlength="160" required>
    </label>
    <label>
        Contact name
        <input type="text" name="contact_name" value="<?= e($customer['contact_name'] ?? '') ?>" maxlength="120" required>
    </label>
    <label>
        Email
        <input type="email" name="email" value="<?= e($customer['email'] ?? '') ?>" maxlength="190" required>
    </label>
    <label>
        Phone
        <input type="text" name="phone" value="<?= e($customer['phone'] ?? '') ?>" maxlength="50">
    </label>
    <label>
        Industry
        <input type="text" name="industry" value="<?= e($customer['industry'] ?? '') ?>" maxlength="120">
    </label>
    <label>
        Status
        <select name="status" required>
            <?php foreach (CUSTOMER_STATUSES as $option): ?>
                <option value="<?= e($option) ?>" <?= ($customer['status'] ?? 'active') === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="form-field--wide">
        Billing address
        <input type="text" name="billing_address" value="<?= e($customer['billing_address'] ?? '') ?>" maxlength="255">
    </label>
    <label>
        City
        <input type="text" name="city" value="<?= e($customer['city'] ?? '') ?>" maxlength="100">
    </label>
    <label>
        State
        <input type="text" name="state" value="<?= e($customer['state'] ?? '') ?>" maxlength="100">
    </label>
    <label>
        Country
        <input type="text" name="country" value="<?= e($customer['country'] ?? 'United States') ?>" maxlength="100">
    </label>
</div>
