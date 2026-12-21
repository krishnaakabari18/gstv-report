<?php
/**
 * GSTV Newsroom Reporting - CSV Export
 * Streams a UTF-8 CSV file with Direct DB Views + Google Analytics Combined.
 */

declare(strict_types=1);

require_once __DIR__ . '/ReportService.php';

$yesterday = date('Y-m-d', strtotime('-1 day'));

$filters = [
    'start_date' => !empty($_GET['start_date']) ? $_GET['start_date'] : $yesterday,
    'end_date'   => !empty($_GET['end_date'])   ? $_GET['end_date']   : $yesterday,
    'source_id'  => $_GET['source_id'] ?? 'all',
    'user_id'    => $_GET['user_id'] ?? 'all',
    'group_by'   => $_GET['group_by'] ?? 'user_source',
    'sort_by'    => $_GET['sort_by'] ?? 'source_priority',
    'date_field' => $_GET['date_field'] ?? 'published_at',
];

$service = new ReportService();
$data = $service->getReportData($filters);
$rows = $data['rows'];
$dates = $data['dates'];
$dateTotals = $data['date_totals'];
$summary = $data['summary'];

$filename = sprintf('GSTV_Report_%s_to_%s.csv', $filters['start_date'], $filters['end_date']);

header('Content-Type: text/csv; charset=utf-8');
header(sprintf('Content-Disposition: attachment; filename="%s"', $filename));
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

// UTF-8 BOM for Microsoft Excel
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

$writeCsv = static function ($handle, array $fields): void {
    fputcsv($handle, $fields, ',', '"', '\\');
};

// CSV Header info
$writeCsv($out, ['GSTV Newsroom Report - Direct DB + Google Analytics Combined']);
$writeCsv($out, ['Date Range', $filters['start_date'] . ' to ' . $filters['end_date']]);
$writeCsv($out, ['GA Integration', 'Active via google-analytics.json (' . ($summary['ga_service_email'] ?? 'service account') . ')']);
$writeCsv($out, ['Generated At', date('Y-m-d H:i:s')]);
$writeCsv($out, ['Total Dates Selected', count($dates)]);
$writeCsv($out, []); // Blank line

// Build Column Headers
$headers = [
    '#',
    'Staff User ID',
    'Staff User Name',
    'Staff User Email',
    'News Source ID',
    'News Source Name',
    'Stories',
    'Period Direct DB Views',
    'Period Google Views',
    'Total',
    'Period Min Views',
    'Period Max Views',
    'Period Avg Views',
    'Web Stories',
    'WS Direct DB Views',
    'WS Google Views',
    'WS Total Views',
    'WS Min Views',
    'WS Max Views',
    'All Total Views',
];

// Add columns per date: Stories, DB Views, GA Views, Combined Views, Min Views, Max Views
foreach ($dates as $dStr => $dInfo) {
    $lbl = $dInfo['label'] . ' (' . $dInfo['day'] . ')';
    $headers[] = $lbl . ' Stories';
    $headers[] = $lbl . ' DB Views';
    $headers[] = $lbl . ' Google Views';
    $headers[] = $lbl . ' Combined Views';
    $headers[] = $lbl . ' Min Views';
    $headers[] = $lbl . ' Max Views';
    $headers[] = $lbl . ' Web Stories';
    $headers[] = $lbl . ' WS Total Views';
}

$writeCsv($out, $headers);

// Data Rows
$idx = 1;
foreach ($rows as $row) {
    $line = [
        $idx++,
        $row['user_id'],
        $row['user_name'],
        $row['user_email'],
        $row['source_id'],
        $row['source_name'],
        $row['total_stories'],
        $row['db_views_total'],
        $row['ga_views_total'],
        $row['combined_views_total'],
        $row['min_views'],
        $row['max_views'],
        $row['avg_views'],
        $row['ws_count'] ?? 0,
        $row['ws_db_views_total'] ?? 0,
        $row['ws_ga_views_total'] ?? 0,
        $row['ws_combined_views_total'] ?? 0,
        $row['ws_min_views'] ?? 0,
        $row['ws_max_views'] ?? 0,
        $row['all_combined_views_total'] ?? $row['combined_views_total'],
    ];

    foreach ($dates as $dStr => $dInfo) {
        $d = $row['daily'][$dStr] ?? null;
        if ($d && ($d['stories'] > 0 || ($d['ws_count'] ?? 0) > 0)) {
            $line[] = $d['stories'];
            $line[] = $d['db_views'];
            $line[] = $d['ga_views'];
            $line[] = $d['total_views'];
            $line[] = $d['min_views'];
            $line[] = $d['max_views'];
            $line[] = $d['ws_count'] ?? 0;
            $line[] = $d['ws_total_views'] ?? 0;
        } else {
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
        }
    }

    $writeCsv($out, $line);
}

// Grand Totals Row
$totalsLine = [
    'TOTALS',
    '',
    $summary['distinct_users'] . ' Distinct Users',
    '',
    $summary['distinct_sources'] . ' Distinct Sources',
    '',
    $summary['total_stories'],
    $summary['db_views_total'],
    $summary['ga_views_total'],
    $summary['combined_views_total'],
    $summary['overall_min_views'],
    $summary['overall_max_views'],
    $summary['overall_avg_views'],
    $summary['total_web_stories'] ?? 0,
    $summary['ws_db_views_total'] ?? 0,
    $summary['ws_ga_views_total'] ?? 0,
    $summary['ws_combined_views_total'] ?? 0,
    $summary['ws_overall_min_views'] ?? 0,
    $summary['ws_overall_max_views'] ?? 0,
    $summary['all_combined_views_total'] ?? $summary['combined_views_total'],
];

foreach ($dates as $dStr => $dInfo) {
    $dt = $dateTotals[$dStr] ?? null;
    if ($dt) {
        $totalsLine[] = $dt['total_stories'];
        $totalsLine[] = $dt['db_views'];
        $totalsLine[] = $dt['ga_views'];
        $totalsLine[] = $dt['total_views'];
        $totalsLine[] = $dt['min_views'];
        $totalsLine[] = $dt['max_views'];
        $totalsLine[] = $dt['ws_count'] ?? 0;
        $totalsLine[] = $dt['ws_total_views'] ?? 0;
    } else {
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
    }
}

$writeCsv($out, $totalsLine);

fclose($out);
exit;
