<?php
declare(strict_types=1);

$pageTitle = 'Edit Customer';

require_once __DIR__ . '/customer_helpers.php';
require_permission('customers');

$pdo = require __DIR__ . '/../config/database.php';
$id = intInput($_GET['id'] ?? $_POST['id'] ?? 0);
$customer = $id > 0 ? customerFind($pdo, $id) : null;
$errors = [];

if (!$customer) {
    http_response_code(404);
    exit('Customer not found.');
}

if (!customerCanManage($customer)) {
    http_response_code(403);
    exit('You do not have permission to edit this customer.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        [$submitted, $errors] = customerValidate($_POST);
        $customer = array_merge($customer, $submitted);

        if ($errors === []) {
            try {
                $statement = $pdo->prepare(
                    'UPDATE customers
                     SET company_name = :company_name,
                         contact_name = :contact_name,
                         email = :email,
                         phone = :phone,
                         billing_address = :billing_address,
                         city = :city,
                         state = :state,
                         country = :country,
                         industry = :industry,
                         status = :status
                     WHERE id = :id'
                );
                $statement->execute([
                    'company_name' => $submitted['company_name'],
                    'contact_name' => $submitted['contact_name'],
                    'email' => $submitted['email'],
                    'phone' => $submitted['phone'] ?: null,
                    'billing_address' => $submitted['billing_address'] ?: null,
                    'city' => $submitted['city'] ?: null,
                    'state' => $submitted['state'] ?: null,
                    'country' => $submitted['country'],
                    'industry' => $submitted['industry'] ?: null,
                    'status' => $submitted['status'],
                    'id' => $id,
                ]);
                logAction($pdo, customerCurrentUserId() ?: null, 'customer_updated', 'customers', $id);

                customerFlash('success', 'Customer updated successfully.');
                customerRedirect('view.php?id=' . $id);
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $errors[] = $exception->getCode() === '23000'
                    ? 'A customer with this email already exists.'
                    : 'Could not update the customer. Please try again.';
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
            <h2>Edit Customer</h2>
            <p><?= e($customer['company_name']) ?></p>
        </div>
        <a class="button-link button-link--secondary" href="<?= e(base_url('customers/view.php?id=' . $id)) ?>">Back to profile</a>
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
                <a href="<?= e(base_url('customers/view.php?id=' . $id)) ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
