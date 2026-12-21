<?php
/**
 * GSTV Newsroom Reporting - Story Drilldown API
 * Returns JSON of stories for a user & news source
 */

declare(strict_types=1);

require_once __DIR__ . '/ReportService.php';

header('Content-Type: application/json; charset=utf-8');

$yesterday = date('Y-m-d', strtotime('-1 day'));
$userId    = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$sourceId  = $_GET['source_id'] ?? 'all';
$startDate = !empty($_GET['start_date']) ? $_GET['start_date'] : $yesterday;
$endDate   = !empty($_GET['end_date'])   ? $_GET['end_date']   : $yesterday;
$dateField = $_GET['date_field'] ?? 'published_at';

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user ID']);
    exit;
}

try {
    $service = new ReportService();
    $stories = $service->getTopStories($userId, $sourceId, $startDate, $endDate, $dateField, 500);
    $webStories = $service->getUserWebStories($userId, $startDate, $endDate, $dateField, 100);

    echo json_encode([
        'success'     => true,
        'count'       => count($stories),
        'stories'     => $stories,
        'ws_count'    => count($webStories),
        'web_stories' => $webStories,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ]);
}
exit;
