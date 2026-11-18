<?php
/**
 * GSTV Newsroom Reporting - CSV Export
 * Streams a UTF-8 CSV file with Direct DB Views + Google Analytics Combined.
 */

declare(strict_types=1);

require_once __DIR__ . '/ReportService.php';

$filters = [
    'start_date' => $_GET['start_date'] ?? '2026-10-01',
    'end_date'   => $_GET['end_date'] ?? date('Y-m-d'),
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

// CSV Header info
fputcsv($out, ['GSTV Newsroom Report - Direct DB + Google Analytics Combined']);
fputcsv($out, ['Date Range', $filters['start_date'] . ' to ' . $filters['end_date']]);
fputcsv($out, ['GA Integration', 'Active via google-analytics.json (' . ($summary['ga_service_email'] ?? 'service account') . ')']);
fputcsv($out, ['Generated At', date('Y-m-d H:i:s')]);
fputcsv($out, ['Total Dates Selected', count($dates)]);
fputcsv($out, []); // Blank line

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
}

fputcsv($out, $headers);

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
    ];

    foreach ($dates as $dStr => $dInfo) {
        $d = $row['daily'][$dStr] ?? null;
        if ($d && $d['stories'] > 0) {
            $line[] = $d['stories'];
            $line[] = $d['db_views'];
            $line[] = $d['ga_views'];
            $line[] = $d['total_views'];
            $line[] = $d['min_views'];
            $line[] = $d['max_views'];
        } else {
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
            $line[] = 0;
        }
    }

    fputcsv($out, $line);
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
    } else {
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
        $totalsLine[] = 0;
    }
}

fputcsv($out, $totalsLine);

fclose($out);
exit;
