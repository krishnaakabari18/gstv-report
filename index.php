<?php
/**
 * GSTV Newsroom Reporting Dashboard
 * Database: gstvv2 on localhost
 * Google Analytics: Connected via google-analytics.json
 */

declare(strict_types=1);

require_once __DIR__ . '/ReportService.php';

$service = new ReportService();

// Retrieve filters from GET request with intelligent defaults (default: yesterday)
$yesterday = date('Y-m-d', strtotime('-1 day'));

$filters = [
    'start_date' => !empty($_GET['start_date']) ? $_GET['start_date'] : $yesterday,
    'end_date'   => !empty($_GET['end_date'])   ? $_GET['end_date']   : $yesterday,
    'source_id'  => $_GET['source_id'] ?? 'all',
    'user_id'    => $_GET['user_id'] ?? 'all',
    'group_by'   => $_GET['group_by'] ?? 'user_source',
    'sort_by'    => $_GET['sort_by'] ?? 'source_priority',
    'date_field' => $_GET['date_field'] ?? 'published_at',
    'view_mode'  => $_GET['view_mode'] ?? 'daily', // 'daily' or 'summary'
];

$newsSources = $service->getNewsSources();
$allUsers    = $service->getUsers();
$reportData  = $service->getReportData($filters);
$rows        = $reportData['rows'];
$dates       = $reportData['dates'];
$dateTotals  = $reportData['date_totals'];
$summary     = $reportData['summary'];

