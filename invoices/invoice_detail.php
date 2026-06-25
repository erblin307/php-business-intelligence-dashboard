<?php
$company = [
    'name' => (string) getSetting('company_name', getSetting('app_name', app_config('name', 'Business Dashboard'))),
    'email' => (string) getSetting('company_email', ''),
    'phone' => (string) getSetting('company_phone', ''),
    'address' => (string) getSetting('company_address', ''),
    'logo_path' => trim((string) getSetting('logo_path', '')),
];
$logoSrc = $company['logo_path'] !== '' && preg_match('/^https?:\/\//', $company['logo_path'])
    ? $company['logo_path']
    : ($company['logo_path'] !== '' ? base_url($company['logo_path']) : '');
?>
<section class="profile-grid invoice-print-area">
    <article class="data-card">
        <div class="card-heading">
            <div>
                <h2><?= e($company['name']) ?></h2>
                <p><?= e($company['email'] ?: 'Company profile') ?></p>
            </div>
            <?php if ($logoSrc !== ''): ?>
                <img class="invoice-company-logo" src="<?= e($logoSrc) ?>" alt="<?= e($company['name']) ?> logo">
            <?php endif; ?>
        </div>
        <dl class="detail-list">
            <div><dt>Company phone</dt><dd><?= e($company['phone'] ?: '-') ?></dd></div>
            <div><dt>Company address</dt><dd><?= e($company['address'] ?: '-') ?></dd></div>
        </dl>
    </article>

    <article class="data-card">
        <div class="card-heading">
            <div>
                <h2><?= e($invoice['invoice_number']) ?></h2>
                <p>Order <?= e($invoice['order_number']) ?></p>
            </div>
            <span class="status-badge status-badge--<?= e(invoiceStatusClass($invoice['status'])) ?>"><?= e(invoiceStatusLabel($invoice['status'])) ?></span>
        </div>
        <dl class="detail-list">
            <div><dt>Customer</dt><dd><?= e($invoice['company_name']) ?></dd></div>
            <div><dt>Contact</dt><dd><?= e($invoice['contact_name']) ?> &middot; <?= e($invoice['email']) ?></dd></div>
            <div><dt>Billing address</dt><dd><?= e(trim(($invoice['billing_address'] ?? '') . ' ' . ($invoice['city'] ?? '') . ' ' . ($invoice['state'] ?? '') . ' ' . ($invoice['country'] ?? '')) ?: '-') ?></dd></div>
            <div><dt>Invoice date</dt><dd><?= e(date('M j, Y', strtotime((string) $invoice['invoice_date']))) ?></dd></div>
            <div><dt>Due date</dt><dd><?= e(date('M j, Y', strtotime((string) $invoice['due_date']))) ?></dd></div>
        </dl>
    </article>

    <article class="data-card">
        <div class="card-heading">
            <div>
                <h2>Balance</h2>
                <p>Payment tracking</p>
            </div>
        </div>
        <dl class="detail-list">
            <div><dt>Subtotal</dt><dd><?= e(invoiceMoney($invoice['subtotal'])) ?></dd></div>
            <div><dt>Tax</dt><dd><?= e(invoiceMoney($invoice['tax_total'])) ?></dd></div>
            <div><dt>Total amount</dt><dd><?= e(invoiceMoney($invoice['total'])) ?></dd></div>
            <div><dt>Paid amount</dt><dd><?= e(invoiceMoney($invoice['amount_paid'])) ?></dd></div>
            <div><dt>Balance due</dt><dd><strong><?= e(invoiceMoney($invoice['balance_due'])) ?></strong></dd></div>
        </dl>
    </article>
</section>

<section class="data-card">
    <div class="card-heading">
        <div>
            <h2>Invoice Items</h2>
            <p>Products and services from the source order</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr><th>Product</th><th>SKU</th><th>Qty</th><th>Unit Price</th><th>Discount</th><th>Tax</th><th>Line Total</th></tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['name']) ?></td>
                    <td><?= e($item['sku']) ?></td>
                    <td><?= e((string) $item['quantity']) ?></td>
                    <td><?= e(invoiceMoney($item['unit_price'])) ?></td>
                    <td><?= e(invoiceMoney($item['discount_amount'])) ?></td>
                    <td><?= e(invoiceMoney($item['tax_amount'])) ?></td>
                    <td><?= e(invoiceMoney($item['line_total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
