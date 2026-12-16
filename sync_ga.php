<?php
/**
 * GSTV Newsroom Reporting - Google Analytics Sync Controller
 * Syncs real-time GA4 pageTitle views and daily breakdown into MySQL tables.
 * Can be called via AJAX or executed from CLI.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GoogleAnalyticsService.php';

header('Content-Type: application/json; charset=utf-8');

$startDate = $_POST['start_date'] ?? $_GET['start_date'] ?? '2026-10-01';
$endDate   = $_POST['end_date']   ?? $_GET['end_date']   ?? 'today';
$limit     = isset($_REQUEST['limit']) ? min(50000, max(1000, (int)$_REQUEST['limit'])) : 25000;

try {
    $pdo = getDb();
    $gaService = new GoogleAnalyticsService();

    if (!$gaService->isConfigured()) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => 'Google Analytics credentials file (google-analytics.json) is missing or incomplete.',
        ]);
        exit;
    }

    $result = $gaService->syncViewsToDatabase($pdo, $startDate, $endDate, $limit);

    if ($result['success']) {
        echo json_encode([
            'success'             => true,
            'message'             => sprintf(
                'Synced %s articles (%s daily data points, %s views) and %s web stories (%s views) in %s seconds.',
                number_format($result['matched_articles']),
                number_format($result['daily_records']),
                number_format($result['total_views']),
                number_format($result['matched_web_stories'] ?? 0),
                number_format($result['web_story_views'] ?? 0),
                $result['duration_seconds']
            ),
            'matched_articles'    => $result['matched_articles'],
            'daily_records'       => $result['daily_records'],
            'total_views'         => $result['total_views'],
            'matched_web_stories' => $result['matched_web_stories'] ?? 0,
            'web_story_views'     => $result['web_story_views'] ?? 0,
            'duration_seconds'    => $result['duration_seconds'],
        ], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error'   => $result['error'] ?? 'Unknown synchronization error',
        ]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ]);
}
exit;
