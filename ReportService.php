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
     * Exact requested TV departments and sequence
     */
    public const TV_DEPARTMENTS = [
        'Buletine producer' => [
            'Vikas',
            'Pravin',
            'Kartik',
            'Parag',
            'Sunil',
            'Faisal mansuri',
        ],
        'Copy editor' => [
            'Ravi',
            'Payal',
            'Aqib',
        ],
        'Video editor' => [
            'Shamshersingh',
            'Bhavin',
            'Kaushik',
            'Jaydeep',
            'Saniyara Madhav',
        ],
        'Gfx departments' => [
            'Sarju',
            'Hiren',
            'Vikram',
            'Nilesh',
        ],
        'Anchor' => [
            'Krishna',
            'Dhawani',
            'Nirali Khatwa',
            'Shraddha Gosai',
        ],
    ];

    /**
     * Exact requested sequence across TV departments (flattened)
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
     * Retrieve all staff users who have created articles or are active (excluding GSTV Admin)
     *
     * @return array<int, array{id: int, name: string, email: string, status: string}>
     */
    public function getUsers(): array
    {
        $stmt = $this->pdo->query("
            SELECT u.id, u.name, u.email, u.status, COUNT(a.id) as article_count
            FROM staff_users u
            LEFT JOIN articles a ON a.created_by = u.id
            WHERE u.status = 'active' AND u.name != 'GSTV Admin'
            GROUP BY u.id, u.name, u.email, u.status
            ORDER BY u.name ASC
        ");
        return $stmt->fetchAll();
    }

    /**
     * Retrieve active staff users roster matching Daily Report
     * Excludes GSTV Admin and non-newsroom accounts
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveStaffRoster(?int $filterSourceId = null, ?int $filterUserId = null): array
    {
        $sqlUsers = "
            SELECT 
                u.id, 
                u.name, 
                u.email, 
                u.status,
                u.default_news_source_id,
                ns.name as default_source_name,
                (
                    SELECT r.name 
                    FROM model_has_roles mhr 
                    JOIN roles r ON r.id = mhr.role_id 
                    WHERE mhr.model_id = u.id AND mhr.model_type = 'staff_user' AND r.name = 'Reporter'
                    LIMIT 1
                ) as reporter_role
            FROM staff_users u
            LEFT JOIN news_sources ns ON ns.id = u.default_news_source_id
            WHERE u.status = 'active'
            ORDER BY u.name ASC
        ";
        $activeStaff = $this->pdo->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC);

        $directUsers = [];
        $tvUsers = [];
        $reporterUsers = [];

        foreach ($activeStaff as $u) {
            // Exclude GSTV Admin specifically requested
            if (strcasecmp(trim($u['name']), 'GSTV Admin') === 0) {
                continue;
            }

            if ($filterUserId !== null && (int)$u['id'] !== $filterUserId) {
                continue;
            }

            if ($u['reporter_role'] === 'Reporter' || (int)$u['default_news_source_id'] === 3) {
                if ($filterSourceId === null || $filterSourceId === 3) {
                    $reporterUsers[] = array_merge($u, [
                        'source_name' => 'Reporter',
                        'source_id'   => 3,
                        'department'  => 'Reporter',
                    ]);
                }
            } elseif ((int)$u['default_news_source_id'] === 1 || strcasecmp((string)$u['default_source_name'], 'TV') === 0) {
                if ($filterSourceId === null || $filterSourceId === 1) {
                    $dept = 'Other TV Staff';
                    $deptOrder = 99;
                    $userOrder = 999;
                    $cleanName = strtolower(trim($u['name']));

                    $dIdx = 0;
                    foreach (self::TV_DEPARTMENTS as $dName => $members) {
                        $dIdx++;
                        foreach ($members as $mIdx => $mName) {
                            $target = strtolower(trim($mName));
                            if ($cleanName === $target || (str_starts_with($target, 'shraddha gosa') && str_starts_with($cleanName, 'shraddha gosa'))) {
                                $dept = $dName;
                                $deptOrder = $dIdx;
                                $userOrder = $mIdx;
                                break 2;
                            }
                        }
                    }
                    $tvUsers[] = array_merge($u, [
                        'source_name' => 'TV',
                        'source_id'   => 1,
                        'department'  => $dept,
                        'dept_order'  => $deptOrder,
                        'user_order'  => $userOrder,
                    ]);
                }
            } elseif ((int)$u['default_news_source_id'] === 2 || strcasecmp((string)$u['default_source_name'], 'Direct') === 0) {
                if ($filterSourceId === null || $filterSourceId === 2) {
                    $cleanName = strtolower(trim($u['name']));
                    $uOrder = 999;
                    foreach (self::DIRECT_USER_ORDER as $idx => $dName) {
                        if ($cleanName === strtolower(trim($dName))) {
                            $uOrder = $idx;
                            break;
                        }
                    }
                    $directUsers[] = array_merge($u, [
                        'source_name' => 'Direct',
                        'source_id'   => 2,
                        'department'  => null,
                        'user_order'  => $uOrder,
                    ]);
                }
            }
        }

        // Sort Direct
        usort($directUsers, fn($a, $b) => ($a['user_order'] ?? 999) <=> ($b['user_order'] ?? 999));

        // Sort TV by dept_order then user_order
        usort($tvUsers, function($a, $b) {
            if ($a['dept_order'] !== $b['dept_order']) return $a['dept_order'] <=> $b['dept_order'];
            if ($a['user_order'] !== $b['user_order']) return $a['user_order'] <=> $b['user_order'];
            return strcasecmp($a['name'], $b['name']);
        });

        // Reporter default alphabetical
        usort($reporterUsers, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        return array_merge($directUsers, $tvUsers, $reporterUsers);
    }

    /**
     * Get the earliest and latest article publication dates in the database (IST)
     *
     * @return array{min_date: string, max_date: string}
     */
    public function getDateBounds(): array
    {
        $stmt = $this->pdo->query("
            SELECT 
                DATE(CONVERT_TZ(MIN(COALESCE(first_published_at, published_at)), '+00:00', '+05:30')) as min_date,
                DATE(CONVERT_TZ(MAX(COALESCE(first_published_at, published_at)), '+00:00', '+05:30')) as max_date
            FROM articles 
            WHERE status = 'published' AND COALESCE(first_published_at, published_at) IS NOT NULL
        ");
        $row = $stmt->fetch();
        return [
            'min_date' => $row['min_date'] ?? '2024-03-20',
            'max_date' => $row['max_date'] ?? date('Y-m-d'),
        ];
    }

    /**
     * SQL expression resolving an article's attributed staff user ID (matches DailyReportService):
     * primary linked author's staff_user_id, falling back to articles.created_by.
     */
    private function getEffectiveArticleUserSql(): string
    {
        return "COALESCE(
            NULLIF((
                SELECT au.staff_user_id
                FROM article_authors aa
                JOIN authors au ON au.id = aa.author_id
                WHERE aa.article_id = a.id AND au.staff_user_id IS NOT NULL
                ORDER BY aa.position ASC
                LIMIT 1
            ), 0),
            a.created_by
        )";
    }

    /**
     * Convert IST local YYYY-MM-DD start/end dates into UTC datetime bounds.
     *
     * @return array{from_utc: string, until_utc: string}
     */
    private function getUtcDateBounds(string $startDate, string $endDate): array
    {
        $tzIst = new DateTimeZone('Asia/Kolkata');
        $tzUtc = new DateTimeZone('UTC');

        $startLocal = new DateTimeImmutable($startDate . ' 00:00:00', $tzIst);
        $endLocal   = new DateTimeImmutable($endDate . ' 23:59:59', $tzIst);

        return [
            'from_utc'  => $startLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
            'until_utc' => $endLocal->setTimezone($tzUtc)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Build article date column, IST date grouping expression, and query bounds.
     * Note: articles.published_at / first_published_at are stored in UTC, while articles.created_at is stored in IST.
     *
     * @return array{date_expr: string, ist_date_expr: string, start_dt: string, end_dt: string}
     */
    private function getArticleDateConfig(string $dateField, string $startDate, string $endDate): array
    {
        if ($dateField === 'created_at') {
            return [
                'date_expr'     => 'a.created_at',
                'ist_date_expr' => 'DATE(a.created_at)',
                'start_dt'      => $startDate . ' 00:00:00',
                'end_dt'        => $endDate . ' 23:59:59',
            ];
        }

        $utcBounds = $this->getUtcDateBounds($startDate, $endDate);
        $dateExpr = 'COALESCE(a.first_published_at, a.published_at)';

        return [
            'date_expr'     => $dateExpr,
            'ist_date_expr' => "DATE(CONVERT_TZ({$dateExpr}, '+00:00', '+05:30'))",
            'start_dt'      => $utcBounds['from_utc'],
            'end_dt'        => $utcBounds['until_utc'],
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
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $dateField = ($filters['date_field'] ?? 'published_at') === 'created_at' ? 'created_at' : 'published_at';
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : $yesterday;
        $endDate   = !empty($filters['end_date'])   ? $filters['end_date']   : $yesterday;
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

        $articleDateCfg = $this->getArticleDateConfig($dateField, $startDate, $endDate);
        $articleDateExpr = $articleDateCfg['date_expr'];
        $articleIstDateExpr = $articleDateCfg['ist_date_expr'];
        $effectiveUserExpr = $this->getEffectiveArticleUserSql();

        $where = ["a.status = 'published'"];
        $params = [];

        // Date range condition (IST day bounds converted to UTC for publish dates)
        $where[] = "{$articleDateExpr} >= :start_datetime";
        $params[':start_datetime'] = $articleDateCfg['start_dt'];

        $where[] = "{$articleDateExpr} <= :end_datetime";
        $params[':end_datetime'] = $articleDateCfg['end_dt'];

        // Filter IDs
        $filterSourceId = ($sourceId !== 'all' && $sourceId !== '' && is_numeric($sourceId)) ? (int)$sourceId : null;
        $filterUserId   = ($userId !== 'all' && $userId !== '' && is_numeric($userId)) ? (int)$userId : null;

        if ($filterSourceId !== null) {
            $where[] = "a.source_id = :source_id";
            $params[':source_id'] = $filterSourceId;
        } elseif ($sourceId === 'unassigned' || $sourceId === 'null' || $sourceId === '0') {
            $where[] = "a.source_id IS NULL";
        }

        if ($filterUserId !== null) {
            $params[':user_id'] = $filterUserId;
        }

        $whereSql = implode(' AND ', $where);
        $havingUserSql = ($filterUserId !== null) ? 'HAVING user_id = :user_id' : '';

        // View calculation expressions:
        $dbViewSql = "COALESCE(cs.views_total, 0)";
        $gaViewSql = "COALESCE(agv.views, 0)";
        $combinedViewSql = "({$dbViewSql} + {$gaViewSql})";

        // 1. Overall Summary Query (grouped by attributed staff user ID)
        $sql = "
            SELECT 
                {$effectiveUserExpr} AS user_id,
                COUNT(DISTINCT a.id) AS total_stories,
                COALESCE(SUM({$dbViewSql}), 0) AS db_views_total,
                COALESCE(SUM({$gaViewSql}), 0) AS ga_views_total,
                COALESCE(SUM({$combinedViewSql}), 0) AS combined_views_total,
                COALESCE(MIN({$combinedViewSql}), 0) AS min_views,
                COALESCE(MAX({$combinedViewSql}), 0) AS max_views,
                COALESCE(ROUND(AVG({$combinedViewSql}), 1), 0) AS avg_views
            FROM articles a
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            GROUP BY user_id
            {$havingUserSql}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $statsRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $userStatsMap = [];
        foreach ($statsRows as $sr) {
            $userStatsMap[(int)$sr['user_id']] = $sr;
        }

        // 1b. Ensure Web Story GA table exists & auto-sync when empty or stale (> 6 hours)
        $this->gaService->ensureWebStoryGoogleViewsTable($this->pdo);
        try {
            $wsMeta = $this->pdo->query("
                SELECT COUNT(*) AS cnt, MAX(updated_at) AS last_upd
                FROM web_story_google_views
            ")->fetch(PDO::FETCH_ASSOC);
            $wsGaCount = (int)($wsMeta['cnt'] ?? 0);
            $lastUpd   = $wsMeta['last_upd'] ?? null;
            $isStale   = empty($lastUpd) || (strtotime((string)$lastUpd) < (time() - 21600));
            if (($wsGaCount === 0 || $isStale) && $this->gaService->isConfigured()) {
                $syncFrom = ($startDate < '2026-05-01') ? '2026-05-01' : (($startDate < '2026-10-01') ? $startDate : '2026-10-01');
                $this->gaService->syncWebStoryViewsToDatabase($this->pdo, $syncFrom, 'today');
            }
        } catch (Throwable $e) {
            // Gracefully fall back to 0 GA views if GA API is unavailable
        }

        // 1c. Web Stories Summary Query (Direct DB content_stats + GA4 web_story_google_views; timestamps stored in UTC)
        $wsUtcBounds = $this->getUtcDateBounds($startDate, $endDate);
        $wsWhere = ["ws.status = 'published'", "ws.deleted_at IS NULL"];
        $wsParams = [
            ':start_datetime' => $wsUtcBounds['from_utc'],
            ':end_datetime'   => $wsUtcBounds['until_utc'],
        ];
        $wsWhere[] = "ws.{$dateField} >= :start_datetime";
        $wsWhere[] = "ws.{$dateField} <= :end_datetime";
        if ($filterUserId !== null) {
            $wsWhere[] = "ws.created_by = :user_id";
            $wsParams[':user_id'] = $filterUserId;
        }
        $wsWhereSql = implode(' AND ', $wsWhere);

        $wsDbViewSql   = "COALESCE(ws_cs.views_total, 0)";
        $wsGaViewSql   = "COALESCE(ws_gv.views, 0)";
        $wsCombinedSql = "({$wsDbViewSql} + {$wsGaViewSql})";

        $wsSql = "
            SELECT 
                ws.created_by AS user_id,
                COUNT(DISTINCT ws.id) AS ws_count,
                COALESCE(SUM({$wsDbViewSql}), 0) AS ws_db_views_total,
                COALESCE(SUM({$wsGaViewSql}), 0) AS ws_ga_views_total,
                COALESCE(SUM({$wsCombinedSql}), 0) AS ws_combined_views_total,
                COALESCE(MIN({$wsCombinedSql}), 0) AS ws_min_views,
                COALESCE(MAX({$wsCombinedSql}), 0) AS ws_max_views
            FROM web_stories ws
            LEFT JOIN content_stats ws_cs ON ws_cs.content_id = ws.id AND ws_cs.content_type = 'web_story'
            LEFT JOIN web_story_google_views ws_gv ON ws_gv.web_story_id = ws.id
            WHERE {$wsWhereSql}
            GROUP BY ws.created_by
        ";
        $wsStmt = $this->pdo->prepare($wsSql);
        $wsStmt->execute($wsParams);
        $wsStatsRows = $wsStmt->fetchAll(PDO::FETCH_ASSOC);

        $userWsStatsMap = [];
        foreach ($wsStatsRows as $wsr) {
            $userWsStatsMap[(int)$wsr['user_id']] = $wsr;
        }

        // 2. Daily Breakdown Query (combining DB + GA views per IST day per user)
        $dailySql = "
            SELECT 
                {$effectiveUserExpr} AS user_id,
                {$articleIstDateExpr} AS story_date,
                COUNT(DISTINCT a.id) AS daily_stories,
                COALESCE(SUM({$dbViewSql}), 0) AS daily_db_views,
                COALESCE(SUM({$gaViewSql}), 0) AS daily_ga_views,
                COALESCE(SUM({$combinedViewSql}), 0) AS daily_total_views,
                COALESCE(MIN({$combinedViewSql}), 0) AS daily_min_views,
                COALESCE(MAX({$combinedViewSql}), 0) AS daily_max_views
            FROM articles a
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            GROUP BY user_id, story_date
            {$havingUserSql}
        ";

        $dailyStmt = $this->pdo->prepare($dailySql);
        $dailyStmt->execute($params);
        $dailyResults = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);

        // Index daily results by: "userId_date"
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
                'ws_count'      => 0,
                'ws_db_views'   => 0,
                'ws_ga_views'   => 0,
                'ws_total_views'=> 0,
                'ws_min_views'  => null,
                'ws_max_views'  => 0,
            ];
        }

        foreach ($dailyResults as $dr) {
            $uId = (int)$dr['user_id'];
            $dStr = $dr['story_date'];
            $stories = (int)$dr['daily_stories'];
            $dbV  = (int)$dr['daily_db_views'];
            $gaV  = (int)$dr['daily_ga_views'];
            $totV = (int)$dr['daily_total_views'];
            $minV = (int)$dr['daily_min_views'];
            $maxV = (int)$dr['daily_max_views'];

            $key = "{$uId}_{$dStr}";
            $dailyMap[$key] = [
                'stories'       => $stories,
                'db_views'      => $dbV,
                'ga_views'      => $gaV,
                'total_views'   => $totV,
                'min_views'     => $minV,
                'max_views'     => $maxV,
                'ws_count'      => 0,
                'ws_db_views'   => 0,
                'ws_ga_views'   => 0,
                'ws_total_views'=> 0,
                'ws_min_views'  => 0,
                'ws_max_views'  => 0,
            ];

            if (isset($dateTotals[$dStr])) {
                $dateTotals[$dStr]['total_stories'] += $stories;
                $dateTotals[$dStr]['db_views']      += $dbV;
                $dateTotals[$dStr]['ga_views']      += $gaV;
                $dateTotals[$dStr]['total_views']   += $totV;
                if ($dateTotals[$dStr]['min_views'] === null || ($minV > 0 && $minV < $dateTotals[$dStr]['min_views'])) {
                    $dateTotals[$dStr]['min_views'] = $minV;
                }
                if ($maxV > $dateTotals[$dStr]['max_views']) {
                    $dateTotals[$dStr]['max_views'] = $maxV;
                }
            }
        }

        // 2b. Daily Breakdown Query for Web Stories (combining DB + GA views per IST day per user)
        $wsDailySql = "
            SELECT 
                ws.created_by AS user_id,
                DATE(CONVERT_TZ(ws.{$dateField}, '+00:00', '+05:30')) AS ws_date,
                COUNT(DISTINCT ws.id) AS daily_ws_count,
                COALESCE(SUM({$wsDbViewSql}), 0) AS daily_ws_db_views,
                COALESCE(SUM({$wsGaViewSql}), 0) AS daily_ws_ga_views,
                COALESCE(SUM({$wsCombinedSql}), 0) AS daily_ws_total_views,
                COALESCE(MIN({$wsCombinedSql}), 0) AS daily_ws_min_views,
                COALESCE(MAX({$wsCombinedSql}), 0) AS daily_ws_max_views
            FROM web_stories ws
            LEFT JOIN content_stats ws_cs ON ws_cs.content_id = ws.id AND ws_cs.content_type = 'web_story'
            LEFT JOIN web_story_google_views ws_gv ON ws_gv.web_story_id = ws.id
            WHERE {$wsWhereSql}
            GROUP BY ws.created_by, ws_date
        ";
        $wsDailyStmt = $this->pdo->prepare($wsDailySql);
        $wsDailyStmt->execute($wsParams);
        $wsDailyResults = $wsDailyStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($wsDailyResults as $wdr) {
            $uId   = (int)$wdr['user_id'];
            $dStr  = $wdr['ws_date'];
            $wsCnt = (int)$wdr['daily_ws_count'];
            $wsDb  = (int)$wdr['daily_ws_db_views'];
            $wsGa  = (int)$wdr['daily_ws_ga_views'];
            $wsTot = (int)$wdr['daily_ws_total_views'];
            $wsMin = (int)$wdr['daily_ws_min_views'];
            $wsMax = (int)$wdr['daily_ws_max_views'];

            $key = "{$uId}_{$dStr}";
            if (!isset($dailyMap[$key])) {
                $dailyMap[$key] = [
                    'stories'       => 0,
                    'db_views'      => 0,
                    'ga_views'      => 0,
                    'total_views'   => 0,
                    'min_views'     => 0,
                    'max_views'     => 0,
                    'ws_count'      => 0,
                    'ws_db_views'   => 0,
                    'ws_ga_views'   => 0,
                    'ws_total_views'=> 0,
                    'ws_min_views'  => 0,
                    'ws_max_views'  => 0,
                ];
            }
            $dailyMap[$key]['ws_count']       = $wsCnt;
            $dailyMap[$key]['ws_db_views']    = $wsDb;
            $dailyMap[$key]['ws_ga_views']    = $wsGa;
            $dailyMap[$key]['ws_total_views'] = $wsTot;
            $dailyMap[$key]['ws_min_views']   = $wsMin;
            $dailyMap[$key]['ws_max_views']   = $wsMax;

            if (isset($dateTotals[$dStr])) {
                $dateTotals[$dStr]['ws_count']       += $wsCnt;
                $dateTotals[$dStr]['ws_db_views']    += $wsDb;
                $dateTotals[$dStr]['ws_ga_views']    += $wsGa;
                $dateTotals[$dStr]['ws_total_views'] += $wsTot;
                if ($dateTotals[$dStr]['ws_min_views'] === null || ($wsMin > 0 && $wsMin < $dateTotals[$dStr]['ws_min_views'])) {
                    $dateTotals[$dStr]['ws_min_views'] = $wsMin;
                }
                if ($wsMax > $dateTotals[$dStr]['ws_max_views']) {
                    $dateTotals[$dStr]['ws_max_views'] = $wsMax;
                }
            }
        }

        // Clean up dateTotals nulls
        foreach ($dateTotals as $dStr => &$dt) {
            if ($dt['min_views'] === null) {
                $dt['min_views'] = 0;
            }
            if ($dt['ws_min_views'] === null) {
                $dt['ws_min_views'] = 0;
            }
        }
        unset($dt);

        // 3. Fetch active staff users roster (same as Daily Report, excluding GSTV Admin)
        $roster = $this->getActiveStaffRoster($filterSourceId, $filterUserId);

        $rows = [];
        $totalStoriesSum   = 0;
        $totalDbViewsSum   = 0;
        $totalGaViewsSum   = 0;
        $totalViewsSum     = 0;
        $overallMinViews   = null;
        $overallMaxViews   = 0;
        $totalWsCountSum   = 0;
        $totalWsDbViewsSum = 0;
        $totalWsGaViewsSum = 0;
        $totalWsViewsSum   = 0;
        $overallWsMinViews = null;
        $overallWsMaxViews = 0;
        $distinctUsers     = [];
        $distinctSources   = [];

        foreach ($roster as $u) {
            $uid = (int)$u['id'];
            $st = $userStatsMap[$uid] ?? null;
            $wst = $userWsStatsMap[$uid] ?? null;

            $stories   = $st ? (int)$st['total_stories'] : 0;
            $dbViews   = $st ? (int)$st['db_views_total'] : 0;
            $gaViews   = $st ? (int)$st['ga_views_total'] : 0;
            $combViews = $st ? (int)$st['combined_views_total'] : 0;
            $minV      = $st ? (int)$st['min_views'] : 0;
            $maxV      = $st ? (int)$st['max_views'] : 0;
            $avgV      = $st ? (float)$st['avg_views'] : 0.0;

            $wsCount     = $wst ? (int)$wst['ws_count'] : 0;
            $wsDbViews   = $wst ? (int)$wst['ws_db_views_total'] : 0;
            $wsGaViews   = $wst ? (int)$wst['ws_ga_views_total'] : 0;
            $wsCombViews = $wst ? (int)$wst['ws_combined_views_total'] : 0;
            $wsMinV      = $wst ? (int)$wst['ws_min_views'] : 0;
            $wsMaxV      = $wst ? (int)$wst['ws_max_views'] : 0;

            $rowDaily = [];
            foreach ($dates as $dStr => $dInfo) {
                $dKey = "{$uid}_{$dStr}";
                $rowDaily[$dStr] = $dailyMap[$dKey] ?? [
                    'stories'       => 0,
                    'db_views'      => 0,
                    'ga_views'      => 0,
                    'total_views'   => 0,
                    'min_views'     => 0,
                    'max_views'     => 0,
                    'ws_count'      => 0,
                    'ws_db_views'   => 0,
                    'ws_ga_views'   => 0,
                    'ws_total_views'=> 0,
                    'ws_min_views'  => 0,
                    'ws_max_views'  => 0,
                ];
            }

            $rows[] = [
                'user_id'                  => $uid,
                'user_name'                => $u['name'],
                'user_email'               => $u['email'],
                'source_id'                => $u['source_id'],
                'source_name'              => ($groupBy === 'user_only') ? 'All Sources' : $u['source_name'],
                'department'               => $u['department'],
                'total_stories'            => $stories,
                'db_views_total'           => $dbViews,
                'ga_views_total'           => $gaViews,
                'combined_views_total'     => $combViews,
                'total_views'              => $combViews,
                'min_views'                => $minV,
                'max_views'                => $maxV,
                'avg_views'                => $avgV,
                'ws_count'                 => $wsCount,
                'ws_db_views_total'        => $wsDbViews,
                'ws_ga_views_total'        => $wsGaViews,
                'ws_combined_views_total'  => $wsCombViews,
                'ws_min_views'             => $wsMinV,
                'ws_max_views'             => $wsMaxV,
                'all_combined_views_total' => $combViews + $wsCombViews,
                'daily'                    => $rowDaily,
            ];

            $totalStoriesSum   += $stories;
            $totalDbViewsSum   += $dbViews;
            $totalGaViewsSum   += $gaViews;
            $totalViewsSum     += $combViews;
            $totalWsCountSum   += $wsCount;
            $totalWsDbViewsSum += $wsDbViews;
            $totalWsGaViewsSum += $wsGaViews;
            $totalWsViewsSum   += $wsCombViews;

            if ($stories > 0) {
                if ($overallMinViews === null || ($minV > 0 && $minV < $overallMinViews)) {
                    $overallMinViews = $minV;
                }
                if ($maxV > $overallMaxViews) {
                    $overallMaxViews = $maxV;
                }
            }

            if ($wsCount > 0) {
                if ($overallWsMinViews === null || ($wsMinV > 0 && $wsMinV < $overallWsMinViews)) {
                    $overallWsMinViews = $wsMinV;
                }
                if ($wsMaxV > $overallWsMaxViews) {
                    $overallWsMaxViews = $wsMaxV;
                }
            }

            $distinctUsers[$uid] = true;
            $distinctSources[$u['source_id']] = true;
        }

        // Sorting
        if ($sortBy === 'source_priority' || $sortBy === 'source_asc' || empty($sortBy) || $sortBy === 'default') {
            // Sort Reporter users among themselves by total_stories DESC, combined_views_total DESC, name ASC
            $repIndices = [];
            $repItems = [];
            foreach ($rows as $i => $r) {
                if ($r['source_name'] === 'Reporter') {
                    $repIndices[] = $i;
                    $repItems[] = $r;
                }
            }
            if (!empty($repItems)) {
                usort($repItems, function($a, $b) {
                    if ($b['total_stories'] !== $a['total_stories']) {
                        return $b['total_stories'] <=> $a['total_stories'];
                    }
                    if ($b['combined_views_total'] !== $a['combined_views_total']) {
                        return $b['combined_views_total'] <=> $a['combined_views_total'];
                    }
                    return strcasecmp($a['user_name'], $b['user_name']);
                });
                foreach ($repIndices as $k => $origIdx) {
                    $rows[$origIdx] = $repItems[$k];
                }
            }
        } elseif ($sortBy === 'stories_desc') {
            usort($rows, fn($a, $b) => $b['total_stories'] <=> $a['total_stories']);
        } elseif ($sortBy === 'stories_asc') {
            usort($rows, fn($a, $b) => $a['total_stories'] <=> $b['total_stories']);
        } elseif ($sortBy === 'views_desc') {
            usort($rows, fn($a, $b) => $b['combined_views_total'] <=> $a['combined_views_total']);
        } elseif ($sortBy === 'views_asc') {
            usort($rows, fn($a, $b) => $a['combined_views_total'] <=> $b['combined_views_total']);
        } elseif ($sortBy === 'db_views_desc') {
            usort($rows, fn($a, $b) => $b['db_views_total'] <=> $a['db_views_total']);
        } elseif ($sortBy === 'ga_views_desc') {
            usort($rows, fn($a, $b) => $b['ga_views_total'] <=> $a['ga_views_total']);
        } elseif ($sortBy === 'max_views_desc') {
            usort($rows, fn($a, $b) => $b['max_views'] <=> $a['max_views']);
        } elseif ($sortBy === 'min_views_asc') {
            usort($rows, fn($a, $b) => $a['min_views'] <=> $b['min_views']);
        } elseif ($sortBy === 'ws_views_desc') {
            usort($rows, fn($a, $b) => $b['ws_combined_views_total'] <=> $a['ws_combined_views_total']);
        } elseif ($sortBy === 'all_views_desc') {
            usort($rows, fn($a, $b) => $b['all_combined_views_total'] <=> $a['all_combined_views_total']);
        } elseif ($sortBy === 'user_asc') {
            usort($rows, fn($a, $b) => strcasecmp($a['user_name'], $b['user_name']));
        }

        $summary = [
            'total_rows'               => count($rows),
            'distinct_users'           => count($distinctUsers),
            'distinct_sources'         => count($distinctSources),
            'total_stories'            => $totalStoriesSum,
            'db_views_total'           => $totalDbViewsSum,
            'ga_views_total'           => $totalGaViewsSum,
            'combined_views_total'     => $totalViewsSum,
            'total_views'              => $totalViewsSum,
            'overall_min_views'        => $overallMinViews ?? 0,
            'overall_max_views'        => $overallMaxViews,
            'overall_avg_views'        => $totalStoriesSum > 0 ? round($totalViewsSum / $totalStoriesSum, 1) : 0,
            'total_web_stories'        => $totalWsCountSum,
            'ws_db_views_total'        => $totalWsDbViewsSum,
            'ws_ga_views_total'        => $totalWsGaViewsSum,
            'ws_combined_views_total'  => $totalWsViewsSum,
            'ws_overall_min_views'     => $overallWsMinViews ?? 0,
            'ws_overall_max_views'     => $overallWsMaxViews,
            'all_combined_views_total' => $totalViewsSum + $totalWsViewsSum,
            'ga_configured'            => $this->gaService->isConfigured(),
            'ga_service_email'         => $this->gaService->getClientEmail(),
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
        $articleDateCfg = $this->getArticleDateConfig($dateField, $startDate, $endDate);
        $articleDateExpr = $articleDateCfg['date_expr'];
        $effectiveUserExpr = $this->getEffectiveArticleUserSql();

        $where = [
            "a.status = 'published'",
            "{$articleDateExpr} >= :start_datetime",
            "{$articleDateExpr} <= :end_datetime"
        ];
        $params = [
            ':user_id'        => $userId,
            ':start_datetime' => $articleDateCfg['start_dt'],
            ':end_datetime'   => $articleDateCfg['end_dt'],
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
        $istPubSelect = "CONVERT_TZ(COALESCE(a.first_published_at, a.published_at), '+00:00', '+05:30') as published_at";

        $sql = "
            SELECT 
                a.id,
                a.title,
                a.type,
                a.slug,
                {$istPubSelect},
                a.created_at,
                COALESCE(ns.name, 'Unassigned / Direct') as source_name,
                {$viewCalc} as views_count,
                COALESCE(cs.views_total, 0) as our_views,
                COALESCE(agv.views, 0) as ga_views,
                {$effectiveUserExpr} as eff_user_id
            FROM articles a
            LEFT JOIN news_sources ns ON a.source_id = ns.id
            LEFT JOIN content_stats cs ON cs.content_id = a.id 
                AND cs.content_type = (CASE WHEN a.type IN ('video','short','bulletin') THEN 'video' ELSE 'article' END)
            LEFT JOIN article_google_views agv ON agv.article_id = a.id
            WHERE {$whereSql}
            HAVING eff_user_id = :user_id
            ORDER BY views_count DESC
            LIMIT {$limit}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve individual Web Stories for a user with DB + Google Analytics merged views
     *
     * @param int $userId
     * @param string $startDate
     * @param string $endDate
     * @param string $dateField
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getUserWebStories(
        int $userId,
        string $startDate,
        string $endDate,
        string $dateField = 'published_at',
        int $limit = 100
    ): array {
        $dateCol = $dateField === 'created_at' ? 'created_at' : 'published_at';
        $wsUtcBounds = $this->getUtcDateBounds($startDate, $endDate);
        $this->gaService->ensureWebStoryGoogleViewsTable($this->pdo);

        $wsSql = "
            SELECT 
                ws.id,
                ws.title,
                'web_story' as type,
                ws.slug,
                CONVERT_TZ(ws.published_at, '+00:00', '+05:30') as published_at,
                CONVERT_TZ(ws.created_at, '+00:00', '+05:30') as created_at,
                'Web Story' as source_name,
                (COALESCE(cs.views_total, 0) + COALESCE(ws_gv.views, 0)) as views_count,
                COALESCE(cs.views_total, 0) as our_views,
                COALESCE(ws_gv.views, 0) as ga_views
            FROM web_stories ws
            LEFT JOIN content_stats cs ON cs.content_id = ws.id AND cs.content_type = 'web_story'
            LEFT JOIN web_story_google_views ws_gv ON ws_gv.web_story_id = ws.id
            WHERE ws.status = 'published'
              AND ws.deleted_at IS NULL
              AND ws.created_by = :user_id
              AND ws.{$dateCol} >= :start_datetime
              AND ws.{$dateCol} <= :end_datetime
            ORDER BY views_count DESC
            LIMIT {$limit}
        ";
        $wsStmt = $this->pdo->prepare($wsSql);
        $wsStmt->execute([
            ':user_id'        => $userId,
            ':start_datetime' => $wsUtcBounds['from_utc'],
            ':end_datetime'   => $wsUtcBounds['until_utc'],
        ]);
        return $wsStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
