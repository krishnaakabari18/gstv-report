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

// Extract filter parameters from GET request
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

// Chunk dates by 7 days for readable matrix tables in PDF
$dateChunks = array_chunk($dates, 7, true);

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>GSTV Newsroom Report</title>
    <style>
        @page {
            margin: 18px 18px 24px 18px;
            size: A4 landscape;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 9px;
            color: #1e293b;
            line-height: 1.25;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            border-bottom: 2px solid #b91c1c;
            padding-bottom: 5px;
        }
        .logo-title {
            font-size: 18px;
            font-weight: bold;
            color: #b91c1c;
            letter-spacing: 0.5px;
        }
        .report-subtitle {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .report-meta {
            text-align: right;
            font-size: 8.5px;
            color: #475569;
        }
        .meta-pill {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 2px 6px;
            margin-bottom: 2px;
            font-weight: 500;
            font-size: 8.5px;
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
            font-size: 7.5px;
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
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 6px;
            text-align: left;
            border: 1px solid #0f172a;
            vertical-align: middle;
        }
        .data-table td {
            padding: 4px 6px;
            border-bottom: 1px solid #cbd5e1;
            border-right: 1px solid #e2e8f0;
            border-left: 1px solid #e2e8f0;
            font-size: 9px;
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
            font-size: 9.5px;
            padding: 5px 6px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .badge {
            display: inline-block;
            padding: 2px 5px;
            border-radius: 2px;
            font-size: 8px;
            font-weight: 600;
        }
        .badge-tv { background-color: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .badge-direct { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-reporter { background-color: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff; }
        .badge-unassigned { background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }

        .min-highlight { color: #b45309; font-weight: 600; }
        .max-highlight { color: #047857; font-weight: 600; }
        .total-highlight { color: #1e3a8a; font-weight: bold; }

        .section-title {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 8px 0 4px 0;
            padding-bottom: 3px;
            border-bottom: 1.5px solid #cbd5e1;
        }

        .daily-box {
            text-align: center;
            line-height: 1.25;
            padding: 2px;
        }
        .daily-stories {
            font-weight: bold;
            color: #b91c1c;
            font-size: 10px;
        }
        .daily-min { color: #b45309; font-size: 8px; font-weight: 500; }
        .daily-max { color: #047857; font-size: 8px; font-weight: 500; }
        .daily-views { color: #1e3a8a; font-size: 7px; font-weight: bold; display: none; }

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
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 3%;" class="text-center">#</th>
                <th style="width: 25%;">Staff User</th>
                <th style="width: 12%;">News Source</th>
                <th class="text-right" style="width: 12%;">Stories</th>
                <th class="text-right" style="width: 75px; display: none;">Direct DB Views</th>
                <th class="text-right" style="width: 70px; display: none;">Google Views</th>
                <th class="text-right" style="width: 14%;">Total</th>
                <th class="text-right" style="width: 11%;">Min Views</th>
                <th class="text-right" style="width: 11%;">Max Views</th>
                <th class="text-right" style="width: 12%;">Avg Views</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="10" class="text-center" style="padding: 20px; color: #64748b;">
                        No stories found for the selected date range.
                    </td>
                </tr>
            <?php else: ?>
                <?php $idx = 1; foreach ($rows as $row): 
                    $badgeClass = match (strtolower(trim($row['source_name']))) {
                        'tv'       => 'badge-tv',
                        'direct'   => 'badge-direct',
                        'reporter' => 'badge-reporter',
                        default    => 'badge-unassigned',
                    };
                ?>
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
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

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
        $fixedFirst3 = 3 + 20 + 12; // 35%
        $equalDateColPct = number_format((100 - $fixedFirst3) / $numDays, 2, '.', '') . '%';
        ?>
        <div style="font-weight: bold; font-size: 11px; color: #b91c1c; margin: 8px 0 4px 0;">
            Period: <?= htmlspecialchars($firstDateLabel) ?> to <?= htmlspecialchars($lastDateLabel) ?>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 3%;" class="text-center">#</th>
                    <th style="width: 20%;">Staff User</th>
                    <th style="width: 12%;">News Source</th>
                    <?php foreach ($chunk as $dStr => $dInfo): ?>
                        <th class="text-center" style="width: <?= $equalDateColPct ?>;">
                            <div style="font-size: 9.5px; font-weight: bold;"><?= htmlspecialchars($dInfo['label']) ?></div>
                            <div style="font-weight: normal; font-size: 7.5px; opacity: 0.85; margin-top: 1px;"><?= $dInfo['day'] ?></div>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php $idx = 1; foreach ($rows as $row): 
                    $badgeClass = match (strtolower(trim($row['source_name']))) {
                        'tv'       => 'badge-tv',
                        'direct'   => 'badge-direct',
                        'reporter' => 'badge-reporter',
                        default    => 'badge-unassigned',
                    };
                ?>
                <tr>
                    <td class="text-center" style="color: #64748b;"><?= $idx++ ?></td>
                    <td><strong><?= htmlspecialchars($row['user_name']) ?></strong></td>
                    <td>
                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($row['source_name']) ?></span>
                    </td>
                    <?php foreach ($chunk as $dStr => $dInfo): 
                        $d = $row['daily'][$dStr] ?? null;
                        $hasStories = $d && $d['stories'] > 0;
                    ?>
                        <td class="text-center">
                            <?php if ($hasStories): ?>
                                <div class="daily-box">
                                    <span class="daily-stories"><?= $d['stories'] ?> st.</span><br>
                                    <span class="daily-min">Min: <?= number_format($d['min_views']) ?></span><br>
                                    <span class="daily-max">Max: <?= number_format($d['max_views']) ?></span>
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
                        $hasDt = $dt && $dt['total_stories'] > 0;
                    ?>
                        <td class="text-center">
                            <?php if ($hasDt): ?>
                                <div class="daily-box">
                                    <span class="daily-stories" style="color:#0f172a;"><?= number_format($dt['total_stories']) ?> st.</span><br>
                                    <span class="daily-min">Min: <?= number_format($dt['min_views']) ?></span><br>
                                    <span class="daily-max">Max: <?= number_format($dt['max_views']) ?></span>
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
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

// Add running footer with dynamic page numbers
$canvas = $dompdf->getCanvas();
$font = $dompdf->getFontMetrics()->get_font("Helvetica", "normal");
$canvas->page_text(745, 575, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 7, [0.4, 0.4, 0.4]);
$canvas->page_text(20, 575, "GSTV Newsroom Reporting System • DB + Google Analytics Combined • Confidential Report", $font, 7, [0.4, 0.4, 0.4]);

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
