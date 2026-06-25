<?php
declare(strict_types=1);

require_once __DIR__ . '/report_helpers.php';
require_permission('reports');

$report = basename(cleanInput($_GET['report'] ?? 'sales', 40));
$allowed = ['sales', 'customers', 'products', 'invoices', 'payments', 'expenses'];

if ($report === 'profit_loss') {
    require_permission('reports.global_profit');
}

if (!in_array($report, array_merge($allowed, ['profit_loss']), true)) {
    http_response_code(400);
    exit('Invalid report.');
}

$source = __DIR__ . '/' . $report . '.php';

if (!is_file($source)) {
    http_response_code(404);
    exit('Report not found.');
}

ob_start();
require $source;
$html = ob_get_clean();

preg_match_all('/<th>(.*?)<\/th>/s', $html, $headers);
preg_match_all('/<tr>(.*?)<\/tr>/s', $html, $matches);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $report . '_report.csv"');

$output = fopen('php://output', 'w');

$csvSafe = static function (string $value): string {
    $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

    return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
};

$headerValues = array_map($csvSafe, $headers[1] ?? []);

if ($headerValues !== []) {
    fputcsv($output, $headerValues);
}

foreach ($matches[1] as $rowHtml) {
    preg_match_all('/<td>(.*?)<\/td>/s', $rowHtml, $cells);
    $values = array_map($csvSafe, $cells[1] ?? []);
    if ($values !== []) {
        fputcsv($output, $values);
    }
}

fclose($output);
exit;
