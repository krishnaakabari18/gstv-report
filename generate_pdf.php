<?php
/**
 * GSTV Newsroom Reporting - PDF Generator
 * Combines Direct Database Views with Google Analytics Views (google-analytics.json).
 */

declare(strict_types=1);

ini_set('memory_limit', '512M');
set_time_limit(180);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/ReportService.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Extract filter parameters from GET request (default: yesterday)
$yesterday = date('Y-m-d', strtotime('-1 day'));

$filters = [
    'start_date' => !empty($_GET['start_date']) ? $_GET['start_date'] : $yesterday,
    'end_date'   => !empty($_GET['end_date'])   ? $_GET['end_date']   : $yesterday,
    'source_id'  => $_GET['source_id'] ?? 'all',
    'user_id'    => $_GET['user_id'] ?? 'all',
    'group_by'   => $_GET['group_by'] ?? 'user_source',
    'sort_by'    => $_GET['sort_by'] ?? 'source_priority',
    'date_field' => $_GET['date_field'] ?? 'published_at',
    'view_mode'  => $_GET['view_mode'] ?? 'daily',
];

$service = new ReportService();
$data = $service->getReportData($filters);
$rows = $data['rows'];
$dates = $data['dates'];
$dateTotals = $data['date_totals'];
$summary = $data['summary'];

// Human-friendly labels for applied filters
$sourceName = 'All News Sources';
if ($filters['source_id'] === 'unassigned' || $filters['source_id'] === 'null' || $filters['source_id'] === '0') {
    $sourceName = 'Unassigned / Direct (No Source)';
} elseif ($filters['source_id'] !== 'all' && is_numeric($filters['source_id'])) {
    foreach ($service->getNewsSources() as $ns) {
        if ((int)$ns['id'] === (int)$filters['source_id']) {
            $sourceName = $ns['name'];
            break;
        }
    }
}

$userName = 'All Users';
if ($filters['user_id'] !== 'all' && is_numeric($filters['user_id'])) {
    foreach ($service->getUsers() as $u) {
        if ((int)$u['id'] === (int)$filters['user_id']) {
            $userName = $u['name'] . ' (' . $u['email'] . ')';
            break;
        }
    }
}

$generatedAt = date('d M Y, h:i A');
$dateRangeLabel = date('d M Y', strtotime($filters['start_date'])) . ' to ' . date('d M Y', strtotime($filters['end_date']));

