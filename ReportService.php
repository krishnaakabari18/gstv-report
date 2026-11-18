<?php
/**
 * Report Service for GSTV Newsroom Reporting
 * Computes Direct DB Views, Google Analytics Views, and Combined Performance.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/GoogleAnalyticsService.php';

class ReportService
{
    private PDO $pdo;
    private GoogleAnalyticsService $gaService;

    /**
     * Exact requested order for Direct News source
     */
    public const DIRECT_USER_ORDER = [
        'Harshad Patel',
        'Pratik Shah',
        'Hina Vaja',
        'Drashti Joshi',
        'Surbhi Vasavada',
        'Vinita Rawal',
        'Sharik Jaorawala',
        'Vishvesh',
    ];

    /**
     * Exact requested sequence across TV departments
     */
    public const TV_USER_ORDER = [
        // Buletine producer
        'Vikas',
        'Pravin',
        'Kartik',
        'Parag',
        'Sunil',
        'Faisal mansuri',
        // Copy Editor
        'Ravi',
        'Payal',
        'Aqib',
        // Video Editor
        'Shamshersingh',
        'Bhavin',
        'Kaushik',
        'Jaydeep',
        'Saniyara Madhav',
        // Gfx Departments
        'Sarju',
        'Hiren',
        'Vikram',
        'Nilesh',
        // Anchor
        'Krishna',
        'Dhawani',
        'Nirali Khatwa',
        'Shraddha Gosai',
    ];

    /**
     * Helper to get news source priority: Direct (1) -> TV (2) -> Reporter (3) -> Others (4)
     */
    public static function getSourcePriority(string $sourceName): int
    {
        $s = strtolower(trim($sourceName));
        if (str_contains($s, 'direct')) {
            return 1;
        }
        if (str_contains($s, 'tv')) {
            return 2;
        }
        if (str_contains($s, 'reporter')) {
            return 3;
        }
        return 4;
    }

    /**
     * Helper to get custom user index within Direct or TV groups
     */
    public static function getUserOrderIndex(string $userName, string $sourceName, array $directMap, array $tvMap): int
    {
        $cleanUser = strtolower(trim($userName));
        $src = strtolower(trim($sourceName));

        if (str_contains($src, 'direct')) {
            return $directMap[$cleanUser] ?? 999;
        }
        if (str_contains($src, 'tv')) {
            foreach ($tvMap as $target => $idx) {
                if ($cleanUser === $target || (str_starts_with($target, 'shraddha gosa') && str_starts_with($cleanUser, 'shraddha gosa'))) {
                    return $idx;
                }
            }
            return 999;
        }
        return 999;
    }

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDb();
        $this->gaService = new GoogleAnalyticsService();
    }

    /**
     * Get Google Analytics integration service
     */
    public function getGoogleAnalyticsService(): GoogleAnalyticsService
    {
        return $this->gaService;
    }

    /**
     * Retrieve all news sources
     *
     * @return array<int, array{id: int, name: string, is_active: int}>
     */
    public function getNewsSources(): array
    {
        $stmt = $this->pdo->query("SELECT id, name, is_active FROM news_sources ORDER BY id ASC");
        return $stmt->fetchAll();
    }

    /**
     * Retrieve all staff users who have created articles or are active
     *
     * @return array<int, array{id: int, name: string, email: string, status: string}>
     */
    public function getUsers(): array
    {
        $stmt = $this->pdo->query("
            SELECT u.id, u.name, u.email, u.status, COUNT(a.id) as article_count
            FROM staff_users u
            LEFT JOIN articles a ON a.created_by = u.id
            GROUP BY u.id, u.name, u.email, u.status
            ORDER BY u.name ASC
        ");
        return $stmt->fetchAll();
    }

    /**
     * Get the earliest and latest article publication dates in the database
     *
     * @return array{min_date: string, max_date: string}
     */
    public function getDateBounds(): array
    {
        $stmt = $this->pdo->query("
            SELECT 
                DATE(MIN(published_at)) as min_date,
                DATE(MAX(published_at)) as max_date
            FROM articles 
            WHERE status = 'published' AND published_at IS NOT NULL
        ");
        $row = $stmt->fetch();
        return [
            'min_date' => $row['min_date'] ?? '2024-03-20',
            'max_date' => $row['max_date'] ?? date('Y-m-d'),
        ];
    }

    /**
     * Fetch aggregated report data matching given filters, combining Direct DB Views with Google Analytics Views
     *
     * @param array{
     *     start_date?: string,
     *     end_date?: string,
     *     source_id?: string|int,
     *     user_id?: string|int,
     *     group_by?: string,
     *     sort_by?: string,
     *     date_field?: string
     * } $filters
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     dates: array<string, array{date: string, label: string, short_label: string, day: string}>,
     *     date_totals: array<string, array{total_stories: int, db_views: int, ga_views: int, min_views: int, max_views: int, total_views: int}>,
     *     summary: array<string, mixed>,
     *     applied_filters: array<string, mixed>
     * }
     */
    public function getReportData(array $filters): array
    {
        $dateField = ($filters['date_field'] ?? 'published_at') === 'created_at' ? 'created_at' : 'published_at';
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : '2026-10-01';
        $endDate   = !empty($filters['end_date'])   ? $filters['end_date']   : date('Y-m-d');
        $sourceId  = $filters['source_id'] ?? 'all';
        $userId    = $filters['user_id'] ?? 'all';
        $groupBy   = ($filters['group_by'] ?? 'user_source') === 'user_only' ? 'user_only' : 'user_source';
        $sortBy    = $filters['sort_by'] ?? 'source_priority';

        // Normalize dates
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // Generate full list of calendar dates between start_date and end_date
        $dates = [];
        $current = new DateTime($startDate);
        $endObj = new DateTime($endDate);
        while ($current <= $endObj) {
            $dStr = $current->format('Y-m-d');
            $dates[$dStr] = [
                'date'        => $dStr,
                'label'       => $current->format('j M'),
                'short_label' => $current->format('j M'),
                'day'         => $current->format('D'),
            ];
            $current->modify('+1 day');
        }

        $where = ["a.status = 'published'"];
        $params = [];

        // Date range condition
        $where[] = "a.{$dateField} >= :start_datetime";
        $params[':start_datetime'] = $startDate . ' 00:00:00';

        $where[] = "a.{$dateField} <= :end_datetime";
        $params[':end_datetime'] = $endDate . ' 23:59:59';

        // News Source filter
        if ($sourceId !== 'all' && $sourceId !== '') {
            if ($sourceId === 'unassigned' || $sourceId === 'null') {
                $where[] = "a.source_id IS NULL";
            } else {
                $where[] = "a.source_id = :source_id";
                $params[':source_id'] = (int) $sourceId;
            }
        }

        // User filter
        if ($userId !== 'all' && $userId !== '') {
            $where[] = "a.created_by = :user_id";
            $params[':user_id'] = (int) $userId;
        }

        $whereSql = implode(' AND ', $where);

        // View calculation expressions:
        // Direct Database Views (content_stats.views_total)
        $dbViewSql = "COALESCE(cs.views_total, 0)";
        // Google Analytics Views (article_google_views.views)
        $gaViewSql = "COALESCE(agv.views, 0)";
        // Combined Views (Direct DB Views + Google Analytics Views)
        $combinedViewSql = "({$dbViewSql} + {$gaViewSql})";

        if ($groupBy === 'user_only') {
            $selectFields = "
                u.id AS user_id,
                u.name AS user_name,
                u.email AS user_email,
                'All Sources' AS source_name,
                0 AS source_id,
                COUNT(a.id) AS total_stories,
                COALESCE(SUM({$dbViewSql}), 0) AS db_views_total,
                COALESCE(SUM({$gaViewSql}), 0) AS ga_views_total,
                COALESCE(SUM({$combinedViewSql}), 0) AS combined_views_total,
                COALESCE(MIN({$combinedViewSql}), 0) AS min_views,
                COALESCE(MAX({$combinedViewSql}), 0) AS max_views,
                COALESCE(ROUND(AVG({$combinedViewSql}), 1), 0) AS avg_views
            ";
            $groupBySql = "GROUP BY u.id, u.name, u.email";
            $dailyGroupBySql = "GROUP BY u.id, DATE(a.{$dateField})";
            $dailySelect = "u.id AS user_id, 0 AS source_id";
        } else {
            $selectFields = "
                u.id AS user_id,
                u.name AS user_name,
                u.email AS user_email,
                COALESCE(ns.id, 0) AS source_id,
                COALESCE(ns.name, 'Unassigned / Direct') AS source_name,
                COUNT(a.id) AS total_stories,
                COALESCE(SUM({$dbViewSql}), 0) AS db_views_total,
                COALESCE(SUM({$gaViewSql}), 0) AS ga_views_total,
                COALESCE(SUM({$combinedViewSql}), 0) AS combined_views_total,
                COALESCE(MIN({$combinedViewSql}), 0) AS min_views,
                COALESCE(MAX({$combinedViewSql}), 0) AS max_views,
                COALESCE(ROUND(AVG({$combinedViewSql}), 1), 0) AS avg_views
            ";
            $groupBySql = "GROUP BY u.id, u.name, u.email, ns.id, ns.name";
            $dailyGroupBySql = "GROUP BY u.id, ns.id, DATE(a.{$dateField})";
            $dailySelect = "u.id AS user_id, COALESCE(ns.id, 0) AS source_id";
        }

        // Source priority order: Direct users first, then TV users, then Reporter users
        // Compatible with MySQL sql_mode = only_full_group_by
        $sourcePrioritySql = "CASE 
            WHEN LOWER(source_name) LIKE '%direct%' THEN 1
            WHEN LOWER(source_name) LIKE '%tv%' THEN 2
            WHEN LOWER(source_name) LIKE '%reporter%' THEN 3
            ELSE 4
        END ASC";

        // Sorting
        $orderBySql = match ($sortBy) {
            'stories_asc'     => "ORDER BY total_stories ASC, user_name ASC",
            'stories_desc'    => "ORDER BY total_stories DESC, combined_views_total DESC",
            'views_desc'      => "ORDER BY combined_views_total DESC, total_stories DESC",
            'views_asc'       => "ORDER BY combined_views_total ASC, total_stories ASC",
            'db_views_desc'   => "ORDER BY db_views_total DESC, total_stories DESC",
            'ga_views_desc'   => "ORDER BY ga_views_total DESC, total_stories DESC",
            'max_views_desc'  => "ORDER BY max_views DESC, total_stories DESC",
            'min_views_asc'   => "ORDER BY min_views ASC, total_stories DESC",
            'user_asc'        => "ORDER BY user_name ASC, source_name ASC",
            'source_asc'      => "ORDER BY {$sourcePrioritySql}, total_stories DESC",
            'source_priority' => "ORDER BY {$sourcePrioritySql}, total_stories DESC, combined_views_total DESC",
            default           => ($groupBy === 'user_only') 
                ? "ORDER BY total_stories DESC, combined_views_total DESC" 
                : "ORDER BY {$sourcePrioritySql}, total_stories DESC, combined_views_total DESC",
        };

        // 1. Overall Summary Query
        $sql = "
            SELECT {$selectFields}
            FROM articles a
            JOIN staff_users u ON a.created_by = u.id
            LEFT JOIN news_sources ns ON a.source_id = ns.id
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            {$groupBySql}
            {$orderBySql}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        // 2. Daily Breakdown Query (combining DB + GA views per day)
        $dailySql = "
            SELECT 
                {$dailySelect},
                DATE(a.{$dateField}) AS story_date,
                COUNT(a.id) AS daily_stories,
                COALESCE(SUM({$dbViewSql}), 0) AS daily_db_views,
                COALESCE(SUM({$gaViewSql}), 0) AS daily_ga_views,
                COALESCE(SUM({$combinedViewSql}), 0) AS daily_total_views,
                COALESCE(MIN({$combinedViewSql}), 0) AS daily_min_views,
                COALESCE(MAX({$combinedViewSql}), 0) AS daily_max_views
            FROM articles a
            JOIN staff_users u ON a.created_by = u.id
            LEFT JOIN news_sources ns ON a.source_id = ns.id
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            {$dailyGroupBySql}
        ";

        $dailyStmt = $this->pdo->prepare($dailySql);
        $dailyStmt->execute($params);
        $dailyResults = $dailyStmt->fetchAll();

        // Index daily results by: "userId_sourceId_date"
        $dailyMap = [];
        $dateTotals = [];
        foreach ($dates as $dStr => $dInfo) {
            $dateTotals[$dStr] = [
                'total_stories' => 0,
                'db_views'      => 0,
                'ga_views'      => 0,
                'total_views'   => 0,
                'min_views'     => null,
                'max_views'     => 0,
            ];
        }

        foreach ($dailyResults as $dr) {
            $uId = (int)$dr['user_id'];
            $sId = (int)$dr['source_id'];
            $dStr = $dr['story_date'];
            $stories = (int)$dr['daily_stories'];
            $dbV  = (int)$dr['daily_db_views'];
            $gaV  = (int)$dr['daily_ga_views'];
            $totV = (int)$dr['daily_total_views'];
            $minV = (int)$dr['daily_min_views'];
            $maxV = (int)$dr['daily_max_views'];

            $key = "{$uId}_{$sId}_{$dStr}";
            $dailyMap[$key] = [
                'stories'     => $stories,
                'db_views'    => $dbV,
                'ga_views'    => $gaV,
                'total_views' => $totV,
                'min_views'   => $minV,
                'max_views'   => $maxV,
            ];

            // Accumulate date-wise overall totals
            if (isset($dateTotals[$dStr])) {
                $dateTotals[$dStr]['total_stories'] += $stories;
                $dateTotals[$dStr]['db_views']      += $dbV;
                $dateTotals[$dStr]['ga_views']      += $gaV;
                $dateTotals[$dStr]['total_views']   += $totV;
                if ($dateTotals[$dStr]['min_views'] === null || $minV < $dateTotals[$dStr]['min_views']) {
                    $dateTotals[$dStr]['min_views'] = $minV;
                }
                if ($maxV > $dateTotals[$dStr]['max_views']) {
                    $dateTotals[$dStr]['max_views'] = $maxV;
                }
            }
        }

        // Clean up dateTotals nulls
        foreach ($dateTotals as $dStr => &$dt) {
            if ($dt['min_views'] === null) {
                $dt['min_views'] = 0;
            }
        }
        unset($dt);

        // Calculate aggregate summaries across all returned rows
        $totalStoriesSum = 0;
        $totalDbViewsSum = 0;
        $totalGaViewsSum = 0;
        $totalViewsSum   = 0;
        $overallMinViews = null;
        $overallMaxViews = 0;
        $distinctUsers   = [];
        $distinctSources = [];

        foreach ($rows as &$row) {
            $row['total_stories']         = (int) $row['total_stories'];
            $row['db_views_total']        = (int) $row['db_views_total'];
            $row['ga_views_total']        = (int) $row['ga_views_total'];
            $row['combined_views_total']   = (int) $row['combined_views_total'];
            $row['total_views']           = $row['combined_views_total']; // alias for compatibility
            $row['min_views']             = (int) $row['min_views'];
            $row['max_views']             = (int) $row['max_views'];
            $row['avg_views']             = (float) $row['avg_views'];

            $totalStoriesSum += $row['total_stories'];
            $totalDbViewsSum += $row['db_views_total'];
            $totalGaViewsSum += $row['ga_views_total'];
            $totalViewsSum   += $row['combined_views_total'];

            if ($overallMinViews === null || $row['min_views'] < $overallMinViews) {
                $overallMinViews = $row['min_views'];
            }
            if ($row['max_views'] > $overallMaxViews) {
                $overallMaxViews = $row['max_views'];
            }

            $distinctUsers[$row['user_id']] = true;
            $distinctSources[$row['source_id']] = true;

            // Attach daily breakdown for every date in range
            $row['daily'] = [];
            foreach ($dates as $dStr => $dInfo) {
                $key = "{$row['user_id']}_{$row['source_id']}_{$dStr}";
                if (isset($dailyMap[$key])) {
                    $row['daily'][$dStr] = $dailyMap[$key];
                } else {
                    $row['daily'][$dStr] = [
                        'stories'     => 0,
                        'db_views'    => 0,
                        'ga_views'    => 0,
                        'total_views' => 0,
                        'min_views'   => 0,
                        'max_views'   => 0,
                    ];
                }
            }
        }
        unset($row);

        // Custom Sequence Ordering: When sort_by is 'source_priority', 'source_asc', empty, or default
        // Sort by Direct (in exact requested order) -> TV (in exact requested order) -> Reporter -> Others
        if ($sortBy === 'source_priority' || $sortBy === 'source_asc' || empty($sortBy) || $sortBy === 'default') {
            $directMap = [];
            foreach (self::DIRECT_USER_ORDER as $idx => $name) {
                $directMap[strtolower(trim($name))] = $idx;
            }

            $tvMap = [];
            foreach (self::TV_USER_ORDER as $idx => $name) {
                $tvMap[strtolower(trim($name))] = $idx;
            }

            usort($rows, function ($a, $b) use ($directMap, $tvMap) {
                $pA = self::getSourcePriority($a['source_name'] ?? '');
                $pB = self::getSourcePriority($b['source_name'] ?? '');
                if ($pA !== $pB) {
                    return $pA <=> $pB;
                }

                $uIdxA = self::getUserOrderIndex($a['user_name'] ?? '', $a['source_name'] ?? '', $directMap, $tvMap);
                $uIdxB = self::getUserOrderIndex($b['user_name'] ?? '', $b['source_name'] ?? '', $directMap, $tvMap);
                if ($uIdxA !== $uIdxB) {
                    return $uIdxA <=> $uIdxB;
                }

                if ($b['total_stories'] !== $a['total_stories']) {
                    return $b['total_stories'] <=> $a['total_stories'];
                }

                if ($b['combined_views_total'] !== $a['combined_views_total']) {
                    return $b['combined_views_total'] <=> $a['combined_views_total'];
                }

                return strcasecmp($a['user_name'] ?? '', $b['user_name'] ?? '');
            });
        }

        $summary = [
            'total_rows'           => count($rows),
            'distinct_users'       => count($distinctUsers),
            'distinct_sources'     => count($distinctSources),
            'total_stories'        => $totalStoriesSum,
            'db_views_total'       => $totalDbViewsSum,
            'ga_views_total'       => $totalGaViewsSum,
            'combined_views_total' => $totalViewsSum,
            'total_views'          => $totalViewsSum,
            'overall_min_views'    => $overallMinViews ?? 0,
            'overall_max_views'    => $overallMaxViews,
            'overall_avg_views'    => $totalStoriesSum > 0 ? round($totalViewsSum / $totalStoriesSum, 1) : 0,
            'ga_configured'        => $this->gaService->isConfigured(),
            'ga_service_email'     => $this->gaService->getClientEmail(),
        ];

        return [
            'rows'            => $rows,
            'dates'           => $dates,
            'date_totals'     => $dateTotals,
            'summary'         => $summary,
            'applied_filters' => [
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'source_id'  => $sourceId,
                'user_id'    => $userId,
                'group_by'   => $groupBy,
                'sort_by'    => $sortBy,
                'date_field' => $dateField,
            ],
        ];
    }

    /**
     * Retrieve individual top stories for drill-down inspection
     *
     * @param int $userId
     * @param string|int $sourceId
     * @param string $startDate
     * @param string $endDate
     * @param string $dateField
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getTopStories(
        int $userId,
        string|int $sourceId,
        string $startDate,
        string $endDate,
        string $dateField = 'published_at',
        int $limit = 25
    ): array {
        $viewCalc = "(COALESCE(cs.views_total, 0) + COALESCE(agv.views, 0))";
        $dateCol = $dateField === 'created_at' ? 'created_at' : 'published_at';

        $where = [
            "a.status = 'published'",
            "a.created_by = :user_id",
            "a.{$dateCol} >= :start_datetime",
            "a.{$dateCol} <= :end_datetime"
        ];
        $params = [
            ':user_id'        => $userId,
            ':start_datetime' => $startDate . ' 00:00:00',
            ':end_datetime'   => $endDate . ' 23:59:59',
        ];

        if ($sourceId !== 'all' && $sourceId !== '') {
            if ($sourceId === 'unassigned' || $sourceId === 'null' || $sourceId === 0 || $sourceId === '0') {
                $where[] = "a.source_id IS NULL";
            } else {
                $where[] = "a.source_id = :source_id";
                $params[':source_id'] = (int) $sourceId;
            }
        }

        $whereSql = implode(' AND ', $where);

        $sql = "
            SELECT 
                a.id,
                a.title,
                a.type,
                a.slug,
                a.published_at,
                a.created_at,
                COALESCE(ns.name, 'Unassigned / Direct') as source_name,
                {$viewCalc} as views_count,
                COALESCE(cs.views_total, 0) as our_views,
                COALESCE(agv.views, 0) as ga_views
            FROM articles a
            LEFT JOIN news_sources ns ON a.source_id = ns.id
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            ORDER BY views_count DESC
            LIMIT {$limit}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
