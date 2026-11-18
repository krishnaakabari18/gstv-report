<?php
/**
 * GSTV Newsroom Reporting - Date-Wise Daily Report PDF Generator
 * Matches the layout:
 *  Page 1: Stories from Direct + TV + Reporter
 *  Section 2: Stories per User (active accounts) - Direct News source, TV News source, Reporter News source
 *  Heading "2. Stories per User (active accounts)" displayed ONLY once.
 */

declare(strict_types=1);

ini_set('memory_limit', '512M');
set_time_limit(180);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/DailyReportService.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$service = new DailyReportService();
$date = $_GET['date'] ?? $service->getDefaultDate();

// Validate date format YYYY-MM-DD
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $service->getDefaultDate();
}

$report = $service->getDailyReport($date);
$directUsers   = $report['groups']['Direct'] ?? [];
$tvUsers       = $report['groups']['TV'] ?? [];
$reporterUsers = $report['groups']['Reporter'] ?? [];

$groupTotals    = $report['group_totals'] ?? [];
$directTotals   = $groupTotals['Direct']   ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$tvTotals       = $groupTotals['TV']       ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$reporterTotals = $groupTotals['Reporter'] ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>GSTV daily report <?= htmlspecialchars($report['date']) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 12mm 14mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #111111;
            line-height: 1.35;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }

        /* Page 1 Main Header */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 3.5px solid #d6212b;
            padding-bottom: 8px;
            margin-bottom: 20px;
        }
        .header-title {
            font-size: 24px;
            font-weight: 800;
            color: #111111;
            line-height: 1.15;
            letter-spacing: -0.5px;
        }
        .header-meta {
            text-align: right;
            vertical-align: bottom;
            font-size: 12px;
            color: #4b5563;
            line-height: 1.4;
            padding-bottom: 2px;
        }

        /* Section Headings */
        h2.section-heading {
            font-size: 16.5px;
            font-weight: 700;
            color: #111111;
            margin: 0 0 12px 0;
            padding: 0;
        }
        h3.source-heading {
            font-size: 14px;
            font-weight: 700;
            color: #111111;
            margin: 16px 0 6px 0;
            padding: 0;
        }

        /* Tables */
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
            table-layout: fixed;
            page-break-inside: auto;
        }
        table.report-table thead {
            display: table-header-group;
        }
        table.report-table tr {
            page-break-inside: avoid;
        }
        table.report-table th {
            text-align: left;
            padding: 5px 8px;
            border-bottom: 1px solid #d1d5db;
            font-weight: 700;
            color: #111111;
            font-size: 12px;
        }
        table.report-table th.num {
            text-align: right;
        }
        table.report-table td {
            padding: 4px 8px;
            border-bottom: 1px solid #f3f4f6;
            vertical-align: middle;
            color: #1f2937;
            font-size: 11.5px;
        }
        table.report-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        table.report-table tr.total-row td {
            font-weight: 700;
            color: #000000;
            border-top: 1px solid #d1d5db;
            border-bottom: 1.5px solid #111111;
            padding: 5px 8px;
            font-size: 11.5px;
        }
        table.report-table tr.dept-header-row td {
            background-color: #f1f5f9;
            font-weight: 700;
            color: #0f172a;
            padding: 4.5px 8px;
            font-size: 11px;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            letter-spacing: 0.2px;
        }

        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>

    <!-- ================= PAGE 1 ================= -->
    <table class="header-table">
        <tr>
            <td style="width: 42%; vertical-align: bottom;">
                <div class="header-title">GSTV daily<br>report</div>
            </td>
            <td class="header-meta" style="width: 58%;">
                <div><?= htmlspecialchars($report['date_label']) ?> &middot; stories that went live on this day (India time) &middot; generated <?= htmlspecialchars($report['generated_at']) ?></div>
            </td>
        </tr>
    </table>

    <h2 class="section-heading">1. Stories from Direct + TV + Reporter</h2>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 75%;">News source</th>
                <th class="num" style="width: 25%;">Stories</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($report['sources'] as $src): ?>
                <tr>
                    <td><?= htmlspecialchars($src['name']) ?></td>
                    <td class="num"><?= number_format($src['count']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td>Total (Direct + TV + Reporter)</td>
                <td class="num"><?= number_format($report['total']) ?></td>
            </tr>
        </tbody>
    </table>

    <div class="page-break"></div>

    <!-- ================= SECTION 2: STORIES PER USER ================= -->
    <h2 class="section-heading">2. Stories per User (active accounts)</h2>

    <!-- 1. Direct News source -->
    <h3 class="source-heading" style="margin-top: 0;">Direct News source</h3>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 46%;">User</th>
                <th class="num" style="width: 18%;">Stories</th>
                <th class="num" style="width: 18%;">Web stories</th>
                <th class="num" style="width: 18%;">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($directUsers as $user): ?>
                <tr>
                    <td><?= htmlspecialchars($user['name']) ?></td>
                    <td class="num"><?= number_format($user['stories']) ?></td>
                    <td class="num"><?= number_format($user['web_stories']) ?></td>
                    <td class="num"><?= number_format($user['total']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td>Total</td>
                <td class="num"><?= number_format($directTotals['stories']) ?></td>
                <td class="num"><?= number_format($directTotals['web_stories']) ?></td>
                <td class="num"><?= number_format($directTotals['total']) ?></td>
            </tr>
        </tbody>
    </table>

    <!-- 2. TV News source -->
    <h3 class="source-heading">TV News source</h3>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 46%;">User</th>
                <th class="num" style="width: 18%;">Stories</th>
                <th class="num" style="width: 18%;">Web stories</th>
                <th class="num" style="width: 18%;">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($report['tv_departments'] as $deptName => $deptData): ?>
                <?php if (!empty($deptData['users'])): ?>
                    <tr class="dept-header-row">
                        <td colspan="4"><?= htmlspecialchars($deptName) ?></td>
                    </tr>
                    <?php foreach ($deptData['users'] as $user): ?>
                        <tr>
                            <td><?= htmlspecialchars($user['name']) ?></td>
                            <td class="num"><?= number_format($user['stories']) ?></td>
                            <td class="num"><?= number_format($user['web_stories']) ?></td>
                            <td class="num"><?= number_format($user['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <tr class="total-row">
                <td>Total</td>
                <td class="num"><?= number_format($tvTotals['stories']) ?></td>
                <td class="num"><?= number_format($tvTotals['web_stories']) ?></td>
                <td class="num"><?= number_format($tvTotals['total']) ?></td>
            </tr>
        </tbody>
    </table>

    <!-- 3. Reporter News source -->
    <h3 class="source-heading">Reporter News source</h3>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 46%;">User</th>
                <th class="num" style="width: 18%;">Stories</th>
                <th class="num" style="width: 18%;">Web stories</th>
                <th class="num" style="width: 18%;">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($reporterUsers as $user): ?>
                <tr>
                    <td><?= htmlspecialchars($user['name']) ?></td>
                    <td class="num"><?= number_format($user['stories']) ?></td>
                    <td class="num"><?= number_format($user['web_stories']) ?></td>
                    <td class="num"><?= number_format($user['total']) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td>Total</td>
                <td class="num"><?= number_format($reporterTotals['stories']) ?></td>
                <td class="num"><?= number_format($reporterTotals['web_stories']) ?></td>
                <td class="num"><?= number_format($reporterTotals['total']) ?></td>
            </tr>
        </tbody>
    </table>

</body>
</html>
<?php
$html = ob_get_clean();

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Helvetica');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Running header on pages 2 and onwards
$reportDate = $report['date'];
$canvas = $dompdf->getCanvas();
$canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($reportDate) {
    if ($pageNumber > 1) {
        $font = $fontMetrics->get_font('Helvetica', 'normal');
        $canvas->text(34, 20, 'GSTV daily report ' . $reportDate, $font, 8, [0.35, 0.35, 0.35]);
        $canvas->line(34, 32, 561, 32, [0.85, 0.85, 0.85], 0.75);
    }
});

$filename = sprintf('GSTV_daily_report_%s.pdf', $report['date']);
$isDownload = isset($_GET['download']) && $_GET['download'] === '1';

header('Content-Type: application/pdf');
header(sprintf('Content-Disposition: %s; filename="%s"', $isDownload ? 'attachment' : 'inline', $filename));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

echo $dompdf->output();
exit;
