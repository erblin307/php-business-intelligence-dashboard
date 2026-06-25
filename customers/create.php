<?php
declare(strict_types=1);

$pageTitle = 'Add Customer';

require_once __DIR__ . '/customer_helpers.php';
require_permission('customers');

$pdo = require __DIR__ . '/../config/database.php';
$errors = [];
$customer = [
    'company_name' => '',
    'contact_name' => '',
    'email' => '',
    'phone' => '',
    'billing_address' => '',
    'city' => '',
    'state' => '',
    'country' => 'United States',
    'industry' => '',
    'status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$customer, $errors] = customerValidate($_POST);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO customers
                        (account_owner_id, company_name, contact_name, email, phone, billing_address, city, state, country, industry, status)
                     VALUES
                        (:account_owner_id, :company_name, :contact_name, :email, :phone, :billing_address, :city, :state, :country, :industry, :status)'
                );
                $statement->execute([
                    'account_owner_id' => customerCurrentUserId() ?: null,
                    'company_name' => $customer['company_name'],
                    'contact_name' => $customer['contact_name'],
                    'email' => $customer['email'],
                    'phone' => $customer['phone'] ?: null,
                    'billing_address' => $customer['billing_address'] ?: null,
                    'city' => $customer['city'] ?: null,
                    'state' => $customer['state'] ?: null,
                    'country' => $customer['country'],
                    'industry' => $customer['industry'] ?: null,
                    'status' => $customer['status'],
                ]);

                $customerId = (int) $pdo->lastInsertId();
                logAction($pdo, customerCurrentUserId() ?: null, 'customer_created', 'customers', $customerId);

                customerFlash('success', 'Customer created successfully.');
                customerRedirect('view.php?id=' . $customerId);
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $errors[] = $exception->getCode() === '23000'
                    ? 'A customer with this email already exists.'
                    : 'Could not create the customer. Please try again.';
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
            <h2>Add Customer</h2>
            <p>Create a new customer profile.</p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('customers/index.php')) ?>">Back to customers</a>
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
                <button type="submit">Create customer</button>
                <a href="<?= e(base_url('customers/index.php')) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
