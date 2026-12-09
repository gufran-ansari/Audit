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
 * Export audit results as CSV: one row per page, worst-first friendly.
 *
 * Columns: #, URL, Path, Overall, Issues, one column per check, What to fix,
 * Last audited. Status words match the report page.
 */
function exportCsv(array $data, array $report): void
{
    $projectName = trim(preg_replace('/[^a-z0-9]+/i', '-', $report['project_name']), '-') ?: 'project';
    $filename = strtolower($projectName) . '-seo-audit-' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    $checks = [
        'h1' => 'H1',
        'meta' => 'Meta',
        'noindex' => 'Indexing',
        'faq' => 'FAQ schema',
        'lorem' => 'Placeholder text',
        'staging' => 'Staging links',
        'word' => 'Keywords',
    ];
    $rank = ['ERROR' => 4, 'FAIL' => 3, 'WARNING' => 2, 'PASS' => 1];

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads accents correctly

    fputcsv($output, array_merge(
        ['#', 'URL', 'Path', 'Overall', 'Issues'],
        array_values($checks),
        ['H1 text', 'Page title', 'What to fix', 'Last audited']
    ));

    foreach (($data['pages'] ?? []) as $i => $page) {
        $url = (string) ($page['original_url'] ?? '');
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        if ($q = parse_url($url, PHP_URL_QUERY)) {
            $path .= '?' . $q;
        }

        $worst = null;
        $issues = 0;
        $statuses = [];
        $problems = [];
        foreach ($checks as $key => $label) {
            $status = $page[$key . '_status'] ?? null;
            $statuses[] = formatStatus($status);
            if ($status && ($worst === null || ($rank[$status] ?? 0) > ($rank[$worst] ?? 0))) {
                $worst = $status;
            }
            if ($status && $status !== 'PASS') {
                $issues++;
                $value = trim(preg_replace('/\s+/', ' ', (string) ($page[$key . '_value'] ?? '')));
                if (strlen($value) > 160) {
                    $value = substr($value, 0, 157) . '...';
                }
                $problems[] = $label . ': ' . formatStatus($status) . ($value !== '' ? ' (' . $value . ')' : '');
            }
        }

        $audited = $page['last_audited'] ?? '';
        fputcsv($output, array_merge(
            [$i + 1, csvSafe($url), csvSafe($path), formatStatus($worst), $worst ? $issues : ''],
            $statuses,
            [csvSafe(cleanText($page['h1_value'] ?? '')), csvSafe(cleanText($page['meta_value'] ?? '')),
             csvSafe(implode('; ', $problems)), $audited ? date('Y-m-d H:i', strtotime($audited)) : '']
        ));
    }

    fclose($output);
    exit;
}

/** One-line text for a cell. */
function cleanText($value): string
{
    return trim(preg_replace('/\s+/', ' ', (string) $value));
}

/** Status words as the report page shows them. */
function formatStatus(?string $status): string
{
    return [
        'PASS' => 'Pass',
        'WARNING' => 'Warning',
        'FAIL' => 'Fail',
        'ERROR' => "Couldn't check",
    ][$status ?? ''] ?? 'Not audited';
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
