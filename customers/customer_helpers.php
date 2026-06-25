<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

const CUSTOMER_STATUSES = ['lead', 'active', 'inactive'];
const CUSTOMER_PER_PAGE = 10;

function customerFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function customerPullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function customerRedirect(string $path): never
{
    redirect('customers/' . ltrim($path, '/'));
}

function customerCurrentUserId(): int
{
    $user = current_user();

    return (int) ($user['id'] ?? 0);
}

function customerCanManage(array $customer): bool
{
    if (isAdmin() || isManager()) {
        return true;
    }

    return isSalesAgent() && (int) ($customer['account_owner_id'] ?? 0) === customerCurrentUserId();
}

function customerCanView(array $customer): bool
{
    return customerCanManage($customer);
}

function customerScopeSql(string $alias = 'customers'): string
{
    if (isSalesAgent()) {
        return " AND {$alias}.account_owner_id = :current_user_id";
    }

    return '';
}

function customerScopeParams(): array
{
    return isSalesAgent() ? ['current_user_id' => customerCurrentUserId()] : [];
}

function customerValidate(array $input): array
{
    $data = [
        'company_name' => cleanInput($input['company_name'] ?? '', 160),
        'contact_name' => cleanInput($input['contact_name'] ?? '', 120),
        'email' => strtolower(cleanInput($input['email'] ?? '', 190)),
        'phone' => cleanInput($input['phone'] ?? '', 50),
        'billing_address' => cleanInput($input['billing_address'] ?? '', 255),
        'city' => cleanInput($input['city'] ?? '', 100),
        'state' => cleanInput($input['state'] ?? '', 100),
        'country' => cleanInput($input['country'] ?? 'United States', 100),
        'industry' => cleanInput($input['industry'] ?? '', 120),
        'status' => strtolower(cleanInput($input['status'] ?? 'active', 30)),
    ];

    $errors = [];

    if ($data['company_name'] === '' || strlen($data['company_name']) > 160) {
        $errors[] = 'Company name is required and must be 160 characters or fewer.';
    }

    if ($data['contact_name'] === '' || strlen($data['contact_name']) > 120) {
        $errors[] = 'Contact name is required and must be 120 characters or fewer.';
    }

    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 190) {
        $errors[] = 'Enter a valid email address.';
    }

    if ($data['phone'] !== '' && strlen($data['phone']) > 50) {
        $errors[] = 'Phone must be 50 characters or fewer.';
    }

    if (!in_array($data['status'], CUSTOMER_STATUSES, true)) {
        $errors[] = 'Select a valid customer status.';
    }

    foreach (['billing_address' => 255, 'city' => 100, 'state' => 100, 'country' => 100, 'industry' => 120] as $field => $maxLength) {
        if (strlen($data[$field]) > $maxLength) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . " must be {$maxLength} characters or fewer.";
        }
    }

    if ($data['country'] === '') {
        $data['country'] = 'United States';
    }

    return [$data, $errors];
}

function customerFind(PDO $pdo, int $id): ?array
{
    $sql = 'SELECT customers.*, users.name AS account_owner_name
            FROM customers
            LEFT JOIN users ON users.id = customers.account_owner_id
            WHERE customers.id = :id' . customerScopeSql();
    $params = ['id' => $id] + customerScopeParams();

    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $customer = $statement->fetch();

    return is_array($customer) ? $customer : null;
}

function customerScalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchColumn();
}

function customerStatusClass(string $status): string
{
    return match ($status) {
        'active' => 'success',
        'lead' => 'warning',
        'inactive' => 'danger',
        default => 'draft',
    };
}

function customerMoney(float|int|string $amount): string
{
    return formatCurrency($amount);
}

function customerQuery(array $overrides = []): string
{
    $query = array_merge($_GET, $overrides);

    foreach ($query as $key => $value) {
        if (is_array($value) || is_object($value) || $value === null || $value === '') {
            unset($query[$key]);
        }
    }

    return http_build_query($query);
}
