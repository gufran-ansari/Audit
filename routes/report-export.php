<?php
/**
 * Report Export Routes (public, no auth required)
 * 
 * Handles CSV and PDF export for public reports.
 * Validates report slug and visibility before exporting.
 */

require_once __DIR__ . '/../app/bootstrap.php';

use App\Modules\Reports\ReportService;
use App\Modules\Reports\ReportGenerator;

$slug = input('slug');
$format = input('format', 'csv');

if (!$slug) {
    http_response_code(400);
    echo json_encode(['error' => 'Slug required']);
    exit;
}

$reportService = new ReportService();
$report = $reportService->getReportBySlug((string) $slug);

if (!$report) {
    http_response_code(404);
    echo json_encode(['error' => 'Report not found or private']);
    exit;
}

$projectId = (int) $report['project_id'];
// Exports include every page (the HTML report shows the first 500)
$data = $reportService->generateForReport($report, 100000);

switch ($format) {
    case 'csv':
        exportCsv($data, $report);
        break;
    case 'pdf':
        exportPdf($data, $report);
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid format']);
        exit;
}

/**
 * Export audit results as CSV.
 */
function exportCsv(array $data, array $report): void
{
    $projectName = preg_replace('/[^a-z0-9-]/i', '-', $report['project_name']);
    $filename = $projectName . '-audit-' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM for Excel compatibility
    fwrite($output, "\xEF\xBB\xBF");

    // Header row
    fputcsv($output, [
        'URL',
        'H1 Status',
        'Meta Status',
        'Noindex Status',
        'FAQ Status',
        'Lorem Status',
        'Staging Status',
        'Word Occurrence Status',
        'Last Audited'
    ]);

    // Data rows
    $pages = $data['pages'] ?? [];
    foreach ($pages as $page) {
        fputcsv($output, [
            csvSafe($page['original_url'] ?? ''),
            formatStatus($page['h1_status'] ?? null),
            formatStatus($page['meta_status'] ?? null),
            formatStatus($page['noindex_status'] ?? null),
            formatStatus($page['faq_status'] ?? null),
            formatStatus($page['lorem_status'] ?? null),
            formatStatus($page['staging_status'] ?? null),
            formatStatus($page['word_status'] ?? null),
            $page['last_audited'] ?? ''
        ]);
    }

    fclose($output);
    exit;
}

function formatStatus(?string $status): string
{
    if (!$status) return 'Not Audited';
    return ucfirst(strtolower($status));
}

/**
 * Export the report as a designed PDF (see App\Modules\Reports\ReportPdf).
 */
function exportPdf(array $data, array $report): void
{
    $projectName = preg_replace('/[^a-z0-9-]/i', '-', $report['project_name']);
    $filename = $projectName . '-audit-' . date('Y-m-d') . '.pdf';

    // Build from APP_URL, never from the client-supplied Host header
    $appUrl = rtrim((require __DIR__ . '/../config/app.php')['url'], '/');
    $reportUrl = $appUrl . '/report/' . rawurlencode($report['report_slug']) . '/';

    $bytes = (new \App\Modules\Reports\ReportPdf($data, $report, $reportUrl))->render();

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    echo $bytes;
    exit;
}

/**
 * Neutralise spreadsheet formulas (=, +, -, @, tab, CR) in user-controlled cells.
 */
function csvSafe($value): string
{
    $value = (string) $value;
    return ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) ? "'" . $value : $value;
}
