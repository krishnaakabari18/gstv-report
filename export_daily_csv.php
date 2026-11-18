<?php
/**
 * GSTV Newsroom Reporting - Date-Wise Daily Report CSV Export
 */

declare(strict_types=1);

require_once __DIR__ . '/DailyReportService.php';

$service = new DailyReportService();
$date = $_GET['date'] ?? $service->getDefaultDate();

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $service->getDefaultDate();
}

$report = $service->getDailyReport($date);

$filename = sprintf('GSTV_Daily_Report_%s.csv', $report['date']);

header('Content-Type: text/csv; charset=UTF-8');
header(sprintf('Content-Disposition: attachment; filename="%s"', $filename));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

$out = fopen('php://output', 'w');

// UTF-8 BOM for Excel
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

// Helper for CSV line writing
$writeCsv = static function ($handle, array $fields) {
    fputcsv($handle, $fields, ',', '"', '\\');
};

// Header
$writeCsv($out, ['GSTV DAILY REPORT', $report['date_label']]);
$writeCsv($out, ['Generated At', $report['generated_at']]);
$writeCsv($out, []);

// Section 1: Stories from Direct + TV + Reporter
$writeCsv($out, ['1. STORIES FROM DIRECT + TV + REPORTER']);
$writeCsv($out, ['News Source', 'Stories']);
foreach ($report['sources'] as $src) {
    $writeCsv($out, [$src['name'], $src['count']]);
}
$writeCsv($out, ['Total (Direct + TV + Reporter)', $report['total']]);
$writeCsv($out, []);

// Section 2: Stories per User (active accounts)
$writeCsv($out, ['2. STORIES PER USER (ACTIVE ACCOUNTS)']);
$writeCsv($out, []);

// 1. Direct News source
$directUsers = $report['groups']['Direct'] ?? [];
$directTotals = $report['group_totals']['Direct'] ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$writeCsv($out, ['Direct News source']);
$writeCsv($out, ['User', 'Stories', 'Web stories', 'Total']);
foreach ($directUsers as $u) {
    $writeCsv($out, [$u['name'], $u['stories'], $u['web_stories'], $u['total']]);
}
$writeCsv($out, ['Total', $directTotals['stories'], $directTotals['web_stories'], $directTotals['total']]);
$writeCsv($out, []);

// 2. TV News source
$tvTotals = $report['group_totals']['TV'] ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$writeCsv($out, ['TV News source']);
foreach ($report['tv_departments'] as $deptName => $deptData) {
    if (!empty($deptData['users'])) {
        $writeCsv($out, ['-- ' . $deptName . ' --']);
        $writeCsv($out, ['User', 'Stories', 'Web stories', 'Total']);
        foreach ($deptData['users'] as $u) {
            $writeCsv($out, [$u['name'], $u['stories'], $u['web_stories'], $u['total']]);
        }
    }
}
$writeCsv($out, ['Total (TV News source)', $tvTotals['stories'], $tvTotals['web_stories'], $tvTotals['total']]);
$writeCsv($out, []);

// 3. Reporter News source
$reporterUsers = $report['groups']['Reporter'] ?? [];
$reporterTotals = $report['group_totals']['Reporter'] ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$writeCsv($out, ['Reporter News source']);
$writeCsv($out, ['User', 'Stories', 'Web stories', 'Total']);
foreach ($reporterUsers as $u) {
    $writeCsv($out, [$u['name'], $u['stories'], $u['web_stories'], $u['total']]);
}
$writeCsv($out, ['Total', $reporterTotals['stories'], $reporterTotals['web_stories'], $reporterTotals['total']]);
$writeCsv($out, []);

fclose($out);
exit;