// Chunk dates by 4 days for readable matrix tables in A4 portrait PDF
$dateChunks = array_chunk($dates, 4, true);

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>GSTV Newsroom Report</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 7mm 13mm 7mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            line-height: 1.3;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            border-bottom: 2.5px solid #b91c1c;
            padding-bottom: 5px;
        }
        .logo-title {
            font-size: 20px;
            font-weight: bold;
            color: #b91c1c;
            letter-spacing: 0.3px;
        }
        .report-subtitle {
            font-size: 11px;
            color: #475569;
            margin-top: 2px;
        }
        .report-meta {
            text-align: right;
            font-size: 10px;
            color: #475569;
        }
        .meta-pill {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 2.5px 7px;
            margin-bottom: 2px;
            font-weight: 500;
            font-size: 10px;
        }

        /* KPI cards summary */
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            table-layout: fixed;
        }
        .kpi-cell {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            text-align: center;
            border-radius: 3px;
            width: 16.66%;
        }
        .kpi-value {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 1px;
        }
        .kpi-label {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
            font-weight: bold;
        }

        /* Main Data Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            table-layout: fixed;
        }
        .data-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 4px;
            text-align: left;
            border: 1px solid #0f172a;
            vertical-align: middle;
        }
        .data-table td {
            padding: 4.5px 4px;
            border-bottom: 1px solid #cbd5e1;
            border-right: 1px solid #e2e8f0;
            border-left: 1px solid #e2e8f0;
            font-size: 10.5px;
            vertical-align: middle;
        }
        .data-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .data-table tr.total-row td {
            background-color: #e2e8f0;
            font-weight: bold;
            border-top: 2px solid #0f172a;
            border-bottom: 2px solid #0f172a;
            font-size: 11px;
            padding: 5px 4px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .badge {
            display: inline-block;
            padding: 2.5px 5px;
            border-radius: 2px;
            font-size: 9.5px;
            font-weight: 600;
        }
        .badge-tv { background-color: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .badge-direct { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-reporter { background-color: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff; }
        .badge-unassigned { background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }

        .min-highlight { color: #b45309; font-weight: 600; }
        .max-highlight { color: #047857; font-weight: 600; }
        .total-highlight { color: #1e3a8a; font-weight: bold; }
        .ws-highlight { color: #6b21a8; font-weight: bold; }
        .all-total-highlight { color: #0f172a; font-weight: bold; background-color: #eef2ff; }

        /* Section 1 Summary Table compact widths for 13 A4 Portrait columns */
        .summary-table th {
            font-size: 9.5px;
            padding: 5px 2.5px;
            letter-spacing: 0.1px;
        }
        .summary-table td {
            font-size: 10px;
            padding: 4.5px 2.5px;
        }
        .summary-table tr.total-row td {
            font-size: 10px;
            padding: 5px 2.5px;
        }
        .summary-table .badge {
            font-size: 8.5px;
            padding: 2px 4px;
        }

        .section-title {
            font-size: 13.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 8px 0 5px 0;
            padding-bottom: 3px;
            border-bottom: 1.5px solid #cbd5e1;
        }

        .daily-box {
            text-align: center;
            line-height: 1.25;
            padding: 1px;
        }
        .daily-stories {
            font-weight: bold;
            color: #b91c1c;
            font-size: 11.5px;
        }
        .daily-min { color: #b45309; font-size: 9px; font-weight: 500; }
        .daily-max { color: #047857; font-size: 9px; font-weight: 500; }
        .daily-ws {
            color: #6b21a8;
            font-size: 8.5px;
            font-weight: 600;
            margin-top: 2px;
            padding-top: 2px;
            border-top: 1px dashed #d8b4fe;
        }
        .daily-views { color: #1e3a8a; font-size: 7.5px; font-weight: bold; display: none; }
        .dept-header-row td {
            background-color: #f1f5f9;
            font-weight: bold;
            font-size: 11px;
            color: #1e293b;
            padding: 4.5px 5px;
            border-top: 1.5px solid #cbd5e1;
            border-bottom: 1.5px solid #cbd5e1;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>

    <!-- Header Section -->
    <table class="header-table">
        <tr>
            <td style="vertical-align: middle; width: 55%;">
                <div class="logo-title">GSTV NEWSROOM PERFORMANCE REPORT</div>
                <!-- <div class="report-subtitle">Direct DB Views + Google Analytics (google-analytics.json) Combined Report</div> -->
            </td>
            <td class="report-meta" style="vertical-align: middle; width: 45%;">
                <div><span class="meta-pill">Date Range: <strong><?= htmlspecialchars($dateRangeLabel) ?></strong></span></div>
                <div>
                    <span class="meta-pill">Source: <strong><?= htmlspecialchars($sourceName) ?></strong></span>
                    <span class="meta-pill">User: <strong><?= htmlspecialchars($userName) ?></strong></span>
                </div>
                <!-- <div style="margin-top: 1px;">Generated: <?= htmlspecialchars($generatedAt) ?> | GA: <?= htmlspecialchars($summary['ga_service_email'] ?? 'Active') ?></div> -->
            </td>
        </tr>
    </table>

    <!-- KPI Summary Section -->
    <!-- <table class="kpi-table">
        <tr>
            <td class="kpi-cell">
                <div class="kpi-label">Total Stories</div>
                <div class="kpi-value" style="color: #b91c1c;"><?= number_format($summary['total_stories']) ?></div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Direct DB Views</div>
                <div class="kpi-value" style="color: #1d4ed8;"><?= number_format($summary['db_views_total']) ?></div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Google Views</div>
                <div class="kpi-value" style="color: #d97706;"><?= number_format($summary['ga_views_total']) ?></div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Combined Total Views</div>
                <div class="kpi-value total-highlight"><?= number_format($summary['combined_views_total']) ?></div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Lowest View</div>
                <div class="kpi-value min-highlight"><?= number_format($summary['overall_min_views']) ?></div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-label">Highest View</div>
                <div class="kpi-value max-highlight"><?= number_format($summary['overall_max_views']) ?></div>
            </td>
        </tr>
    </table> -->

    <!-- Section 1: Overall Summary Table -->
    <div class="section-title">1. Overall Performance Summary (<?= htmlspecialchars($dateRangeLabel) ?>)</div>
    <table class="data-table summary-table">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 18%;">Staff User</th>
                <th style="width: 8.5%;">Source</th>
                <th class="text-right" style="width: 6.5%;">Stories</th>
                <th class="text-right" style="width: 75px; display: none;">Direct DB Views</th>
                <th class="text-right" style="width: 70px; display: none;">Google Views</th>
                <th class="text-right" style="width: 9.5%;">Total</th>
                <th class="text-right" style="width: 6%;">Min</th>
                <th class="text-right" style="width: 6.5%;">Max</th>
                <th class="text-right" style="width: 6.5%;">Avg</th>
                <th class="text-right" style="width: 5.5%; background-color: #3b0764;">Web St.</th>
                <th class="text-right" style="width: 70px; display: none;">WS DB Views</th>
                <th class="text-right" style="width: 70px; display: none;">WS GA Views</th>
                <th class="text-right" style="width: 8%; background-color: #3b0764;">WS Total</th>
                <th class="text-right" style="width: 6%;">WS Min</th>
                <th class="text-right" style="width: 6%;">WS Max</th>
                <th class="text-right" style="width: 10%; background-color: #1e1b4b;">All Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="17" class="text-center" style="padding: 20px; color: #64748b;">
                        No stories found for the selected date range.
                    </td>
                </tr>
            <?php else: ?>
                <?php 
                $idx = 1; 
                $currentDept = null;
                foreach ($rows as $row): 
                    $badgeClass = match (strtolower(trim($row['source_name']))) {
                        'tv'       => 'badge-tv',
                        'direct'   => 'badge-direct',
                        'reporter' => 'badge-reporter',
                        default    => 'badge-unassigned',
                    };
                    $dept = $row['department'] ?? null;
                    if ($dept !== null && $dept !== $currentDept):
                        $currentDept = $dept;
                ?>
                <tr class="dept-header-row">
                    <td colspan="17">
                        <?= htmlspecialchars($dept) ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td class="text-center" style="color: #64748b;"><?= $idx++ ?></td>
                    <td><strong><?= htmlspecialchars($row['user_name']) ?></strong></td>
                    <td>
                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($row['source_name']) ?></span>
                    </td>
                    <td class="text-right"><strong><?= number_format($row['total_stories']) ?></strong></td>
                    <td class="text-right" style="color: #1d4ed8; font-weight: 500; display: none;"><?= number_format($row['db_views_total']) ?></td>
                    <td class="text-right" style="color: #b45309; font-weight: 500; display: none;"><?= number_format($row['ga_views_total']) ?></td>
                    <td class="text-right total-highlight"><?= number_format($row['combined_views_total']) ?></td>
                    <td class="text-right min-highlight"><?= number_format($row['min_views']) ?></td>
                    <td class="text-right max-highlight"><?= number_format($row['max_views']) ?></td>
                    <td class="text-right" style="color: #475569;"><?= number_format($row['avg_views'], 1) ?></td>
                    <td class="text-right ws-highlight"><?= number_format($row['ws_count'] ?? 0) ?></td>
                    <td class="text-right" style="color: #1d4ed8; font-weight: 500; display: none;"><?= number_format($row['ws_db_views_total'] ?? 0) ?></td>
                    <td class="text-right" style="color: #b45309; font-weight: 500; display: none;"><?= number_format($row['ws_ga_views_total'] ?? 0) ?></td>
                    <td class="text-right ws-highlight"><?= number_format($row['ws_combined_views_total'] ?? 0) ?></td>
                    <td class="text-right min-highlight"><?= number_format($row['ws_min_views'] ?? 0) ?></td>
                    <td class="text-right max-highlight"><?= number_format($row['ws_max_views'] ?? 0) ?></td>
                    <td class="text-right all-total-highlight"><?= number_format($row['all_combined_views_total'] ?? $row['combined_views_total']) ?></td>
                </tr>
                <?php endforeach; ?>

                <tr class="total-row">
                    <td colspan="3" class="text-right">GRAND TOTALS:</td>
                    <td class="text-right"><?= number_format($summary['total_stories']) ?></td>
                    <td class="text-right" style="color: #1d4ed8; display: none;"><?= number_format($summary['db_views_total']) ?></td>
                    <td class="text-right" style="color: #b45309; display: none;"><?= number_format($summary['ga_views_total']) ?></td>
                    <td class="text-right total-highlight"><?= number_format($summary['combined_views_total']) ?></td>
                    <td class="text-right min-highlight"><?= number_format($summary['overall_min_views']) ?></td>
                    <td class="text-right max-highlight"><?= number_format($summary['overall_max_views']) ?></td>
                    <td class="text-right"><?= number_format($summary['overall_avg_views'], 1) ?></td>
                    <td class="text-right ws-highlight"><?= number_format($summary['total_web_stories'] ?? 0) ?></td>
                    <td class="text-right" style="color: #1d4ed8; display: none;"><?= number_format($summary['ws_db_views_total'] ?? 0) ?></td>
                    <td class="text-right" style="color: #b45309; display: none;"><?= number_format($summary['ws_ga_views_total'] ?? 0) ?></td>
                    <td class="text-right ws-highlight"><?= number_format($summary['ws_combined_views_total'] ?? 0) ?></td>
                    <td class="text-right min-highlight"><?= number_format($summary['ws_overall_min_views'] ?? 0) ?></td>
                    <td class="text-right max-highlight"><?= number_format($summary['ws_overall_max_views'] ?? 0) ?></td>
                    <td class="text-right" style="color: #0f172a;"><?= number_format($summary['all_combined_views_total'] ?? $summary['combined_views_total']) ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if (($filters['view_mode'] ?? 'daily') !== 'summary'): ?>
    <div class="page-break"></div>

    <!-- Section 2: Date-Wise Daily Breakdown Tables -->
    <div class="section-title">2. Date-Wise Daily Breakdown (Stories &bull; Min &bull; Max)</div>

    <?php 
    $chunkIndex = 1;
    foreach ($dateChunks as $chunk): 
        $firstDateLabel = reset($chunk)['label'];
        $lastDateLabel  = end($chunk)['label'];
    ?>
        <?php 
        $numDays = count($chunk);
        $fixedFirst3 = 4 + 24 + 12; // 40%
        $equalDateColPct = number_format((100 - $fixedFirst3) / $numDays, 2, '.', '') . '%';
        ?>
        <div style="font-weight: bold; font-size: 11.5px; color: #b91c1c; margin: 8px 0 4px 0;">
            Period: <?= htmlspecialchars($firstDateLabel) ?> to <?= htmlspecialchars($lastDateLabel) ?>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 4%;" class="text-center">#</th>
                    <th style="width: 24%;">Staff User</th>
                    <th style="width: 12%;">News Source</th>
                    <?php foreach ($chunk as $dStr => $dInfo): ?>
                        <th class="text-center" style="width: <?= $equalDateColPct ?>;">
                            <div style="font-size: 10px; font-weight: bold;"><?= htmlspecialchars($dInfo['label']) ?></div>
                            <div style="font-weight: normal; font-size: 8px; opacity: 0.85; margin-top: 1px;"><?= $dInfo['day'] ?></div>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php 
                $idx = 1; 
                $currentDept = null;
                foreach ($rows as $row): 
                    $badgeClass = match (strtolower(trim($row['source_name']))) {
                        'tv'       => 'badge-tv',
                        'direct'   => 'badge-direct',
                        'reporter' => 'badge-reporter',
                        default    => 'badge-unassigned',
                    };
                    $dept = $row['department'] ?? null;
                    if ($dept !== null && $dept !== $currentDept):
                        $currentDept = $dept;
                ?>
                <tr class="dept-header-row">
                    <td colspan="<?= 3 + count($chunk) ?>">
                        <?= htmlspecialchars($dept) ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td class="text-center" style="color: #64748b;"><?= $idx++ ?></td>
                    <td><strong><?= htmlspecialchars($row['user_name']) ?></strong></td>
                    <td>
                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($row['source_name']) ?></span>
                    </td>
                    <?php foreach ($chunk as $dStr => $dInfo): 
                        $d = $row['daily'][$dStr] ?? null;
                        $hasStories = $d && $d['stories'] > 0;
                        $hasWs = $d && ($d['ws_count'] ?? 0) > 0;
                    ?>
                        <td class="text-center">
                            <?php if ($hasStories || $hasWs): ?>
                                <div class="daily-box">
                                    <?php if ($hasStories): ?>
                                        <span class="daily-stories"><?= $d['stories'] ?> st.</span><br>
                                        <span class="daily-min">Min: <?= number_format($d['min_views']) ?></span><br>
                                        <span class="daily-max">Max: <?= number_format($d['max_views']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($hasWs): ?>
                                        <div class="daily-ws">
                                            WS: <?= $d['ws_count'] ?> (<?= number_format($d['ws_total_views']) ?>)<br>
                                            <span style="color:#b45309;">Min: <?= number_format($d['ws_min_views']) ?></span> | <span style="color:#047857;">Max: <?= number_format($d['ws_max_views']) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <!-- Hidden total views in PDF (hide only not remove) -->
                                    <span class="daily-views" style="display: none;"><?= number_format($d['total_views']) ?> <span style="font-size:5.5px;color:#64748b;font-weight:normal;display:none;">(<?= number_format($d['db_views']) ?>+<?= number_format($d['ga_views']) ?>)</span></span>
                                </div>
                            <?php else: ?>
                                <span style="color: #cbd5e1;">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>

                <!-- Totals Row for this chunk -->
                <tr class="total-row">
                    <td colspan="3" class="text-right">DATE TOTALS:</td>
                    <?php foreach ($chunk as $dStr => $dInfo): 
                        $dt = $dateTotals[$dStr] ?? null;
                        $hasDt = $dt && ($dt['total_stories'] > 0 || ($dt['ws_count'] ?? 0) > 0);
                    ?>
                        <td class="text-center">
                            <?php if ($hasDt): ?>
                                <div class="daily-box">
                                    <?php if ($dt['total_stories'] > 0): ?>
                                        <span class="daily-stories" style="color:#0f172a;"><?= number_format($dt['total_stories']) ?> st.</span><br>
                                        <span class="daily-min">Min: <?= number_format($dt['min_views']) ?></span><br>
                                        <span class="daily-max">Max: <?= number_format($dt['max_views']) ?></span>
                                    <?php endif; ?>
                                    <?php if (($dt['ws_count'] ?? 0) > 0): ?>
                                        <div class="daily-ws">WS: <?= number_format($dt['ws_count']) ?> (<?= number_format($dt['ws_total_views']) ?>)</div>
                                    <?php endif; ?>
                                    <!-- Hidden daily views in PDF (hide only not remove) -->
                                    <span class="daily-views" style="display: none;"><?= number_format($dt['total_views']) ?></span>
                                </div>
                            <?php else: ?>
                                <span style="color: #94a3b8;">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>

        <?php if ($chunkIndex < count($dateChunks)): ?>
            <div class="page-break"></div>
        <?php endif; ?>
    <?php 
        $chunkIndex++;
    endforeach; 
    ?>
    <?php endif; ?>

</body>
</html>
<?php
$html = ob_get_clean();

// Configure Dompdf
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Helvetica');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Add running footer with dynamic page numbers (A4 portrait: 595.28 x 841.89 pt)
$canvas = $dompdf->getCanvas();
$font = $dompdf->getFontMetrics()->get_font("Helvetica", "normal");
$canvas->page_text(505, 818, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 8, [0.4, 0.4, 0.4]);
$canvas->page_text(25, 818, "GSTV Newsroom Reporting System • DB + Google Analytics Combined • Confidential Report", $font, 8, [0.4, 0.4, 0.4]);

// Output filename
$filename = sprintf('GSTV_Report_%s_to_%s.pdf', $filters['start_date'], $filters['end_date']);

// Download or inline view
$isDownload = isset($_GET['download']) && $_GET['download'] === '1';

header('Content-Type: application/pdf');
header(sprintf('Content-Disposition: %s; filename="%s"', $isDownload ? 'attachment' : 'inline', $filename));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

echo $dompdf->output();
exit;
