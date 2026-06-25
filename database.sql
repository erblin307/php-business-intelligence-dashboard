-- Demo database for the Business Revenue & Sales Intelligence Dashboard.
-- All companies, people, addresses, transactions, and contact details below
-- are fictional and intended only for local development and portfolio use.
-- Do not replace this file with a production database export.

CREATE DATABASE IF NOT EXISTS business_intelligence_dashboard
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE business_intelligence_dashboard;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS expenses;
DROP TABLE IF EXISTS expense_categories;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roles_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_id (role_id),
    KEY idx_users_status (status),
    CONSTRAINT fk_users_role
        FOREIGN KEY (role_id) REFERENCES roles(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE customers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_owner_id BIGINT UNSIGNED NULL,
    company_name VARCHAR(160) NOT NULL,
    contact_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(50) NULL,
    billing_address VARCHAR(255) NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'United States',
    industry VARCHAR(120) NULL,
    status ENUM('lead', 'active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customers_email (email),
    KEY idx_customers_company_name (company_name),
    KEY idx_customers_status (status),
    KEY idx_customers_account_owner_id (account_owner_id),
    CONSTRAINT fk_customers_account_owner
        FOREIGN KEY (account_owner_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    sku VARCHAR(80) NOT NULL,
    description TEXT NULL,
    unit_price DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    cost_price DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    reorder_level INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active', 'inactive', 'discontinued') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_sku (sku),
    KEY idx_products_category_id (category_id),
    KEY idx_products_status (status),
    KEY idx_products_name (name),
    KEY idx_products_stock_level (stock_quantity, reorder_level),
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    order_number VARCHAR(80) NOT NULL,
    order_date DATE NOT NULL,
    status ENUM('draft', 'pending', 'confirmed', 'fulfilled', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    subtotal DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    discount_total DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    grand_total DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_orders_order_number (order_number),
    KEY idx_orders_customer_id (customer_id),
    KEY idx_orders_user_id (user_id),
    KEY idx_orders_order_date (order_date),
    KEY idx_orders_status (status),
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_orders_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12, 2) NOT NULL,
    discount_amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(12, 2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_order_items_order_id (order_id),
    KEY idx_order_items_product_id (product_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    invoice_number VARCHAR(80) NOT NULL,
    invoice_date DATE NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('unpaid', 'partially_paid', 'paid', 'overdue') NOT NULL DEFAULT 'unpaid',
    subtotal DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    total DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    balance_due DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoices_invoice_number (invoice_number),
    UNIQUE KEY uq_invoices_order_id (order_id),
    KEY idx_invoices_invoice_date (invoice_date),
    KEY idx_invoices_due_date (due_date),
    KEY idx_invoices_status (status),
    CONSTRAINT fk_invoices_order
        FOREIGN KEY (order_id) REFERENCES orders(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    payment_reference VARCHAR(100) NOT NULL,
    payment_date DATE NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    method ENUM('cash', 'bank_transfer', 'credit_card', 'paypal', 'other') NOT NULL DEFAULT 'bank_transfer',
    status ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'completed',
    notes VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payments_reference (payment_reference),
    KEY idx_payments_invoice_id (invoice_id),
    KEY idx_payments_payment_date (payment_date),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE expense_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_expense_categories_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE expenses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_category_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    title VARCHAR(160) NOT NULL,
    vendor VARCHAR(160) NULL,
    description VARCHAR(255) NULL,
    expense_date DATE NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    payment_method ENUM('cash', 'bank_transfer', 'credit_card', 'paypal', 'other') NOT NULL DEFAULT 'bank_transfer',
    notes TEXT NULL,
    status ENUM('pending', 'approved', 'rejected', 'paid') NOT NULL DEFAULT 'approved',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expenses_category_id (expense_category_id),
    KEY idx_expenses_user_id (user_id),
    KEY idx_expenses_expense_date (expense_date),
    KEY idx_expenses_status (status),
    CONSTRAINT fk_expenses_category
        FOREIGN KEY (expense_category_id) REFERENCES expense_categories(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_expenses_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(120) NOT NULL,
    table_name VARCHAR(80) NOT NULL,
    record_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_audit_logs_user_id (user_id),
    KEY idx_audit_logs_table_record (table_name, record_id),
    KEY idx_audit_logs_action (action),
    KEY idx_audit_logs_created_at (created_at),
    CONSTRAINT fk_audit_logs_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(120) NOT NULL,
    setting_value TEXT NULL,
    setting_type ENUM('string', 'number', 'boolean', 'json') NOT NULL DEFAULT 'string',
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_settings_key (setting_key),
    KEY idx_settings_is_public (is_public)
) ENGINE=InnoDB;

INSERT INTO roles (id, name, slug, description) VALUES
    (1, 'Administrator', 'admin', 'Full system access and user administration.'),
    (2, 'Manager', 'manager', 'Business reporting, approvals, and team oversight.'),
    (3, 'Sales Agent', 'sales_agent', 'Customer, order, and sales activity management.');

INSERT INTO users (id, role_id, name, email, password_hash, status) VALUES
    (1, 1, 'System Admin', 'admin@example.com', '$2y$12$lTERHf19qVOc/ql6/pL6Ou9zow8bZB0csVW2JPx4wmgezzywtmpFC', 'active'),
    (2, 2, 'Revenue Manager', 'manager@example.com', '$2y$12$cIm3eKG1M7vAksyFw.vxXupqxOoZj46KAoJvbvLAVdKwlhjVfdVdO', 'active'),
    (3, 3, 'Sales Agent', 'sales@example.com', '$2y$12$hvPxFqNCad76RfFZvVrNWuV9j3BCG6RKIRAT2MbVDtoyyQUGlEAoS', 'active');

INSERT INTO customers (id, account_owner_id, company_name, contact_name, email, phone, billing_address, city, state, country, industry, status) VALUES
    (1, 3, 'Northstar Retail Group', 'Emily Carter', 'billing@northstarretail.example', '+1-312-555-0142', '210 Market Street', 'Chicago', 'Illinois', 'United States', 'Retail', 'active'),
    (2, 3, 'BluePeak Logistics', 'Daniel Brooks', 'finance@bluepeaklogistics.example', '+1-404-555-0188', '455 Freight Avenue', 'Atlanta', 'Georgia', 'United States', 'Logistics', 'active'),
    (3, 2, 'Summit Health Partners', 'Priya Shah', 'ap@summithealth.example', '+1-617-555-0119', '88 Care Plaza', 'Boston', 'Massachusetts', 'United States', 'Healthcare', 'active'),
    (4, 3, 'CedarWorks Manufacturing', 'Marcus Reed', 'orders@cedarworks.example', '+1-503-555-0165', '700 Industrial Loop', 'Portland', 'Oregon', 'United States', 'Manufacturing', 'active'),
    (5, 2, 'BrightPath Consulting', 'Laura Nguyen', 'accounts@brightpath.example', '+1-415-555-0137', '19 Mission Road', 'San Francisco', 'California', 'United States', 'Professional Services', 'lead');

INSERT INTO categories (id, name, slug, description) VALUES
    (1, 'Analytics Software', 'analytics-software', 'Dashboard subscriptions and reporting tools.'),
    (2, 'Professional Services', 'professional-services', 'Implementation, consulting, and training services.'),
    (3, 'Data Services', 'data-services', 'Data imports, cleansing, and managed integrations.');

INSERT INTO products (id, category_id, name, sku, description, unit_price, cost_price, stock_quantity, reorder_level, status) VALUES
    (1, 1, 'Business Insights Pro - Monthly', 'BIP-MONTHLY', 'Monthly dashboard subscription for mid-market teams.', 499.00, 95.00, 120, 25, 'active'),
    (2, 1, 'Revenue Forecasting Add-on', 'REV-FORECAST', 'Forecasting module for sales and recurring revenue analysis.', 299.00, 60.00, 88, 20, 'active'),
    (3, 2, 'Implementation Workshop', 'IMPL-WORKSHOP', 'Remote onboarding and dashboard setup workshop.', 1800.00, 750.00, 14, 10, 'active'),
    (4, 2, 'Executive Reporting Package', 'EXEC-REPORTS', 'Custom executive scorecards and KPI review package.', 2500.00, 1100.00, 9, 8, 'active'),
    (5, 3, 'Data Migration Service', 'DATA-MIGRATION', 'Historical sales and customer data migration service.', 3200.00, 1500.00, 4, 6, 'active'),
    (6, 3, 'Managed Data Connector', 'DATA-CONNECTOR', 'Managed connector for ERP, CRM, or accounting systems.', 950.00, 275.00, 5, 12, 'active');

INSERT INTO orders (id, customer_id, user_id, order_number, order_date, status, subtotal, discount_total, tax_total, grand_total, notes) VALUES
    (1, 1, 3, 'ORD-2026-0001', '2026-01-08', 'fulfilled', 4845.00, 250.00, 367.60, 4962.60, 'Annual kickoff analytics deployment.'),
    (2, 2, 3, 'ORD-2026-0002', '2026-01-18', 'fulfilled', 2495.00, 0.00, 199.60, 2694.60, 'Logistics reporting expansion.'),
    (3, 3, 2, 'ORD-2026-0003', '2026-02-05', 'confirmed', 6650.00, 500.00, 492.00, 6642.00, 'Healthcare operations migration project.'),
    (4, 4, 3, 'ORD-2026-0004', '2026-02-21', 'fulfilled', 3443.00, 150.00, 263.44, 3556.44, 'Manufacturing dashboard rollout.'),
    (5, 5, 2, 'ORD-2026-0005', '2026-03-03', 'pending', 2799.00, 0.00, 223.92, 3022.92, 'Awaiting signed statement of work.');

INSERT INTO order_items (order_id, product_id, quantity, unit_price, discount_amount, tax_amount, line_total) VALUES
    (1, 1, 3, 499.00, 0.00, 119.76, 1616.76),
    (1, 2, 2, 299.00, 0.00, 47.84, 645.84),
    (1, 3, 1, 1800.00, 250.00, 124.00, 1674.00),
    (1, 6, 1, 950.00, 0.00, 76.00, 1026.00),
    (2, 1, 5, 499.00, 0.00, 199.60, 2694.60),
    (3, 4, 1, 2500.00, 250.00, 180.00, 2430.00),
    (3, 5, 1, 3200.00, 250.00, 236.00, 3186.00),
    (3, 6, 1, 950.00, 0.00, 76.00, 1026.00),
    (4, 1, 2, 499.00, 0.00, 79.84, 1077.84),
    (4, 2, 5, 299.00, 150.00, 107.60, 1452.60),
    (4, 6, 1, 950.00, 0.00, 76.00, 1026.00),
    (5, 2, 1, 299.00, 0.00, 23.92, 322.92),
    (5, 4, 1, 2500.00, 0.00, 200.00, 2700.00);

INSERT INTO invoices (id, order_id, invoice_number, invoice_date, due_date, status, subtotal, tax_total, total, amount_paid, balance_due) VALUES
    (1, 1, 'INV-2026-0001', '2026-01-09', '2026-02-08', 'paid', 4595.00, 367.60, 4962.60, 4962.60, 0.00),
    (2, 2, 'INV-2026-0002', '2026-01-19', '2026-02-18', 'paid', 2495.00, 199.60, 2694.60, 2694.60, 0.00),
    (3, 3, 'INV-2026-0003', '2026-02-06', '2026-03-08', 'partially_paid', 6150.00, 492.00, 6642.00, 3200.00, 3442.00),
    (4, 4, 'INV-2026-0004', '2026-02-22', '2026-03-24', 'overdue', 3293.00, 263.44, 3556.44, 0.00, 3556.44),
    (5, 5, 'INV-2026-0005', '2026-03-04', '2026-04-03', 'overdue', 2799.00, 223.92, 3022.92, 0.00, 3022.92);

INSERT INTO payments (invoice_id, payment_reference, payment_date, amount, method, status, notes) VALUES
    (1, 'PAY-2026-0001', '2026-01-21', 4962.60, 'bank_transfer', 'completed', 'Paid in full by ACH.'),
    (2, 'PAY-2026-0002', '2026-02-02', 2694.60, 'credit_card', 'completed', 'Corporate card payment.'),
    (3, 'PAY-2026-0003', '2026-02-20', 3200.00, 'bank_transfer', 'completed', 'Initial milestone payment.');

INSERT INTO expense_categories (id, name, slug, description) VALUES
    (1, 'Software and Hosting', 'software-hosting', 'Cloud infrastructure, SaaS tools, and platform subscriptions.'),
    (2, 'Sales and Marketing', 'sales-marketing', 'Lead generation, campaigns, events, and sales materials.'),
    (3, 'Payroll and Contractors', 'payroll-contractors', 'Team payroll, commissions, and contractor expenses.'),
    (4, 'Travel and Meals', 'travel-meals', 'Business travel, lodging, meals, and client meetings.'),
    (5, 'Office Operations', 'office-operations', 'Office supplies, equipment, and administrative costs.');

INSERT INTO expenses (expense_category_id, user_id, title, vendor, description, expense_date, amount, payment_method, notes, status) VALUES
    (1, 1, 'Production hosting', 'CloudGrid Hosting', 'Production database and application hosting', '2026-01-05', 1180.00, 'bank_transfer', 'Monthly cloud infrastructure invoice.', 'paid'),
    (1, 1, 'Email service', 'MetricMail', 'Transactional email and notification service', '2026-01-07', 245.00, 'credit_card', 'Notification system subscription.', 'paid'),
    (2, 2, 'Q1 demand generation', 'LeadFlow Media', 'Q1 demand generation campaign', '2026-01-16', 4200.00, 'bank_transfer', 'Campaign budget for lead acquisition.', 'approved'),
    (3, 2, 'Contractor support', 'BrightOps Contractors', 'Dashboard implementation contractor support', '2026-02-01', 3600.00, 'bank_transfer', 'Implementation assistance.', 'paid'),
    (4, 3, 'Client visit lodging', 'AeroStay Hotels', 'Client onsite sales visit lodging', '2026-02-12', 870.50, 'credit_card', 'Sales travel expense.', 'approved'),
    (5, 1, 'Office supplies', 'OfficePoint Supply', 'Workspace equipment and office supplies', '2026-02-18', 642.35, 'credit_card', 'Office equipment refresh.', 'paid'),
    (2, 3, 'Technology expo booth', 'Summit Expo Group', 'Regional business technology expo booth', '2026-03-02', 2550.00, 'bank_transfer', 'Pending event invoice.', 'pending');

INSERT INTO settings (setting_key, setting_value, setting_type, is_public) VALUES
    ('app_name', 'Business Intelligence Dashboard', 'string', 1),
    ('company_name', 'Acme Analytics LLC', 'string', 1),
    ('company_email', 'billing@acmeanalytics.example', 'string', 1),
    ('company_phone', '+1 555 0100', 'string', 1),
    ('company_address', '100 Market Street, San Francisco, CA 94105', 'string', 1),
    ('currency', 'USD', 'string', 1),
    ('tax_percentage', '8.00', 'number', 0),
    ('invoice_prefix', 'INV', 'string', 0),
    ('default_invoice_due_days', '30', 'number', 0),
    ('logo_path', 'assets/images/logo.png', 'string', 1),
    ('timezone', 'America/New_York', 'string', 0),
    ('fiscal_year_start_month', '1', 'number', 0),
    ('dashboard_refresh_minutes', '15', 'number', 0),
    ('company_profile', '{"name":"Acme Analytics LLC","country":"United States"}', 'json', 0);

INSERT INTO audit_logs (user_id, action, table_name, record_id, ip_address) VALUES
    (1, 'settings_updated', 'settings', 1, '127.0.0.1'),
    (2, 'expense_created', 'expenses', 3, '127.0.0.1'),
    (3, 'order_created', 'orders', 1, '127.0.0.1'),
    (3, 'payment_added', 'payments', 1, '127.0.0.1');