// Construct query strings for PDF & CSV exports
$queryString = http_build_query($filters);
$pdfUrl      = 'generate_pdf.php?' . $queryString;
$pdfDlUrl    = 'generate_pdf.php?' . $queryString . '&download=1';
$csvUrl      = 'export_csv.php?' . $queryString;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GSTV Newsroom Reporting - Direct DB + Google Analytics Combined Views</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        gstv: {
                            50: '#fef2f2',
                            100: '#fee2e2',
                            500: '#ef4444',
                            600: '#dc2626',
                            700: '#b91c1c',
                            800: '#991b1b',
                            900: '#7f1d1d',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        
        .table-scroll-container::-webkit-scrollbar {
            height: 10px;
            width: 10px;
        }
        .table-scroll-container::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 6px;
        }
        .table-scroll-container::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 6px;
        }
        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .sticky-col-1 { position: sticky; left: 0; z-index: 10; background-color: inherit; }
        .sticky-col-2 { position: sticky; left: 42px; z-index: 10; background-color: inherit; }
        .sticky-col-3 { position: sticky; left: 212px; z-index: 10; background-color: inherit; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col">

    <!-- Top Navigation / Header -->
    <header class="bg-gradient-to-r from-gstv-800 via-gstv-700 to-slate-900 text-white shadow-lg sticky top-0 z-30">
        <div class="max-w-[1760px] mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center space-x-3">
                <div class="bg-white text-gstv-700 font-black text-xl px-2.5 py-1 rounded shadow-inner tracking-wider">
                    GSTV
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-tight text-white flex items-center gap-2">
                        Newsroom Performance Analytics
                        <span class="text-xs bg-emerald-900/70 text-emerald-200 border border-emerald-500/40 font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1">
                            <i class="fa-solid fa-link text-[10px]"></i> DB + Google Analytics
                        </span>
                    </h1>
                    <p class="text-xs text-red-100/80">Direct Database Views + Google Analytics Combined &bull; Date-Wise Columns</p>
                </div>

                <!-- Report Switcher Tabs -->
                <nav class="hidden md:flex items-center space-x-1 bg-black/25 p-1 rounded-lg border border-white/15 text-xs ml-4">
                    <a href="index.php" class="px-3 py-1 rounded bg-white text-gstv-800 font-bold shadow-sm">
                        Performance Report
                    </a>
                    <a href="daily_report.php" class="px-3 py-1 rounded text-white/90 hover:text-white hover:bg-white/10 font-medium transition flex items-center gap-1.5">
                        <i class="fa-regular fa-calendar-check"></i>
                        <span>Daily Report (Date-Wise)</span>
                    </a>
                </nav>
            </div>

            <div class="flex items-center space-x-3 text-xs">
                <?php if ($summary['ga_configured']): ?>
                    <button type="button" onclick="triggerGASync()" id="headerSyncBtn" class="flex items-center gap-1.5 bg-amber-500 hover:bg-amber-600 text-slate-900 font-semibold px-3 py-1.5 rounded-lg shadow transition" title="Fetch latest live views from Google Analytics 4">
                        <i class="fa-solid fa-arrows-rotate" id="headerSyncIcon"></i>
                        <span id="headerSyncText">Sync Live GA4</span>
                    </button>
                    <div class="hidden lg:flex items-center gap-1.5 bg-black/25 border border-white/10 px-3 py-1.5 rounded-lg text-emerald-300" title="GA4 Property 317253838">
                        <i class="fa-brands fa-google text-amber-400"></i>
                        <span>GA4: <strong class="text-white">Property <?= htmlspecialchars(defined('GA4_PROPERTY_ID') ? GA4_PROPERTY_ID : '317253838') ?></strong></span>
                    </div>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($pdfUrl) ?>" target="_blank" class="bg-white/10 hover:bg-white/20 text-white font-medium px-3 py-1.5 rounded-lg transition inline-flex items-center gap-1.5 border border-white/20">
                    <i class="fa-solid fa-file-pdf text-red-400"></i>
                    <span>Preview PDF</span>
                </a>
                <a href="<?= htmlspecialchars($pdfDlUrl) ?>" class="bg-gstv-500 hover:bg-gstv-600 text-white font-semibold px-3.5 py-1.5 rounded-lg shadow transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-download"></i>
                    <span>Download PDF</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Content Area -->
    <main class="max-w-[1760px] mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 w-full">

        <!-- Integration Status Notice -->
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5 mb-5 flex flex-wrap items-center justify-between text-xs text-emerald-800 gap-2">
            <div class="flex items-center gap-2">
                <span class="flex h-2.5 w-2.5 relative">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-600"></span>
                </span>
                <span>
                    <strong>Google Analytics 4 Active (Property <?= htmlspecialchars(defined('GA4_PROPERTY_ID') ? GA4_PROPERTY_ID : '317253838') ?>):</strong> Syncs full page title &amp; screen name views (website + partner syndication apps like Dailyhunt). Showing <strong>Direct DB Views</strong> + <strong>GA4 Views</strong> combined into <strong>Total Views</strong>.
                </span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-[11px] text-emerald-700">Formula: <code class="font-bold">Total Views = Direct DB Views (content_stats) + GA Views</code></span>
                <button type="button" onclick="triggerGASync()" class="px-2 py-0.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[11px] font-medium transition inline-flex items-center gap-1 shadow-sm">
                    <i class="fa-solid fa-arrows-rotate text-[10px]"></i> Quick Sync GA4
                </button>
            </div>
        </div>

        <!-- Filter Controls Card -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200/80 p-5 mb-6">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                <div class="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
                    <i class="fa-solid fa-sliders text-gstv-600"></i>
                    <span>Filter &amp; Search Report</span>
                </div>
                <!-- Quick Date Presets -->
                <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                    <span class="font-medium text-slate-400 mr-1 hidden sm:inline">Presets:</span>
                    <button type="button" onclick="setDatePreset('oct_2026')" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition font-medium">1 Oct - 31 Oct 2026</button>
                    <button type="button" onclick="setDatePreset('this_month')" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition">This Month</button>
                    <button type="button" onclick="setDatePreset('last_7')" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition">Last 7 Days</button>
                    <button type="button" onclick="setDatePreset('last_30')" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition">Last 30 Days</button>
                    <button type="button" onclick="setDatePreset('may_2026')" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition">May 2026 - Now</button>
                </div>
            </div>

            <form method="GET" action="index.php" id="filterForm" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-4">

                    <!-- Start Date -->
                    <div>
                        <label for="start_date" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-regular fa-calendar text-slate-400 mr-1"></i>Start Date
                        </label>
                        <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($filters['start_date']) ?>" 
                               class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                    </div>

                    <!-- End Date -->
                    <div>
                        <label for="end_date" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-regular fa-calendar-check text-slate-400 mr-1"></i>End Date
                        </label>
                        <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($filters['end_date']) ?>" 
                               class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                    </div>

                    <!-- News Source Dropdown -->
                    <div>
                        <label for="source_id" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-solid fa-satellite-dish text-slate-400 mr-1"></i>News Source
                        </label>
                        <select id="source_id" name="source_id" 
                                class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                            <option value="all" <?= $filters['source_id'] === 'all' ? 'selected' : '' ?>>All News Sources</option>
                            <?php foreach ($newsSources as $source): ?>
                                <option value="<?= $source['id'] ?>" <?= (string)$filters['source_id'] === (string)$source['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($source['name']) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="unassigned" <?= $filters['source_id'] === 'unassigned' ? 'selected' : '' ?>>Unassigned / Direct (None)</option>
                        </select>
                    </div>

                    <!-- User Dropdown -->
                    <div>
                        <label for="user_id" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-solid fa-user text-slate-400 mr-1"></i>Staff User
                        </label>
                        <select id="user_id" name="user_id" 
                                class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                            <option value="all" <?= $filters['user_id'] === 'all' ? 'selected' : '' ?>>All Users (<?= count($allUsers) ?>)</option>
                            <?php foreach ($allUsers as $u): ?>
                                <option value="<?= $u['id'] ?>" <?= (string)$filters['user_id'] === (string)$u['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($u['name']) ?> (<?= $u['article_count'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Grouping Option -->
                    <div>
                        <label for="group_by" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-solid fa-layer-group text-slate-400 mr-1"></i>Report Grouping
                        </label>
                        <select id="group_by" name="group_by" 
                                class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                            <option value="user_source" <?= $filters['group_by'] === 'user_source' ? 'selected' : '' ?>>User &amp; News Source</option>
                            <option value="user_only" <?= $filters['group_by'] === 'user_only' ? 'selected' : '' ?>>User Total (All Sources Combined)</option>
                        </select>
                    </div>

                    <!-- View Mode (Daily vs Summary) -->
                    <div>
                        <label for="view_mode" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-solid fa-table-columns text-slate-400 mr-1"></i>Table View Mode
                        </label>
                        <select id="view_mode" name="view_mode" 
                                class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                            <option value="daily" <?= $filters['view_mode'] === 'daily' ? 'selected' : '' ?>>Date Columns (<?= count($dates) ?> days)</option>
                            <option value="summary" <?= $filters['view_mode'] === 'summary' ? 'selected' : '' ?>>Summary Only</option>
                        </select>
                    </div>

                    <!-- Sort By -->
                    <div>
                        <label for="sort_by" class="block text-xs font-semibold text-slate-600 mb-1">
                            <i class="fa-solid fa-arrow-down-wide-short text-slate-400 mr-1"></i>Sort Order
                        </label>
                        <select id="sort_by" name="sort_by" 
                                class="w-full text-sm border-slate-300 rounded-lg shadow-sm focus:border-gstv-500 focus:ring-gstv-500 px-3 py-2 border bg-slate-50/50">
                            <option value="source_priority" <?= $filters['sort_by'] === 'source_priority' ? 'selected' : '' ?>>Direct → TV → Reporter (Default)</option>
                            <option value="stories_desc" <?= $filters['sort_by'] === 'stories_desc' ? 'selected' : '' ?>>Story Count (High to Low)</option>
                            <option value="views_desc" <?= $filters['sort_by'] === 'views_desc' ? 'selected' : '' ?>>Combined Views (High to Low)</option>
                            <option value="db_views_desc" <?= $filters['sort_by'] === 'db_views_desc' ? 'selected' : '' ?>>Direct DB Views (High to Low)</option>
                            <option value="ga_views_desc" <?= $filters['sort_by'] === 'ga_views_desc' ? 'selected' : '' ?>>Google Views (High to Low)</option>
                            <option value="max_views_desc" <?= $filters['sort_by'] === 'max_views_desc' ? 'selected' : '' ?>>Max Views (High to Low)</option>
                            <option value="min_views_asc" <?= $filters['sort_by'] === 'min_views_asc' ? 'selected' : '' ?>>Min Views (Low to High)</option>
                            <option value="ws_views_desc" <?= $filters['sort_by'] === 'ws_views_desc' ? 'selected' : '' ?>>Web Story Views (High to Low)</option>
                            <option value="all_views_desc" <?= $filters['sort_by'] === 'all_views_desc' ? 'selected' : '' ?>>All Total Views (High to Low)</option>
                            <option value="user_asc" <?= $filters['sort_by'] === 'user_asc' ? 'selected' : '' ?>>User Name (A to Z)</option>
                        </select>
                    </div>

                </div>

                <!-- Form Action Buttons -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <div class="flex items-center space-x-2">
                        <button type="submit" class="bg-slate-900 hover:bg-slate-800 text-white font-medium text-xs px-4 py-2 rounded-lg transition inline-flex items-center gap-1.5 shadow-sm">
                            <i class="fa-solid fa-filter"></i>
                            <span>Apply Filters</span>
                        </button>
                        <a href="index.php" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs px-3.5 py-2 rounded-lg transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-rotate-left"></i>
                            <span>Reset</span>
                        </a>
                    </div>

                    <div class="flex items-center space-x-2">
                        <button type="button" onclick="triggerGASync()" id="formSyncBtn" class="bg-amber-600 hover:bg-amber-700 text-white font-medium text-xs px-3.5 py-2 rounded-lg transition inline-flex items-center gap-1.5 shadow-sm" title="Sync live views from GA4 Property 317253838">
                            <i class="fa-solid fa-arrows-rotate" id="formSyncIcon"></i>
                            <span id="formSyncText">Sync Google Analytics</span>
                        </button>
                        <a href="<?= htmlspecialchars($csvUrl) ?>" class="bg-emerald-600 hover:bg-emerald-700 text-white font-medium text-xs px-3.5 py-2 rounded-lg transition inline-flex items-center gap-1.5 shadow-sm">
                            <i class="fa-solid fa-file-excel"></i>
                            <span>Export CSV</span>
                        </a>
                        <a href="<?= htmlspecialchars($pdfDlUrl) ?>" class="bg-gstv-600 hover:bg-gstv-700 text-white font-medium text-xs px-4 py-2 rounded-lg transition inline-flex items-center gap-1.5 shadow-sm">
                            <i class="fa-solid fa-file-pdf"></i>
                            <span>Generate PDF</span>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- KPI Summary Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5 mb-6">
            <!-- Total Stories -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-200/80">
                <div class="flex items-center justify-between text-slate-400 text-xs font-medium uppercase mb-1">
                    <span>Total Stories</span>
                    <i class="fa-solid fa-newspaper text-gstv-500"></i>
                </div>
                <div class="text-2xl font-bold text-gstv-600"><?= number_format($summary['total_stories']) ?></div>
                <div class="text-xs text-slate-500 mt-1">
                    <?= number_format($summary['distinct_users']) ?> users &bull; <span class="text-purple-700 font-semibold"><?= number_format($summary['total_web_stories']) ?> Web Stories</span>
                </div>
            </div>

            <!-- Direct DB Views -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-200/80">
                <div class="flex items-center justify-between text-slate-400 text-xs font-medium uppercase mb-1">
                    <span>Direct DB Views</span>
                    <i class="fa-solid fa-database text-blue-500"></i>
                </div>
                <div class="text-2xl font-bold text-blue-700"><?= number_format($summary['db_views_total']) ?></div>
                <div class="text-xs text-slate-500 mt-1">Web Stories DB: <strong class="text-purple-700"><?= number_format($summary['ws_db_views_total']) ?></strong></div>
            </div>

            <!-- Google Analytics Views -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-200/80">
                <div class="flex items-center justify-between text-slate-400 text-xs font-medium uppercase mb-1">
                    <span>Google Views</span>
                    <i class="fa-brands fa-google text-amber-500"></i>
                </div>
                <div class="text-2xl font-bold text-amber-600"><?= number_format($summary['ga_views_total']) ?></div>
                <div class="text-xs text-slate-500 mt-1">Web Stories GA: <strong class="text-purple-700"><?= number_format($summary['ws_ga_views_total']) ?></strong></div>
            </div>

            <!-- Combined Total Views -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-indigo-200 bg-indigo-50/20">
                <div class="flex items-center justify-between text-indigo-700 text-xs font-bold uppercase mb-1">
                    <span>Combined Total Views</span>
                    <i class="fa-solid fa-layer-group text-indigo-600"></i>
                </div>
                <div class="text-2xl font-extrabold text-indigo-700"><?= number_format($summary['all_combined_views_total']) ?></div>
                <div class="text-xs text-indigo-600/80 mt-1">Stories: <?= number_format($summary['combined_views_total']) ?> | WS: <?= number_format($summary['ws_combined_views_total']) ?></div>
            </div>

            <!-- Min Views -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-200/80">
                <div class="flex items-center justify-between text-slate-400 text-xs font-medium uppercase mb-1">
                    <span>Min View Count</span>
                    <i class="fa-solid fa-arrow-down-short-wide text-amber-500"></i>
                </div>
                <div class="text-2xl font-bold text-amber-600"><?= number_format($summary['overall_min_views']) ?></div>
                <div class="text-xs text-slate-500 mt-1">WS Min: <strong class="text-purple-700"><?= number_format($summary['ws_overall_min_views']) ?></strong></div>
            </div>

            <!-- Max Views -->
            <div class="bg-white rounded-xl p-4 shadow-sm border border-slate-200/80">
                <div class="flex items-center justify-between text-slate-400 text-xs font-medium uppercase mb-1">
                    <span>Max View Count</span>
                    <i class="fa-solid fa-arrow-up-wide-short text-emerald-500"></i>
                </div>
                <div class="text-2xl font-bold text-emerald-600"><?= number_format($summary['overall_max_views']) ?></div>
                <div class="text-xs text-slate-500 mt-1">WS Max: <strong class="text-purple-700"><?= number_format($summary['ws_overall_max_views']) ?></strong></div>
            </div>
        </div>

        <!-- Main Data Table Container with Horizontal Scroll -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200/80 overflow-hidden mb-8">
            <div class="px-5 py-4 border-b border-slate-200/70 flex flex-wrap items-center justify-between gap-3 bg-slate-50/50">
                <div>
                    <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wide flex items-center gap-2">
                        <span>User &amp; News Source Daily Performance Matrix</span>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-200 text-slate-700">
                            <?= count($dates) ?> Date Columns
                        </span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Selected: <span class="font-semibold text-slate-700"><?= date('d M Y', strtotime($filters['start_date'])) ?></span> to <span class="font-semibold text-slate-700"><?= date('d M Y', strtotime($filters['end_date'])) ?></span> &bull; Showing <?= count($rows) ?> records
                    </p>
                </div>

                <div class="text-xs text-slate-500 flex flex-wrap items-center gap-3">
                    <span style="display: none;" class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-blue-50 text-blue-800 border border-blue-200 rounded font-semibold text-[11px]">
                        <i class="fa-solid fa-database text-blue-500"></i> Direct DB
                    </span>
                    <span style="display: none;" class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded font-semibold text-[11px]">
                        <i class="fa-brands fa-google text-amber-500"></i> Google Views
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-indigo-50 text-indigo-800 border border-indigo-200 rounded font-bold text-[11px]">
                        <i class="fa-solid fa-plus text-indigo-500"></i> Combined Total (DB + GA4)
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-purple-50 text-purple-800 border border-purple-200 rounded font-bold text-[11px]">
                        <i class="fa-solid fa-bolt text-purple-500"></i> Web Stories (DB + GA4: Total, Min, Max)
                    </span>
                </div>
            </div>

            <!-- Scrollable Table Container -->
            <div class="overflow-x-auto table-scroll-container">
                <table class="w-full text-left border-collapse text-xs whitespace-nowrap">
                    <thead>
                        <!-- Main Header Row -->
                        <tr class="bg-slate-900 text-slate-200 font-semibold text-[11px] uppercase tracking-wider">
                            <th class="py-3 px-3 text-center w-11 sticky-col-1 bg-slate-900 border-r border-slate-800">#</th>
                            <th class="py-3 px-4 min-w-[170px] sticky-col-2 bg-slate-900 border-r border-slate-800">Staff User</th>
                            <th class="py-3 px-3 min-w-[105px] sticky-col-3 bg-slate-900 border-r border-slate-800 shadow-sm">News Source</th>
                            
                            <!-- Overall Summary Columns -->
                            <th class="py-3 px-3 text-right bg-slate-800 text-red-300 border-r border-slate-700 min-w-[85px]">Stories</th>
                            <th style="display: none;" class="col-db-views py-3 px-3 text-right bg-slate-800 text-blue-300 border-r border-slate-700 min-w-[95px]">Direct DB Views</th>
                            <th style="display: none;" class="col-google-views py-3 px-3 text-right bg-slate-800 text-amber-300 border-r border-slate-700 min-w-[90px]">Google Views</th>
                            <th class="py-3 px-3 text-right bg-indigo-950 text-indigo-200 border-r border-slate-700 min-w-[105px]">Total</th>
                            <th class="py-3 px-3 text-right bg-slate-800 text-amber-300 border-r border-slate-700 min-w-[80px]">Min Views</th>
                            <th class="py-3 px-3 text-right bg-slate-800 text-emerald-300 border-r-2 border-slate-700 min-w-[80px]">Max Views</th>

                            <!-- Web Story Summary Columns (Direct DB + Google Analytics) -->
                            <th class="py-3 px-3 text-right bg-purple-950 text-purple-200 border-r border-slate-700 min-w-[85px]">Web Stories</th>
                            <th style="display: none;" class="col-ws-db-views py-3 px-3 text-right bg-slate-800 text-blue-300 border-r border-slate-700 min-w-[95px]">WS DB Views</th>
                            <th style="display: none;" class="col-ws-google-views py-3 px-3 text-right bg-slate-800 text-amber-300 border-r border-slate-700 min-w-[95px]">WS Google Views</th>
                            <th class="py-3 px-3 text-right bg-purple-950 text-purple-100 border-r border-slate-700 min-w-[105px]" title="Web Story Direct DB + Google Analytics Views">WS Total Views</th>
                            <th class="py-3 px-3 text-right bg-slate-800 text-amber-300 border-r border-slate-700 min-w-[80px]">WS Min Views</th>
                            <th class="py-3 px-3 text-right bg-slate-800 text-emerald-300 border-r border-slate-700 min-w-[80px]">WS Max Views</th>
                            <th class="py-3 px-3 text-right bg-indigo-950 text-white border-r-2 border-slate-700 min-w-[110px]" title="Stories Total Views + Web Story Total Views">All Total Views</th>

                            <!-- Dynamic Date Columns (1 Oct | 2 Oct | 3 Oct ...) -->
                            <?php if ($filters['view_mode'] !== 'summary'): ?>
                                <?php foreach ($dates as $dStr => $dInfo): ?>
                                    <th class="py-2.5 px-3 text-center min-w-[125px] border-r border-slate-800 bg-slate-900">
                                        <div class="text-white font-bold text-xs"><?= htmlspecialchars($dInfo['label']) ?></div>
                                        <div class="text-[9px] font-normal text-slate-400 uppercase tracking-normal"><?= $dInfo['day'] ?></div>
                                        <div class="text-[8.5px] font-normal text-slate-400 mt-0.5 tracking-tight flex items-center justify-center gap-1.5">
                                            <span class="text-red-400 font-semibold">Story</span>
                                            <span>&bull;</span>
                                            <span class="text-amber-400">Min</span>
                                            <span>&bull;</span>
                                            <span class="text-emerald-400">Max</span>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <th class="py-3 px-3 text-center w-20">Drilldown</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="<?= 17 + ($filters['view_mode'] !== 'summary' ? count($dates) : 0) ?>" class="py-12 text-center text-slate-500">
                                    <div class="max-w-xs mx-auto text-center">
                                        <i class="fa-regular fa-folder-open text-3xl text-slate-300 mb-2"></i>
                                        <p class="font-medium text-slate-700">No records found</p>
                                        <p class="text-xs text-slate-400 mt-1">Try expanding the date range or choosing "All News Sources".</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $idx = 1; 
                            $currentDept = null;
                            foreach ($rows as $row): 
                                $dept = $row['department'] ?? null;
                                if ($dept !== null && $dept !== $currentDept):
                                    $currentDept = $dept;
                                    $totalCols = 17 + ($filters['view_mode'] !== 'summary' ? count($dates) : 0);
                            ?>
                                <tr class="bg-slate-100/95 border-y-2 border-slate-300 font-bold">
                                    <td colspan="<?= $totalCols ?>" class="py-2.5 px-4 text-xs font-extrabold text-slate-800 uppercase tracking-wider sticky-col-1 bg-slate-100 border-r border-slate-300">
                                        <span class="inline-flex items-center gap-2">
                                            <i class="fa-solid fa-layer-group text-slate-500 text-xs"></i>
                                            <?= htmlspecialchars($dept) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <?php
                                $badgeClass = match (strtolower(trim($row['source_name']))) {
                                    'tv'       => 'bg-blue-100 text-blue-800 border-blue-200',
                                    'direct'   => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                    'reporter' => 'bg-purple-100 text-purple-800 border-purple-200',
                                    default    => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            ?>
                            <tr class="hover:bg-slate-50/80 transition group">
                                <!-- Sticky Left 1: Row Number -->
                                <td class="py-3 px-3 text-center text-slate-400 font-medium sticky-col-1 bg-white group-hover:bg-slate-50 border-r border-slate-200">
                                    <?= $idx++ ?>
                                </td>

                                <!-- Sticky Left 2: Staff User -->
                                <td class="py-3 px-4 sticky-col-2 bg-white group-hover:bg-slate-50 border-r border-slate-200">
                                    <div class="font-bold text-slate-900 group-hover:text-gstv-600 transition">
                                        <?= htmlspecialchars($row['user_name']) ?>
                                    </div>
                                    <div class="text-[10px] text-slate-400"><?= htmlspecialchars($row['user_email']) ?></div>
                                </td>

                                <!-- Sticky Left 3: News Source -->
                                <td class="py-3 px-3 sticky-col-3 bg-white group-hover:bg-slate-50 border-r border-slate-200 shadow-sm">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border <?= $badgeClass ?>">
                                        <?= htmlspecialchars($row['source_name']) ?>
                                    </span>
                                </td>

                                <!-- Period Stories -->
                                <td class="py-3 px-3 text-right bg-slate-50/50 border-r border-slate-200">
                                    <span class="inline-block bg-slate-100 text-slate-900 font-bold px-2 py-0.5 rounded text-xs border border-slate-200">
                                        <?= number_format($row['total_stories']) ?>
                                    </span>
                                </td>

                                <!-- Direct DB Views (Hidden by preference) -->
                                <td style="display: none;" class="col-db-views py-3 px-3 text-right font-semibold text-blue-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['db_views_total']) ?>
                                </td>

                                <!-- Google Views (Hidden by preference) -->
                                <td style="display: none;" class="col-google-views py-3 px-3 text-right font-semibold text-amber-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['ga_views_total']) ?>
                                </td>

                                <!-- Combined Views (Direct DB + GA) -->
                                <td class="py-3 px-3 text-right font-extrabold text-indigo-800 bg-indigo-50/40 border-r border-slate-300">
                                    <?= number_format($row['combined_views_total']) ?>
                                </td>

                                <!-- Min Views -->
                                <td class="py-3 px-3 text-right font-medium text-amber-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['min_views']) ?>
                                </td>

                                <!-- Max Views -->
                                <td class="py-3 px-3 text-right font-medium text-emerald-700 bg-slate-50/50 border-r-2 border-slate-300">
                                    <?= number_format($row['max_views']) ?>
                                </td>

                                <!-- Web Stories Count -->
                                <td class="py-3 px-3 text-right bg-purple-50/30 border-r border-slate-200">
                                    <?php if ($row['ws_count'] > 0): ?>
                                        <button type="button"
                                                onclick="openStoryModal(<?= $row['user_id'] ?>, '<?= htmlspecialchars(addslashes($row['user_name'])) ?>', <?= $row['source_id'] ?>, '<?= htmlspecialchars(addslashes($row['source_name'])) ?>', 'web_stories')"
                                                class="inline-block bg-purple-100 hover:bg-purple-200 text-purple-900 font-bold px-2 py-0.5 rounded text-xs border border-purple-200 transition cursor-pointer"
                                                title="Click to inspect Web Stories (DB + GA4)">
                                            <?= number_format($row['ws_count']) ?>
                                        </button>
                                    <?php else: ?>
                                        <span class="text-slate-300 font-light">0</span>
                                    <?php endif; ?>
                                </td>

                                <!-- WS Direct DB Views (Hidden by preference) -->
                                <td style="display: none;" class="col-ws-db-views py-3 px-3 text-right font-semibold text-blue-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['ws_db_views_total']) ?>
                                </td>

                                <!-- WS Google Views (Hidden by preference) -->
                                <td style="display: none;" class="col-ws-google-views py-3 px-3 text-right font-semibold text-amber-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['ws_ga_views_total']) ?>
                                </td>

                                <!-- WS Combined Total Views (DB + GA) -->
                                <td class="py-3 px-3 text-right font-extrabold text-purple-800 bg-purple-50/50 border-r border-slate-300"
                                    title="DB: <?= number_format($row['ws_db_views_total']) ?> | GA: <?= number_format($row['ws_ga_views_total']) ?>">
                                    <?= number_format($row['ws_combined_views_total']) ?>
                                </td>

                                <!-- WS Min Views -->
                                <td class="py-3 px-3 text-right font-medium text-amber-700 bg-slate-50/50 border-r border-slate-200">
                                    <?= number_format($row['ws_min_views']) ?>
                                </td>

                                <!-- WS Max Views -->
                                <td class="py-3 px-3 text-right font-medium text-emerald-700 bg-slate-50/50 border-r border-slate-300">
                                    <?= number_format($row['ws_max_views']) ?>
                                </td>

                                <!-- Combined All Total Views (Stories + Web Stories) -->
                                <td class="py-3 px-3 text-right font-extrabold text-indigo-900 bg-indigo-50/50 border-r-2 border-slate-300">
                                    <?= number_format($row['all_combined_views_total']) ?>
                                </td>

                                <!-- Dynamic Date Breakdown Cells (1 Oct | 2 Oct | 3 Oct ...) -->
                                <?php if ($filters['view_mode'] !== 'summary'): ?>
                                    <?php foreach ($dates as $dStr => $dInfo): 
                                        $d = $row['daily'][$dStr] ?? null;
                                        $hasStories = $d && $d['stories'] > 0;
                                        $hasWs = $d && ($d['ws_count'] ?? 0) > 0;
                                    ?>
                                        <td class="py-2.5 px-3 text-center border-r border-slate-100 <?= ($hasStories || $hasWs) ? 'bg-white' : 'bg-slate-50/30' ?>">
                                            <?php if ($hasStories || $hasWs): ?>
                                                <?php if ($hasStories): ?>
                                                <div class="inline-block w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center hover:bg-slate-100 transition shadow-xs">
                                                    <!-- Daily Story Count -->
                                                    <div class="font-bold text-slate-900 text-xs">
                                                        <span class="inline-block px-1.5 py-0.2 bg-red-100/80 text-red-700 font-black rounded text-[11px] border border-red-200">
                                                            <?= $d['stories'] ?>
                                                        </span>
                                                        <span class="text-[10px] font-normal text-slate-500 ml-0.5">st.</span>
                                                    </div>
                                                    <!-- Daily Min & Max Views -->
                                                    <div class="flex items-center justify-between gap-1 text-[10px] mt-1 pt-1 border-t border-slate-200/80">
                                                        <span class="text-amber-700 font-semibold" title="Day Min Views">
                                                            <i class="fa-solid fa-arrow-down text-[8px] text-amber-500"></i><?= number_format($d['min_views']) ?>
                                                        </span>
                                                        <span class="text-emerald-700 font-semibold" title="Day Max Views">
                                                            <i class="fa-solid fa-arrow-up text-[8px] text-emerald-500"></i><?= number_format($d['max_views']) ?>
                                                        </span>
                                                    </div>
                                                    <!-- Daily Views Breakdown (Combined / DB / GA) (Hidden) -->
                                                    <div class="text-[9px] text-indigo-700 font-bold mt-0.5" title="Total Views: DB + Google" style="display: none;">
                                                        <!-- <?= number_format($d['total_views']) ?> -->
                                                        <!-- Hidden DB & GA breakdown (hide only not remove) -->
                                                        <span class="daily-db-ga-breakdown font-normal text-[8.5px] text-slate-400 block" style="display: none;">
                                                            (DB: <?= number_format($d['db_views']) ?> | GA: <?= number_format($d['ga_views']) ?>)
                                                        </span>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                <?php if ($hasWs): ?>
                                                <div class="inline-block w-full px-1.5 py-1 rounded bg-purple-50 border border-purple-200 text-center <?= $hasStories ? 'mt-1' : '' ?>"
                                                     title="Web Stories: DB <?= number_format($d['ws_db_views']) ?> + GA <?= number_format($d['ws_ga_views']) ?>">
                                                    <div class="text-[10px] font-bold text-purple-800">
                                                        WS: <?= $d['ws_count'] ?> <span class="font-normal text-purple-600">(<?= number_format($d['ws_total_views']) ?>)</span>
                                                    </div>
                                                    <div class="flex items-center justify-between gap-1 text-[9px] mt-0.5 text-slate-600">
                                                        <span class="text-amber-700 font-semibold" title="WS Day Min Views">Min: <?= number_format($d['ws_min_views']) ?></span>
                                                        <span class="text-emerald-700 font-semibold" title="WS Day Max Views">Max: <?= number_format($d['ws_max_views']) ?></span>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-slate-300 font-light text-sm select-none">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                <?php endif; ?>

                                <!-- Action Drilldown Button -->
                                <td class="py-3 px-3 text-center">
                                    <?php if ($row['total_stories'] > 0 || $row['ws_count'] > 0): ?>
                                        <button type="button" 
                                                onclick="openStoryModal(<?= $row['user_id'] ?>, '<?= htmlspecialchars(addslashes($row['user_name'])) ?>', <?= $row['source_id'] ?>, '<?= htmlspecialchars(addslashes($row['source_name'])) ?>')"
                                                class="inline-flex items-center gap-1 text-[11px] px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium transition"
                                                title="View Stories">
                                            <i class="fa-solid fa-list-ul text-slate-400"></i>
                                            <span>Stories</span>
                                        </button>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-300 font-light">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>

                    <!-- Grand Totals Table Footer -->
                    <?php if (!empty($rows)): ?>
                    <tfoot class="bg-slate-100/90 border-t-2 border-slate-300 font-bold text-slate-900 text-xs">
                        <tr>
                            <td colspan="3" class="py-3 px-4 text-right uppercase tracking-wider text-slate-700 sticky-col-1 bg-slate-100 border-r border-slate-300">
                                Grand Totals:
                            </td>
                            <td class="py-3 px-3 text-right text-gstv-700 bg-slate-100 border-r border-slate-300 font-black">
                                <?= number_format($summary['total_stories']) ?>
                            </td>
                            <td style="display: none;" class="col-db-views py-3 px-3 text-right text-blue-800 bg-slate-100 border-r border-slate-300 font-bold">
                                <?= number_format($summary['db_views_total']) ?>
                            </td>
                            <td style="display: none;" class="col-google-views py-3 px-3 text-right text-amber-700 bg-slate-100 border-r border-slate-300 font-bold">
                                <?= number_format($summary['ga_views_total']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-indigo-900 bg-indigo-100/70 border-r border-slate-400 font-black">
                                <?= number_format($summary['combined_views_total']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-amber-700 bg-slate-100 border-r border-slate-300">
                                <?= number_format($summary['overall_min_views']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-emerald-700 bg-slate-100 border-r-2 border-slate-400">
                                <?= number_format($summary['overall_max_views']) ?>
                            </td>

                            <!-- Web Stories Grand Totals -->
                            <td class="py-3 px-3 text-right text-purple-900 bg-purple-100/60 border-r border-slate-300 font-black">
                                <?= number_format($summary['total_web_stories']) ?>
                            </td>
                            <td style="display: none;" class="col-ws-db-views py-3 px-3 text-right text-blue-800 bg-slate-100 border-r border-slate-300 font-bold">
                                <?= number_format($summary['ws_db_views_total']) ?>
                            </td>
                            <td style="display: none;" class="col-ws-google-views py-3 px-3 text-right text-amber-700 bg-slate-100 border-r border-slate-300 font-bold">
                                <?= number_format($summary['ws_ga_views_total']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-purple-900 bg-purple-100/80 border-r border-slate-400 font-black"
                                title="DB: <?= number_format($summary['ws_db_views_total']) ?> | GA: <?= number_format($summary['ws_ga_views_total']) ?>">
                                <?= number_format($summary['ws_combined_views_total']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-amber-700 bg-slate-100 border-r border-slate-300">
                                <?= number_format($summary['ws_overall_min_views']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-emerald-700 bg-slate-100 border-r border-slate-300">
                                <?= number_format($summary['ws_overall_max_views']) ?>
                            </td>
                            <td class="py-3 px-3 text-right text-indigo-950 bg-indigo-100 border-r-2 border-slate-400 font-black">
                                <?= number_format($summary['all_combined_views_total']) ?>
                            </td>

                            <!-- Date-wise Totals for Each Date Column -->
                            <?php if ($filters['view_mode'] !== 'summary'): ?>
                                <?php foreach ($dates as $dStr => $dInfo): 
                                    $dt = $dateTotals[$dStr] ?? ['total_stories' => 0, 'db_views' => 0, 'ga_views' => 0, 'total_views' => 0, 'min_views' => 0, 'max_views' => 0, 'ws_count' => 0, 'ws_total_views' => 0, 'ws_min_views' => 0, 'ws_max_views' => 0];
                                ?>
                                    <td class="py-2.5 px-3 text-center border-r border-slate-200 bg-slate-100">
                                        <?php if ($dt['total_stories'] > 0 || ($dt['ws_count'] ?? 0) > 0): ?>
                                            <?php if ($dt['total_stories'] > 0): ?>
                                            <div class="text-xs font-black text-red-700">
                                                <?= number_format($dt['total_stories']) ?> <span class="text-[9px] font-normal text-slate-500">st.</span>
                                            </div>
                                            <div class="flex items-center justify-between text-[9px] mt-0.5 text-slate-600">
                                                <span class="text-amber-700" title="Date Min">Min: <?= number_format($dt['min_views']) ?></span>
                                                <span class="text-emerald-700" title="Date Max">Max: <?= number_format($dt['max_views']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (($dt['ws_count'] ?? 0) > 0): ?>
                                            <div class="text-[9.5px] font-bold text-purple-800 mt-1 pt-0.5 border-t border-slate-200">
                                                WS: <?= number_format($dt['ws_count']) ?> (<?= number_format($dt['ws_total_views']) ?>)
                                            </div>
                                            <?php endif; ?>
                                            <div class="text-[9px] text-indigo-800 font-bold mt-0.5" style="display: none;">
                                                <!-- <?= number_format($dt['total_views']) ?> -->
                                                <!-- Hidden DB & GA breakdown (hide only not remove) -->
                                                <span class="daily-db-ga-breakdown font-normal text-[8px] text-slate-400 block" style="display: none;">(DB: <?= number_format($dt['db_views']) ?> | GA: <?= number_format($dt['ga_views']) ?>)</span>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-slate-300 font-light">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <td></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>

    </main>

    <!-- Drill-Down Story Modal -->
    <div id="storyModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden animate-in fade-in zoom-in duration-150">
            <!-- Modal Header -->
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                <div>
                    <h3 class="text-base font-bold text-slate-900" id="modalTitle">Top Stories for User</h3>
                    <p class="text-xs text-slate-500 mt-0.5" id="modalSubtitle">Stories breakdown</p>
                </div>
                <button type="button" onclick="closeStoryModal()" class="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg transition">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-5 overflow-y-auto flex-1" id="modalBody">
                <div class="py-12 text-center text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-2xl mb-2 text-gstv-500"></i>
                    <p>Loading stories from database...</p>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex items-center justify-between text-xs text-slate-500">
                <span id="modalCount">Showing top stories</span>
                <button type="button" onclick="closeStoryModal()" class="px-4 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg font-medium transition">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 py-4 text-center text-xs text-slate-500 mt-auto">
        <div class="max-w-[1760px] mx-auto px-4 flex flex-col sm:flex-row items-center justify-between gap-2">
            <div>
                &copy; <?= date('Y') ?> <strong>GSTV Newsroom Reporting System</strong> &bull; Database: <span class="font-mono text-slate-700">gstvv2</span> (localhost) &bull; GA Credentials: <span class="font-mono text-emerald-700">google-analytics.json</span>
            </div>
            <div class="flex items-center space-x-3 text-slate-400">
                <span>PHP 8.4</span>
                <span>&bull;</span>
                <span>MySQL</span>
                <span>&bull;</span>
                <a href="<?= htmlspecialchars($pdfDlUrl) ?>" class="text-gstv-600 hover:underline">Download PDF Report</a>
            </div>
        </div>
    </footer>

    <!-- JavaScript for Date Presets & Modal -->
    <script>
        function setDatePreset(preset) {
            const startInput = document.getElementById('start_date');
            const endInput = document.getElementById('end_date');
            const now = new Date();
            const format = (d) => d.toISOString().split('T')[0];

            if (preset === 'oct_2026') {
                startInput.value = '2026-10-01';
                endInput.value = '2026-10-31';
            } else if (preset === 'this_month') {
                const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
                startInput.value = format(firstDay);
                endInput.value = format(now);
            } else if (preset === 'last_7') {
                const past7 = new Date();
                past7.setDate(past7.getDate() - 7);
                startInput.value = format(past7);
                endInput.value = format(now);
            } else if (preset === 'last_30') {
                const past30 = new Date();
                past30.setDate(past30.getDate() - 30);
                startInput.value = format(past30);
                endInput.value = format(now);
            } else if (preset === 'may_2026') {
                startInput.value = '2026-05-01';
                endInput.value = format(now);
            }
            document.getElementById('filterForm').submit();
        }

        let currentModalData = { stories: [], web_stories: [] };
        let currentModalTab = 'stories';

        function renderModalTab(tab) {
            currentModalTab = tab;
            const body = document.getElementById('modalBody');
            const countLabel = document.getElementById('modalCount');
            const storiesList = currentModalData.stories || [];
            const wsList = currentModalData.web_stories || [];
            const activeList = tab === 'web_stories' ? wsList : storiesList;

            const tabBarHtml = `
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3 pb-2 border-b border-slate-200">
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="renderModalTab('stories')"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition ${tab === 'stories' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}">
                            Stories (${storiesList.length})
                        </button>
                        <button type="button" onclick="renderModalTab('web_stories')"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition ${tab === 'web_stories' ? 'bg-purple-700 text-white' : 'bg-purple-50 text-purple-700 hover:bg-purple-100'}">
                            Web Stories (${wsList.length})
                        </button>
                    </div>
                    ${tab === 'web_stories' && wsList.length > 0 ? (() => {
                        const views = wsList.map(x => Number(x.views_count || 0));
                        const tot = views.reduce((a, b) => a + b, 0);
                        const minV = Math.min(...views);
                        const maxV = Math.max(...views);
                        return `<div class="text-xs flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded bg-purple-50 border border-purple-200 text-purple-900 font-bold">Total: ${tot.toLocaleString()}</span>
                            <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 font-bold">Min: ${minV.toLocaleString()}</span>
                            <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">Max: ${maxV.toLocaleString()}</span>
                        </div>`;
                    })() : ''}
                </div>
            `;

            if (activeList.length === 0) {
                body.innerHTML = tabBarHtml + `
                    <div class="py-10 text-center text-slate-500">
                        <i class="fa-regular fa-folder-open text-2xl mb-2 text-slate-300"></i>
                        <p>No ${tab === 'web_stories' ? 'web stories' : 'stories'} found for this user in the selected timeframe.</p>
                    </div>
                `;
                countLabel.textContent = `0 ${tab === 'web_stories' ? 'web stories' : 'stories'} found`;
                return;
            }

            let rowsHtml = '';
            activeList.forEach((s, idx) => {
                const pubDate = s.published_at ? s.published_at.substring(0, 16) : '—';
                rowsHtml += `
                    <tr class="hover:bg-slate-50 transition border-b border-slate-100 text-xs">
                        <td class="py-2.5 px-3 text-center text-slate-400">${idx + 1}</td>
                        <td class="py-2.5 px-3 font-medium text-slate-800">
                            <div>${s.title}</div>
                            <div class="text-[10px] text-slate-400 mt-0.5">Type: <span class="uppercase font-semibold">${s.type}</span> &bull; Source: ${s.source_name}</div>
                        </td>
                        <td class="py-2.5 px-3 text-slate-500 whitespace-nowrap">${pubDate}</td>
                        <td class="py-2.5 px-3 text-right whitespace-nowrap">
                            <span class="font-extrabold ${tab === 'web_stories' ? 'text-purple-700' : 'text-indigo-700'} text-sm">${Number(s.views_count).toLocaleString()}</span>
                            <div class="text-[9px] font-normal text-slate-400 mt-0.5">
                                <span class="text-blue-600 font-medium">DB: ${Number(s.our_views).toLocaleString()}</span> &bull; 
                                <span class="text-amber-600 font-medium">GA: ${Number(s.ga_views).toLocaleString()}</span>
                            </div>
                        </td>
                    </tr>
                `;
            });

            body.innerHTML = tabBarHtml + `
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-600 uppercase text-[10px] font-semibold">
                            <th class="py-2 px-3 text-center w-10">#</th>
                            <th class="py-2 px-3">${tab === 'web_stories' ? 'Web Story Title' : 'Story Title'}</th>
                            <th class="py-2 px-3 w-32">Published Date</th>
                            <th class="py-2 px-3 text-right w-44">Combined Views (DB + GA)</th>
                        </tr>
                    </thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            `;
            countLabel.textContent = `Showing ${activeList.length} ${tab === 'web_stories' ? 'web stories' : 'top stories'}`;
        }

        async function openStoryModal(userId, userName, sourceId, sourceName, defaultTab = 'stories') {
            const modal = document.getElementById('storyModal');
            const title = document.getElementById('modalTitle');
            const subtitle = document.getElementById('modalSubtitle');
            const body = document.getElementById('modalBody');
            const countLabel = document.getElementById('modalCount');

            title.textContent = `Stories & Web Stories by ${userName}`;
            subtitle.textContent = `Source: ${sourceName} • Date Range: ${document.getElementById('start_date').value} to ${document.getElementById('end_date').value}`;
            body.innerHTML = `
                <div class="py-12 text-center text-slate-400">
                    <i class="fa-solid fa-spinner fa-spin text-2xl mb-2 text-gstv-500"></i>
                    <p>Loading stories from database...</p>
                </div>
            `;
            modal.classList.remove('hidden');

            const activeSourceFilter = document.getElementById('source_id')?.value || 'all';
            const params = new URLSearchParams({
                user_id: userId,
                source_id: activeSourceFilter,
                start_date: document.getElementById('start_date').value,
                end_date: document.getElementById('end_date').value,
            });

            try {
                const res = await fetch(`get_stories.php?${params.toString()}`);
                const data = await res.json();

                if (!data.success) {
                    throw new Error(data.error || 'Unknown error');
                }

                currentModalData = {
                    stories: data.stories || [],
                    web_stories: data.web_stories || [],
                };

                const initialTab = (defaultTab === 'web_stories' || (currentModalData.stories.length === 0 && currentModalData.web_stories.length > 0))
                    ? 'web_stories'
                    : 'stories';
                renderModalTab(initialTab);
            } catch (err) {
                body.innerHTML = `
                    <div class="py-8 text-center text-red-500 text-xs">
                        Failed to load stories: ${err.message}
                    </div>
                `;
            }
        }

        function closeStoryModal() {
            document.getElementById('storyModal').classList.add('hidden');
        }

        // Close modal on Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeStoryModal();
        });

        // Trigger Google Analytics 4 Synchronization
        async function triggerGASync() {
            const headerBtn = document.getElementById('headerSyncBtn');
            const formBtn = document.getElementById('formSyncBtn');
            const headerIcon = document.getElementById('headerSyncIcon');
            const formIcon = document.getElementById('formSyncIcon');
            const headerText = document.getElementById('headerSyncText');
            const formText = document.getElementById('formSyncText');

            const startDate = document.getElementById('start_date')?.value || '2026-10-01';
            const endDate = document.getElementById('end_date')?.value || 'today';

            // Set loading state
            if (headerIcon) { headerIcon.className = 'fa-solid fa-spinner fa-spin'; }
            if (formIcon) { formIcon.className = 'fa-solid fa-spinner fa-spin'; }
            if (headerText) { headerText.textContent = 'Syncing...'; }
            if (formText) { formText.textContent = 'Syncing GA4 Data...'; }
            if (headerBtn) { headerBtn.disabled = true; }
            if (formBtn) { formBtn.disabled = true; }

            try {
                const res = await fetch(`sync_ga.php?start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`);
                const result = await res.json();

                if (result.success) {
                    alert(`✓ Google Analytics Sync Successful!\n\n${result.message}\n\nThe page will now refresh to show updated analytics.`);
                    window.location.reload();
                } else {
                    alert(`Google Analytics Sync Failed:\n${result.error || 'Unknown error'}`);
                    resetSyncButtons();
                }
            } catch (err) {
                alert(`Network error during Google Analytics sync: ${err.message}`);
                resetSyncButtons();
            }

            function resetSyncButtons() {
                if (headerIcon) { headerIcon.className = 'fa-solid fa-arrows-rotate'; }
                if (formIcon) { formIcon.className = 'fa-solid fa-arrows-rotate'; }
                if (headerText) { headerText.textContent = 'Sync Live GA4'; }
                if (formText) { formText.textContent = 'Sync Google Analytics'; }
                if (headerBtn) { headerBtn.disabled = false; }
                if (formBtn) { formBtn.disabled = false; }
            }
        }
    </script>
</body>
</html>
