<?php
/**
 * Google Analytics Service
 * Loads credentials from google-analytics.json and authenticates with Google Analytics Data API (GA4).
 * Supports querying realtime and historical metrics by pageTitle, pagePath, and date,
 * as well as syncing Google Analytics views into the local database tables.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

class GoogleAnalyticsService
{
    private string $credentialsPath;
    private ?array $credentials = null;
    private string $propertyId;

    private const string SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';
    private const string API_BASE = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    public function __construct(?string $credentialsPath = null, ?string $propertyId = null)
    {
        $this->credentialsPath = $credentialsPath ?? (defined('GA_CREDENTIALS_FILE') ? GA_CREDENTIALS_FILE : __DIR__ . '/google-analytics.json');
        $this->propertyId = $propertyId ?? (defined('GA4_PROPERTY_ID') ? GA4_PROPERTY_ID : '317253838');
        $this->loadCredentials();
    }

    /**
     * Check if valid Google Analytics credentials are loaded
     */
    public function isConfigured(): bool
    {
        return !empty($this->credentials['client_email']) && !empty($this->credentials['private_key']);
    }

    /**
     * Get the service account client email
     */
    public function getClientEmail(): ?string
    {
        return $this->credentials['client_email'] ?? null;
    }

    /**
     * Get the Google Cloud project ID
     */
    public function getProjectId(): ?string
    {
        return $this->credentials['project_id'] ?? null;
    }

    /**
     * Get the GA4 property ID
     */
    public function getPropertyId(): string
    {
        return $this->propertyId;
    }

    /**
     * Obtain an OAuth2 JWT access token for Google Analytics Data API
     */
    public function getAccessToken(): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }

        static $cachedToken = null;
        static $tokenExpiry = 0;

        if ($cachedToken !== null && time() < ($tokenExpiry - 120)) {
            return $cachedToken;
        }

        $now = time();
        $tokenUri = $this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claim = [
            'iss'   => $this->credentials['client_email'],
            'scope' => self::SCOPE,
            'aud'   => $tokenUri,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ];

        $b64Url = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $unsigned = $b64Url((string)json_encode($header)) . '.' . $b64Url((string)json_encode($claim));

        if (!openssl_sign($unsigned, $signature, $this->credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $assertion = $unsigned . '.' . $b64Url((string)$signature);

        $ch = curl_init($tokenUri);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $assertion,
        ]));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !is_string($response)) {
            return null;
        }

        $data = json_decode($response, true);
        if (!empty($data['access_token'])) {
            $cachedToken = $data['access_token'];
            $tokenExpiry = $now + (int)($data['expires_in'] ?? 3600);
            return $cachedToken;
        }

        return null;
    }

    /**
     * Execute a runReport request against the Google Analytics Data API
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>|null
     */
    public function runReport(array $body): ?array
    {
        $token = $this->getAccessToken();
        if (!$token) {
            return null;
        }

        $url = self::API_BASE . $this->propertyId . ':runReport';

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !is_string($response)) {
            return null;
        }

        return json_decode($response, true);
    }

    /**
     * Get live GA4 view count for a specific article title
     *
     * @param string $title
     * @param string $startDate
     * @param string $endDate
     * @return int|null
     */
    public function getArticleLiveViews(string $title, string $startDate = '2026-10-01', string $endDate = 'today'): ?int
    {
        $cleanTitle = trim($title);
        if ($cleanTitle === '') {
            return null;
        }

        // Search for title matching
        $body = [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'dimensions' => [['name' => 'pageTitle']],
            'dimensionFilter' => [
                'filter' => [
                    'fieldName' => 'pageTitle',
                    'stringFilter' => [
                        'matchType' => 'EXACT',
                        'value'     => $cleanTitle,
                    ],
                ],
            ],
            'metrics' => [['name' => 'screenPageViews']],
        ];

        $report = $this->runReport($body);
        if ($report && !empty($report['rows'])) {
            return (int)($report['rows'][0]['metricValues'][0]['value'] ?? 0);
        }

        // Fallback to CONTAINS with first 50 chars if exact didn't match
        $prefix = mb_substr($cleanTitle, 0, 45);
        $body['dimensionFilter']['filter']['stringFilter']['matchType'] = 'CONTAINS';
        $body['dimensionFilter']['filter']['stringFilter']['value'] = $prefix;

        $report = $this->runReport($body);
        if ($report && !empty($report['rows'])) {
            $total = 0;
            foreach ($report['rows'] as $r) {
                $total += (int)($r['metricValues'][0]['value'] ?? 0);
            }
            return $total;
        }

        return null;
    }

    /**
     * Synchronize Google Analytics views for all published articles into the local database
     *
     * @param PDO $pdo
     * @param string $startDate
     * @param string $endDate
     * @param int $limit
     * @return array{success: bool, matched_articles: int, daily_records: int, total_views: int, duration_seconds: float, error?: string}
     */
    public function syncViewsToDatabase(
        PDO $pdo,
        string $startDate = '2026-10-01',
        string $endDate = 'today',
        int $limit = 25000
    ): array {
        $startTime = microtime(true);

        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error'   => 'Google Analytics credentials (google-analytics.json) not configured.',
                'matched_articles' => 0,
                'daily_records' => 0,
                'total_views' => 0,
                'duration_seconds' => 0.0,
            ];
        }

        // 1. Load published articles since startDate into in-memory hash map for fast O(1) matching
        $stmt = $pdo->prepare("
            SELECT id, title 
            FROM articles 
            WHERE status = 'published' AND published_at >= :start_date
        ");
        $stmt->execute([':start_date' => $startDate . ' 00:00:00']);
        $articleMap = [];
        while ($row = $stmt->fetch()) {
            $titleKey = trim($row['title']);
            if ($titleKey !== '') {
                $articleMap[$titleKey] = (int)$row['id'];
            }
        }

        if (empty($articleMap)) {
            return [
                'success' => true,
                'matched_articles' => 0,
                'daily_records' => 0,
                'total_views' => 0,
                'duration_seconds' => round(microtime(true) - $startTime, 2),
            ];
        }

        // 2. Fetch GA4 daily report by pageTitle & date
        $body = [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'dimensions' => [['name' => 'pageTitle'], ['name' => 'date']],
            'metrics'    => [['name' => 'screenPageViews']],
            'limit'      => $limit,
            'orderBys'   => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
        ];

        $report = $this->runReport($body);
        if (!$report || empty($report['rows'])) {
            return [
                'success' => false,
                'error'   => 'Failed to retrieve report data from Google Analytics Data API.',
                'matched_articles' => 0,
                'daily_records' => 0,
                'total_views' => 0,
                'duration_seconds' => round(microtime(true) - $startTime, 2),
            ];
        }

        // 3. Aggregate views by article ID and day
        $dailyData = []; // [article_id => [YYYY-MM-DD => views]]
        $totalViews = []; // [article_id => total]
        $grandTotalViews = 0;
        $dailyRecordsCount = 0;

        foreach ($report['rows'] as $row) {
            $title   = trim($row['dimensionValues'][0]['value'] ?? '');
            $rawDate = $row['dimensionValues'][1]['value'] ?? ''; // Format: YYYYMMDD
            $views   = (int)($row['metricValues'][0]['value'] ?? 0);

            if ($views <= 0 || !isset($articleMap[$title])) {
                continue;
            }

            $articleId = $articleMap[$title];
            $day = substr($rawDate, 0, 4) . '-' . substr($rawDate, 4, 2) . '-' . substr($rawDate, 6, 2);

            if (!isset($dailyData[$articleId][$day])) {
                $dailyData[$articleId][$day] = 0;
                $dailyRecordsCount++;
            }
            $dailyData[$articleId][$day] += $views;

            $totalViews[$articleId] = ($totalViews[$articleId] ?? 0) + $views;
            $grandTotalViews += $views;
        }

        // 4. Batch update database tables in transaction
        $pdo->beginTransaction();
        try {
            // Prepared statement for daily table
            $dailyStmt = $pdo->prepare("
                INSERT INTO article_google_view_daily (article_id, day, views) 
                VALUES (:id, :day, :views) 
                ON DUPLICATE KEY UPDATE views = :views2
            ");

            // Prepared statement for total views table
            $totalStmt = $pdo->prepare("
                INSERT INTO article_google_views (article_id, views_before, before_until, views, filled_at, updated_at) 
                VALUES (:id, 0, '2026-10-29', :views, NOW(), NOW()) 
                ON DUPLICATE KEY UPDATE views = :views2, updated_at = NOW()
            ");

            foreach ($dailyData as $artId => $days) {
                foreach ($days as $day => $v) {
                    $dailyStmt->execute([
                        ':id'     => $artId,
                        ':day'    => $day,
                        ':views'  => $v,
                        ':views2' => $v,
                    ]);
                }
            }

            foreach ($totalViews as $artId => $tot) {
                $totalStmt->execute([
                    ':id'     => $artId,
                    ':views'  => $tot,
                    ':views2' => $tot,
                ]);
            }

            // Sync sum from daily table into article_google_views to ensure 100% mathematical consistency
            $pdo->exec("
                UPDATE article_google_views agv
                JOIN (
                    SELECT article_id, SUM(views) AS tot 
                    FROM article_google_view_daily 
                    GROUP BY article_id
                ) d ON agv.article_id = d.article_id
                SET agv.views = d.tot
                WHERE agv.views < d.tot
            ");

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return [
                'success' => false,
                'error'   => 'Database error during sync: ' . $e->getMessage(),
                'matched_articles' => 0,
                'daily_records' => 0,
                'total_views' => 0,
                'duration_seconds' => round(microtime(true) - $startTime, 2),
            ];
        }

        // Sync Web Stories GA4 views alongside articles
        $wsResult = $this->syncWebStoryViewsToDatabase($pdo, $startDate, $endDate);

        return [
            'success'             => true,
            'matched_articles'    => count($totalViews),
            'daily_records'       => $dailyRecordsCount,
            'total_views'         => $grandTotalViews,
            'matched_web_stories' => $wsResult['matched_web_stories'] ?? 0,
            'web_story_views'     => $wsResult['total_views'] ?? 0,
            'duration_seconds'    => round(microtime(true) - $startTime, 2),
        ];
    }

    /**
     * Ensure web_story_google_views table exists in MySQL
     */
    public function ensureWebStoryGoogleViewsTable(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `web_story_google_views` (
                `web_story_id` bigint unsigned NOT NULL,
                `views` bigint unsigned NOT NULL DEFAULT '0',
                `filled_at` timestamp NULL DEFAULT NULL,
                `updated_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`web_story_id`),
                KEY `web_story_google_views_filled_at_index` (`filled_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Synchronize Google Analytics views for published web stories into web_story_google_views
     *
     * @param PDO $pdo
     * @param string $startDate
     * @param string $endDate
     * @param int $limit
     * @return array{success: bool, matched_web_stories: int, total_views: int, error?: string}
     */
    public function syncWebStoryViewsToDatabase(
        PDO $pdo,
        string $startDate = '2026-10-01',
        string $endDate = 'today',
        int $limit = 10000
    ): array {
        $this->ensureWebStoryGoogleViewsTable($pdo);

        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error'   => 'Google Analytics credentials not configured.',
                'matched_web_stories' => 0,
                'total_views' => 0,
            ];
        }

        // Load published web stories slug => id map
        $stmt = $pdo->query("
            SELECT id, slug 
            FROM web_stories 
            WHERE status = 'published' AND deleted_at IS NULL AND slug IS NOT NULL AND slug != ''
        ");
        $slugMap = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $slugKey = strtolower(trim((string)$row['slug']));
            if ($slugKey !== '') {
                $slugMap[$slugKey] = (int)$row['id'];
            }
        }

        if (empty($slugMap)) {
            return [
                'success' => true,
                'matched_web_stories' => 0,
                'total_views' => 0,
            ];
        }

        // Fetch GA4 pagePath views under /web-stories/
        $body = [
            'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
            'dimensions' => [['name' => 'pagePath']],
            'dimensionFilter' => [
                'filter' => [
                    'fieldName' => 'pagePath',
                    'stringFilter' => [
                        'matchType' => 'CONTAINS',
                        'value'     => '/web-stories/',
                    ],
                ],
            ],
            'metrics'  => [['name' => 'screenPageViews']],
            'limit'    => $limit,
            'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
        ];

        $report = $this->runReport($body);
        if (!$report || !isset($report['rows'])) {
            return [
                'success' => false,
                'error'   => 'Failed to retrieve web story report data from GA4.',
                'matched_web_stories' => 0,
                'total_views' => 0,
            ];
        }

        $totalViews = [];
        $grandTotalViews = 0;

        foreach ($report['rows'] as $row) {
            $path  = trim((string)($row['dimensionValues'][0]['value'] ?? ''));
            $views = (int)($row['metricValues'][0]['value'] ?? 0);
            if ($views <= 0) {
                continue;
            }
            if (preg_match('#/web-stories/([^/?&]+)#i', $path, $m)) {
                $slugKey = strtolower(trim($m[1]));
                if (isset($slugMap[$slugKey])) {
                    $wsId = $slugMap[$slugKey];
                    $totalViews[$wsId] = ($totalViews[$wsId] ?? 0) + $views;
                    $grandTotalViews += $views;
                }
            }
        }

        if (!empty($totalViews)) {
            $upsertStmt = $pdo->prepare("
                INSERT INTO web_story_google_views (web_story_id, views, filled_at, updated_at)
                VALUES (:id, :views, NOW(), NOW())
                ON DUPLICATE KEY UPDATE views = GREATEST(views, :views2), updated_at = NOW()
            ");

            $pdo->beginTransaction();
            try {
                foreach ($totalViews as $wsId => $tot) {
                    $upsertStmt->execute([
                        ':id'     => $wsId,
                        ':views'  => $tot,
                        ':views2' => $tot,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'error'   => 'Database error during web story GA sync: ' . $e->getMessage(),
                    'matched_web_stories' => 0,
                    'total_views' => 0,
                ];
            }
        }

        return [
            'success'             => true,
            'matched_web_stories' => count($totalViews),
            'total_views'         => $grandTotalViews,
        ];
    }

    private function loadCredentials(): void
    {
        if (file_exists($this->credentialsPath) && is_readable($this->credentialsPath)) {
            $data = json_decode((string)file_get_contents($this->credentialsPath), true);
            if (is_array($data)) {
                $this->credentials = $data;
            }
        }
    }
}
