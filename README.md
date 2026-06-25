# Business Revenue & Sales Intelligence Dashboard

A professional PHP 8 and MySQL 8 business analytics dashboard for tracking sales, revenue, customers, invoices, payments, expenses, and profitability. This project is built with plain PHP, PDO, MySQL, HTML, CSS, and minimal Vanilla JavaScript, making it suitable for learning, portfolio presentation, and job application demos without relying on a heavy framework.

The dashboard includes secure authentication, role-based permissions, operational CRUD modules, KPI calculations, Chart.js visualizations, CSV-ready reports, audit logging, and configurable company settings.

## Key Features

- Secure login and logout with PHP sessions
- Role-based access control for Admin, Manager, and Sales Agent users
- KPI dashboard with revenue, profit, invoices, customers, orders, expenses, and stock metrics
- Chart.js analytics for revenue trends, profit trends, invoice status, expenses, products, customers, and sales agents
- Customer management with search, filtering, pagination, profile view, and related history
- Product management with categories, pricing, stock levels, reorder alerts, and profitability calculations
- Order creation with multiple products, stock validation, discount, tax, and transaction-safe saves
- Invoice generation from orders with due dates, balances, paid status, overdue status, and print view
- Payment management with transaction-safe invoice balance updates
- Expense tracking with categories, date filters, and summary cards
- Reports module with date range filters, summaries, sorting, pagination, print action, and CSV export
- Settings module for company profile, currency, tax, invoice prefix, logo path, due days, and timezone
- Audit log system for key user and business actions

## Tech Stack

- PHP 8
- MySQL 8
- PDO
- HTML5
- CSS3
- Vanilla JavaScript
- Chart.js

No Laravel, React, Bootstrap, or heavy framework is used.

## Screenshots

### Dashboard Overview

![Dashboard overview](assets/images/screenshots/dashboard-overview.png)

### Business Modules

![Customer management](assets/images/screenshots/customer-management.png)

![Invoice management](assets/images/screenshots/invoice-management.png)

### Reporting and Responsive Design

![Sales report](assets/images/screenshots/sales-report.png)

![Dashboard charts](assets/images/screenshots/dashboard-charts.png)

![Mobile dashboard](assets/images/screenshots/mobile-dashboard.png)

## Folder Structure

```text
business-dashboard/
  assets/
    css/
    js/
    images/
  audit_logs/
  auth/
  config/
  customers/
  expenses/
  includes/
  invoices/
  orders/
  payments/
  products/
  reports/
  settings/
  users/
  dashboard.php
  database.sql
  README.md
```

## Database Setup

1. Open MySQL using phpMyAdmin, MySQL Workbench, or the command line.
2. Import `database.sql`.
3. The script creates the database:

```sql
business_intelligence_dashboard
```

4. Confirm these tables are created:

```text
roles, users, customers, categories, products, orders, order_items,
invoices, payments, expense_categories, expenses, audit_logs, settings
```

5. Configure the application using environment variables. Copy `.env.example`
   to `.env` for reference, then define the variables through your web server,
   system environment, or hosting control panel. The application never reads
   credentials from a committed secret file.

Default local values are:

```php
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=business_intelligence_dashboard
DB_USERNAME=root
DB_PASSWORD=
```

## Installation With XAMPP

1. Install and start XAMPP.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Copy the `business-dashboard` folder into:

```text
C:\xampp\htdocs\
```

4. Import `database.sql` using phpMyAdmin:

```text
http://localhost/phpmyadmin
```

5. Configure these environment variables using the XAMPP defaults:

```text
APP_BASE_URL=http://localhost/business-dashboard
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=business_intelligence_dashboard
DB_USERNAME=root
DB_PASSWORD=
```

6. Open the app in your browser:

```text
http://localhost/business-dashboard/auth/login.php
```

## Installation With Laragon

1. Install and start Laragon.
2. Copy the `business-dashboard` folder into:

```text
C:\laragon\www\
```

3. Start Apache or Nginx and MySQL from Laragon.
4. Import `database.sql` through Laragon's database tools or phpMyAdmin.
5. Set `APP_BASE_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and
   `DB_PASSWORD` through Laragon or your Windows environment.
6. Open the app:

```text
http://business-dashboard.test/auth/login.php
```

If the automatic `.test` domain is not enabled, use:

```text
http://localhost/business-dashboard/auth/login.php
```

## Demo Login Credentials

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@example.com` | `Admin123!` |
| Manager | `manager@example.com` | `Manager123!` |
| Sales Agent | `sales@example.com` | `Sales123!` |

Demo passwords are stored as bcrypt hashes compatible with `password_hash()` and verified using `password_verify()`.
All companies, contacts, addresses, phone numbers, transactions, and email
addresses in `database.sql` are fictional demo records. The `.example` email
domain is reserved for documentation and cannot receive real email.

## Environment Configuration

Database credentials are loaded from environment variables in
`config/database.php`. Application URL and environment settings are loaded in
`config/app.php`.

```text
APP_BASE_URL=http://localhost/business-dashboard
APP_TIMEZONE=UTC
APP_DEBUG=false
APP_PRODUCTION=false

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=business_intelligence_dashboard
DB_USERNAME=root
DB_PASSWORD=
```

Never commit a populated `.env` file, production database export, hosting
credential, API key, or real customer data. The included `.gitignore` excludes
local secret files, logs, backups, generated portfolio files, and dependencies.

## Security Features

- Password verification with `password_verify()`
- Bcrypt-compatible hashed demo passwords
- PDO prepared statements for database queries
- Session-based authentication
- Session ID regeneration after login
- Session timeout handling
- Role-based access control
- CSRF protection for POST forms
- Escaped output with `htmlspecialchars()`
- Admin-only settings and audit log pages
- POST-only delete and cancel actions
- User-friendly error messages
- Audit logging for important business and authentication events

## Business Logic

Revenue is calculated from paid invoices and completed or fulfilled orders that do not already have a paid invoice. This prevents double counting revenue when an order has been invoiced and paid.

Net profit is calculated as:

```text
Net Profit = Revenue - Product Cost - Expenses
```

Invoice status is calculated from paid amount, balance due, and due date:

- `unpaid`: no payment received
- `partially_paid`: payment received but balance remains
- `paid`: balance due is zero
- `overdue`: due date has passed and balance remains

Payments update invoice totals inside a database transaction. Orders validate stock before saving and reduce stock when the order is completed. Low-stock products are identified when:

```text
stock_quantity <= reorder_level
```

Sales Agent users only see scoped customer, order, invoice, payment, and report data where applicable.

## Reports Included

- Daily and monthly sales report
- Profit and loss report
- Customer revenue report
- Product performance report
- Invoice aging report
- Payment collection report
- Expense report
- Sales agent performance report

Reports include date filtering, search, sorting, pagination, summary cards, print actions, and CSV export support.

## Future Improvements

- Add automated PHPUnit tests
- Add PDF invoice export
- Add email invoice delivery
- Add recurring expenses and subscriptions
- Add inventory adjustment history
- Add more granular permissions per module action
- Add dashboard date range filtering that updates KPIs and charts
- Add file upload support for company logos
- Add API endpoints for external integrations
- Add deployment guide for production hosting

## Portfolio Notes

This project demonstrates practical PHP application architecture without a framework: authentication, authorization, reusable includes, secure database access, transactional business workflows, analytics queries, reporting, and maintainable module-based organization.
