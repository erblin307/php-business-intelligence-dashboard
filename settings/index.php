<?php
declare(strict_types=1);

$pageTitle = 'Settings';

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';
requireRole('admin');

$pdo = require __DIR__ . '/../config/database.php';
$errors = [];
$success = '';
$definitions = [
    'company_name' => ['type' => 'string', 'public' => 1, 'default' => 'Acme Analytics LLC'],
    'company_email' => ['type' => 'string', 'public' => 1, 'default' => 'billing@example.com'],
    'company_phone' => ['type' => 'string', 'public' => 1, 'default' => '+1 555 0100'],
    'company_address' => ['type' => 'string', 'public' => 1, 'default' => '100 Market Street, San Francisco, CA'],
    'currency' => ['type' => 'string', 'public' => 1, 'default' => (string) app_config('currency', 'USD')],
    'tax_percentage' => ['type' => 'number', 'public' => 0, 'default' => '8.00'],
    'invoice_prefix' => ['type' => 'string', 'public' => 0, 'default' => 'INV'],
    'default_invoice_due_days' => ['type' => 'number', 'public' => 0, 'default' => '30'],
    'logo_path' => ['type' => 'string', 'public' => 1, 'default' => 'assets/images/logo.png'],
    'timezone' => ['type' => 'string', 'public' => 0, 'default' => (string) app_config('timezone', 'UTC')],
];
$settings = array_map(static fn (array $definition): string => (string) $definition['default'], $definitions);
$keys = array_keys($definitions);
$placeholders = implode(',', array_fill(0, count($keys), '?'));
$statement = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$placeholders})");
$statement->execute($keys);

foreach ($statement->fetchAll() as $row) {
    $key = (string) $row['setting_key'];

    if (array_key_exists($key, $settings)) {
        $settings[$key] = (string) $row['setting_value'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh the page and try again.';
    } else {
        foreach ($keys as $key) {
            $settings[$key] = cleanInput($_POST[$key] ?? '', $key === 'company_address' ? 500 : 255);
        }

        $settings['currency'] = strtoupper($settings['currency']);
        $settings['invoice_prefix'] = strtoupper($settings['invoice_prefix']);

        if ($settings['company_name'] === '') {
            $errors[] = 'Company name is required.';
        }

        if (!filter_var($settings['company_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid company email address.';
        }

        if ($settings['company_phone'] === '' || strlen($settings['company_phone']) > 40) {
            $errors[] = 'Company phone is required and must be 40 characters or fewer.';
        }

        if ($settings['company_address'] === '') {
            $errors[] = 'Company address is required.';
        }

        if (!preg_match('/^[A-Z]{3}$/', $settings['currency'])) {
            $errors[] = 'Currency must be a 3-letter code such as USD or EUR.';
        }

        if (!is_numeric($settings['tax_percentage']) || (float) $settings['tax_percentage'] < 0 || (float) $settings['tax_percentage'] > 100) {
            $errors[] = 'Tax percentage must be between 0 and 100.';
        }

        if (!preg_match('/^[A-Z0-9-]{2,12}$/', $settings['invoice_prefix'])) {
            $errors[] = 'Invoice prefix may contain uppercase letters, numbers, and hyphens only.';
        }

        if (!ctype_digit($settings['default_invoice_due_days']) || (int) $settings['default_invoice_due_days'] < 1 || (int) $settings['default_invoice_due_days'] > 365) {
            $errors[] = 'Default invoice due days must be between 1 and 365.';
        }

        if ($settings['logo_path'] !== '' && strlen($settings['logo_path']) > 255) {
            $errors[] = 'Logo path must be 255 characters or fewer.';
        }

        if (!in_array($settings['timezone'], timezone_identifiers_list(), true)) {
            $errors[] = 'Select a valid timezone.';
        }

        if ($errors === []) {
            try {
                $save = $pdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value, setting_type, is_public)
                     VALUES (:setting_key, :setting_value, :setting_type, :is_public)
                     ON DUPLICATE KEY UPDATE
                         setting_value = VALUES(setting_value),
                         setting_type = VALUES(setting_type),
                         is_public = VALUES(is_public)'
                );

                foreach ($definitions as $key => $definition) {
                    $save->execute([
                        'setting_key' => $key,
                        'setting_value' => $settings[$key],
                        'setting_type' => $definition['type'],
                        'is_public' => $definition['public'],
                    ]);
                }

                $auditUser = current_user();
                logAction($pdo, isset($auditUser['id']) ? (int) $auditUser['id'] : null, 'settings_updated', 'settings', null);
                $success = 'Settings saved successfully.';
            } catch (Throwable $exception) {
                error_log($exception->getMessage());
                $errors[] = 'Could not save settings. Please try again.';
            }
        }
    }
}

$timezones = timezone_identifiers_list();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';
?>
<main class="content">
    <section class="module-toolbar">
        <div>
            <h2>Settings</h2>
            <p>Manage company, invoice, tax, and regional defaults.</p>
        </div>
    </section>

    <?php if ($success !== ''): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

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
            <div class="form-grid">
                <label>
                    Company name
                    <input type="text" name="company_name" value="<?= e($settings['company_name']) ?>" maxlength="160" required>
                </label>
                <label>
                    Company email
                    <input type="email" name="company_email" value="<?= e($settings['company_email']) ?>" maxlength="190" required>
                </label>
                <label>
                    Company phone
                    <input type="text" name="company_phone" value="<?= e($settings['company_phone']) ?>" maxlength="40" required>
                </label>
                <label>
                    Currency
                    <input type="text" name="currency" value="<?= e($settings['currency']) ?>" maxlength="3" required>
                </label>
                <label>
                    Tax percentage
                    <input type="number" name="tax_percentage" value="<?= e($settings['tax_percentage']) ?>" min="0" max="100" step="0.01" required>
                </label>
                <label>
                    Invoice prefix
                    <input type="text" name="invoice_prefix" value="<?= e($settings['invoice_prefix']) ?>" maxlength="12" required>
                </label>
                <label>
                    Default invoice due days
                    <input type="number" name="default_invoice_due_days" value="<?= e($settings['default_invoice_due_days']) ?>" min="1" max="365" required>
                </label>
                <label>
                    Logo path
                    <input type="text" name="logo_path" value="<?= e($settings['logo_path']) ?>" maxlength="255" placeholder="assets/images/logo.png">
                </label>
                <label>
                    Timezone
                    <select name="timezone" required>
                        <?php foreach ($timezones as $timezone): ?>
                            <option value="<?= e($timezone) ?>" <?= $settings['timezone'] === $timezone ? 'selected' : '' ?>><?= e($timezone) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field--wide">
                    Company address
                    <textarea name="company_address" rows="3" required><?= e($settings['company_address']) ?></textarea>
                </label>
            </div>
            <div class="form-actions">
                <button type="submit">Save settings</button>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
