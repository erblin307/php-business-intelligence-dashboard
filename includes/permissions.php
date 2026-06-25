<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const ROLE_ADMIN = 'admin';
const ROLE_MANAGER = 'manager';
const ROLE_SALES_AGENT = 'sales_agent';

function currentRole(): string
{
    $user = current_user();

    return strtolower((string) ($user['role_slug'] ?? ''));
}

function normalizeRoles(array|string $roles): array
{
    $roles = is_array($roles) ? $roles : [$roles];

    return array_map(
        static fn (string $role): string => strtolower(trim(str_replace(' ', '_', $role))),
        $roles
    );
}

function requireLogin(): void
{
    require_login();
}

function requireRole(array|string $roles): void
{
    requireLogin();

    if (!in_array(currentRole(), normalizeRoles($roles), true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

function isAdmin(): bool
{
    return currentRole() === ROLE_ADMIN;
}

function isManager(): bool
{
    return currentRole() === ROLE_MANAGER;
}

function isSalesAgent(): bool
{
    return currentRole() === ROLE_SALES_AGENT;
}

function canAccess(string $module): bool
{
    $module = strtolower(trim($module));

    if (!is_logged_in()) {
        return false;
    }

    if (isAdmin()) {
        return true;
    }

    $accessMap = [
        ROLE_MANAGER => [
            'dashboard',
            'customers',
            'products',
            'orders',
            'invoices',
            'payments',
            'expenses',
            'reports',
        ],
        ROLE_SALES_AGENT => [
            'dashboard',
            'customers',
            'orders',
            'reports',
        ],
    ];

    return in_array($module, $accessMap[currentRole()] ?? [], true);
}

function canDelete(): bool
{
    return isAdmin() || isManager();
}

function canManageUsers(): bool
{
    return isAdmin();
}

function canManageReports(): bool
{
    return isAdmin() || isManager();
}

function canAccessGlobalProfitReports(): bool
{
    return isAdmin() || isManager();
}

function canManageOwnRecords(): bool
{
    return isSalesAgent();
}

function user_has_permission(string $permission): bool
{
    return match ($permission) {
        'users.manage' => canManageUsers(),
        'reports.manage' => canManageReports(),
        'reports.global_profit' => canAccessGlobalProfitReports(),
        'records.delete' => canDelete(),
        default => canAccess($permission),
    };
}

function require_permission(string $permission): void
{
    requireLogin();

    if (!user_has_permission($permission)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}
