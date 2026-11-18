<?php
/**
 * GSTV Newsroom Reporting - Date-Wise Daily Report
 * Web view with interactive date picker, quick navigation, print/save-as-PDF, and Dompdf download.
 */

declare(strict_types=1);

require_once __DIR__ . '/DailyReportService.php';

$service = new DailyReportService();
$defaultDate = $service->getDefaultDate();
$date = $_GET['date'] ?? $defaultDate;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = $defaultDate;
}

$report = $service->getDailyReport($date);

$directUsers   = $report['groups']['Direct'] ?? [];
$tvUsers       = $report['groups']['TV'] ?? [];
$reporterUsers = $report['groups']['Reporter'] ?? [];

$groupTotals    = $report['group_totals'] ?? [];
$directTotals   = $groupTotals['Direct']   ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$tvTotals       = $groupTotals['TV']       ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];
$reporterTotals = $groupTotals['Reporter'] ?? ['stories' => 0, 'web_stories' => 0, 'total' => 0];

// Calculate previous & next dates for quick navigation
$tz = new DateTimeZone('Asia/Kolkata');
$currentDt = new DateTimeImmutable($date, $tz);
$prevDate = $currentDt->modify('-1 day')->format('Y-m-d');
$nextDate = $currentDt->modify('+1 day')->format('Y-m-d');
$todayDate = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
$yesterdayDate = (new DateTimeImmutable('yesterday', $tz))->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GSTV daily report <?= htmlspecialchars($report['date']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: "Noto Sans Gujarati", "Anek Gujarati", "Nirmala UI", "Shruti", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: #111111;
            background-color: #f8fafc;
        }

        .report-paper {
            background: #ffffff;
            max-width: 960px;
            margin: 24px auto;
            padding: 36px 44px;
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            border-radius: 8px;
        }

        /* Running header on printed pages */
        .page-running-header {
            display: none;
            font-size: 11px;
            color: #4b5563;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 6px;
            margin-bottom: 18px;
        }

        /* Screen dividers for simulated pages */
        .screen-page-divider {
            border-top: 2px dashed #cbd5e1;
            margin: 36px 0 28px 0;
            position: relative;
            text-align: center;
        }
        .screen-page-divider span {
            background: #ffffff;
            color: #94a3b8;
            font-size: 11px;
            font-weight: 600;
            padding: 0 12px;
            position: relative;
            top: -9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        table.report-table th {
            text-align: left;
            padding: 8px 10px;
            border-bottom: 1px solid #d1d5db;
            font-weight: 600;
            color: #111111;
            white-space: nowrap;
        }
        table.report-table th.num {
            text-align: right;
        }
        table.report-table td {
            padding: 8px 10px;
            border-bottom: 1px solid #f3f4f6;
            vertical-align: top;
            color: #1f2937;
        }
        table.report-table td.num {
            text-align: right;
            font-variant-numeric: tabular-nums;
        }
        table.report-table tr.total-row td {
            font-weight: 700;
            color: #000000;
            border-bottom: 1px solid #e5e7eb;
            padding: 10px 10px;
        }
        table.report-table tr.zero-story-row {
            opacity: 0.65;
        }

        /* Print formatting to match PDF exactly */
        @media print {
            @page {
                size: A4 portrait;
                margin: 14mm 12mm;
            }
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .report-paper {
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
                border-radius: 0 !important;
            }
            .screen-page-divider {
                display: none !important;
            }
            .page-running-header {
                display: block !important;
            }
            .print-page-break {
                page-break-before: always !important;
                break-before: page !important;
            }
            tr {
                break-inside: avoid;
            }
            thead {
                display: table-header-group;
            }
        }
    </style>
</head>
<body>

    <!-- TOP NAVIGATION & TOOLBAR (Hidden on print) -->
    <header class="no-print bg-slate-900 border-b border-slate-800 text-white sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-14">
                <div class="flex items-center space-x-3">
                    <div class="bg-red-600 text-white font-black text-sm px-2 py-0.5 rounded tracking-wider">GSTV</div>
                    <span class="font-bold text-slate-100 text-sm hidden sm:inline">Newsroom Reports</span>
                </div>

                <!-- Navigation Tabs -->
                <nav class="flex space-x-1 sm:space-x-2">
                    <a href="index.php" class="px-3 py-1.5 rounded-md text-xs font-medium text-slate-300 hover:text-white hover:bg-slate-800 transition">
                        Performance Report (Multi-Date)
                    </a>
                    <a href="daily_report.php" class="px-3 py-1.5 rounded-md text-xs font-medium bg-red-600 text-white font-semibold">
                        Daily Report (Date-Wise)
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- FILTER TOOLBAR (Hidden on print) -->
    <div class="no-print bg-white border-b border-slate-200 shadow-sm py-3 sticky top-14 z-40">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 flex flex-wrap items-center justify-between gap-3">
            <!-- Date Filter Form -->
            <form method="GET" action="daily_report.php" class="flex flex-wrap items-center gap-2">
                <label for="date-input" class="text-xs font-bold text-slate-700">Select Date:</label>
                <div class="flex items-center gap-1">
                    <a href="daily_report.php?date=<?= $prevDate ?>" title="Previous Day (<?= $prevDate ?>)" class="p-1.5 bg-slate-100 hover:bg-slate-200 rounded text-slate-700 text-xs font-semibold">
                        &larr; Prev
                    </a>
                    <input id="date-input" type="date" name="date" value="<?= htmlspecialchars($report['date']) ?>" max="<?= $todayDate ?>"
                           class="border border-slate-300 rounded px-2.5 py-1 text-xs text-slate-800 font-medium focus:ring-1 focus:ring-red-500 focus:border-red-500">
                    <a href="daily_report.php?date=<?= $nextDate ?>" title="Next Day (<?= $nextDate ?>)" class="p-1.5 bg-slate-100 hover:bg-slate-200 rounded text-slate-700 text-xs font-semibold">
                        Next &rarr;
                    </a>
                </div>

                <div class="flex items-center gap-1 ml-1">
                    <a href="daily_report.php?date=<?= $yesterdayDate ?>" class="px-2 py-1 text-xs rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 <?= $date === $yesterdayDate ? 'border-red-500 text-red-600 font-bold bg-red-50' : '' ?>">
                        Yesterday
                    </a>
                    <a href="daily_report.php?date=<?= $todayDate ?>" class="px-2 py-1 text-xs rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 <?= $date === $todayDate ? 'border-red-500 text-red-600 font-bold bg-red-50' : '' ?>">
                        Today
                    </a>
                </div>

                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold px-3 py-1.5 rounded transition ml-1">
                    View
                </button>
            </form>

            <!-- Export & Action Buttons -->
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold px-3 py-1.5 rounded shadow-sm transition">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print / Save as PDF
                </button>

                <a href="generate_daily_pdf.php?date=<?= urlencode($report['date']) ?>&download=1" class="inline-flex items-center gap-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold px-3 py-1.5 rounded shadow-sm transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download PDF
                </a>

                <a href="export_daily_csv.php?date=<?= urlencode($report['date']) ?>" class="inline-flex items-center gap-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold px-2.5 py-1.5 rounded border border-slate-300 transition" title="Export as CSV">
                    CSV
                </a>
            </div>
        </div>
    </div>

    <!-- MAIN REPORT DOCUMENT -->
    <main class="report-paper">

        <!-- ================= PAGE 1: HEADER & SECTION 1 ================= -->
        <header class="flex flex-col sm:flex-row sm:items-baseline justify-between border-b-[3.5px] border-[#d6212b] pb-2.5 mb-5 gap-2">
            <div>
                <h1 class="text-2xl sm:text-[26px] font-extrabold text-slate-950 tracking-tight leading-tight">
                    GSTV daily<br class="hidden sm:inline"> report
                </h1>
            </div>
            <div class="sm:text-right text-xs sm:text-[13px] text-slate-600">
                <p class="m-0 leading-relaxed">
                    <?= htmlspecialchars($report['date_label']) ?> &middot; stories that went live on this day (India time) &middot; generated <?= htmlspecialchars($report['generated_at']) ?>
                </p>
            </div>
        </header>

        <!-- Section 1: Stories from Direct + TV + Reporter -->
        <section class="mb-7">
            <h2 class="text-[17px] font-bold text-slate-950 mb-3">
                1. Stories from Direct + TV + Reporter
            </h2>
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
            <?php if (!empty($report['other_count'])): ?>
                <p class="text-xs text-slate-400 mt-2">
                    <?= $report['other_count'] ?> more <?= $report['other_count'] === 1 ? 'story' : 'stories' ?> from other/unassigned source.
                </p>
            <?php endif; ?>
        </section>

        <!-- Screen-only divider to indicate Page 2 break -->
        <div class="screen-page-divider"><span>Page 2 (Direct & Reporter)</span></div>

        <!-- ================= SECTION 2: STORIES PER USER ================= -->
        <div class="print-page-break">
            <div class="page-running-header">GSTV daily report <?= htmlspecialchars($report['date']) ?></div>

            <section class="mb-7">
                <h2 class="text-[17px] font-bold text-slate-950 mb-3">
                    2. Stories per User (active accounts)
                </h2>

                <!-- 1. Direct News Source Table -->
                <div class="mb-6">
                    <h3 class="text-[15px] font-bold text-slate-950 mb-2">Direct News source</h3>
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
                            <?php if (empty($directUsers)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-slate-400">No active Direct users found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($directUsers as $user): ?>
                                    <tr class="<?= $user['total'] === 0 ? 'zero-story-row' : '' ?>">
                                        <td><?= htmlspecialchars($user['name']) ?></td>
                                        <td class="num"><?= number_format($user['stories']) ?></td>
                                        <td class="num"><?= number_format($user['web_stories']) ?></td>
                                        <td class="num font-semibold text-slate-900"><?= number_format($user['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="total-row bg-slate-50 font-bold border-t border-slate-300">
                                    <td class="font-bold text-slate-950">Total</td>
                                    <td class="num font-bold text-slate-950"><?= number_format($directTotals['stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($directTotals['web_stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($directTotals['total']) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 2. TV News Source Table -->
                <div class="mb-6">
                    <h3 class="text-[15px] font-bold text-slate-950 mb-2">TV News source</h3>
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
                            <?php if (empty($report['tv_departments'])): ?>
                                <tr><td colspan="4" class="text-center py-4 text-slate-400">No active TV users found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($report['tv_departments'] as $deptName => $deptData): ?>
                                    <?php if (!empty($deptData['users'])): ?>
                                        <tr class="bg-slate-100 border-y border-slate-300 font-bold">
                                            <td colspan="4" class="py-1 px-2.5 text-xs font-bold text-slate-800 tracking-wide">
                                                <?= htmlspecialchars($deptName) ?>
                                            </td>
                                        </tr>
                                        <?php foreach ($deptData['users'] as $user): ?>
                                            <tr class="<?= $user['total'] === 0 ? 'zero-story-row' : '' ?>">
                                                <td><?= htmlspecialchars($user['name']) ?></td>
                                                <td class="num"><?= number_format($user['stories']) ?></td>
                                                <td class="num"><?= number_format($user['web_stories']) ?></td>
                                                <td class="num font-semibold text-slate-900"><?= number_format($user['total']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <tr class="total-row bg-slate-50 font-bold border-t border-slate-300">
                                    <td class="font-bold text-slate-950">Total</td>
                                    <td class="num font-bold text-slate-950"><?= number_format($tvTotals['stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($tvTotals['web_stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($tvTotals['total']) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- 3. Reporter News Source Table -->
                <div class="mb-4">
                    <h3 class="text-[15px] font-bold text-slate-950 mb-2">Reporter News source</h3>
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
                            <?php if (empty($reporterUsers)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-slate-400">No active Reporter users found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($reporterUsers as $user): ?>
                                    <tr class="<?= $user['total'] === 0 ? 'zero-story-row' : '' ?>">
                                        <td><?= htmlspecialchars($user['name']) ?></td>
                                        <td class="num"><?= number_format($user['stories']) ?></td>
                                        <td class="num"><?= number_format($user['web_stories']) ?></td>
                                        <td class="num font-semibold text-slate-900"><?= number_format($user['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="total-row bg-slate-50 font-bold border-t border-slate-300">
                                    <td class="font-bold text-slate-950">Total</td>
                                    <td class="num font-bold text-slate-950"><?= number_format($reporterTotals['stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($reporterTotals['web_stories']) ?></td>
                                    <td class="num font-bold text-slate-950"><?= number_format($reporterTotals['total']) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

    </main>

    <footer class="no-print text-center text-xs text-slate-400 py-6">
        GSTV Newsroom Reporting System &bull; Confidential Internal Report
    </footer>

</body>
</html>
