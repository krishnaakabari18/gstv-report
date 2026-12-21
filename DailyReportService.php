<?php
/**
 * Daily Report Service for GSTV Newsroom Reporting
 * Computes Date-Wise Daily Newsroom Report:
 *  1. Stories from Direct + TV + Reporter
 *  2. Stories per User (active accounts) grouped by News Source (Direct, Reporter, TV)
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

class DailyReportService
{
    private PDO $pdo;
    private DateTimeZone $timezone;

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
     * Exact requested departments and user order for TV News source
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
        'Copy Editor' => [
            'Ravi',
            'Payal',
            'Aqib',
        ],
        'Video Editor' => [
            'Shamshersingh',
            'Bhavin',
            'Kaushik',
            'Jaydeep',
            'Saniyara Madhav',
        ],
        'Gfx Departments' => [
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

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDb();
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Get the latest date that has published stories, or yesterday's date
     */
    public function getDefaultDate(): string
    {
        $stmt = $this->pdo->query("
            SELECT DATE(CONVERT_TZ(COALESCE(first_published_at, published_at), '+00:00', '+05:30')) as latest_date
            FROM articles
            WHERE status = 'published' AND COALESCE(first_published_at, published_at) IS NOT NULL
            ORDER BY COALESCE(first_published_at, published_at) DESC
            LIMIT 1
        ");
        $latest = $stmt->fetchColumn();

        $today = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $yesterday = (new DateTimeImmutable('yesterday', $this->timezone))->format('Y-m-d');

        if ($latest && $latest >= $yesterday) {
            return $yesterday;
        }

        return $latest ?: $yesterday;
    }

    /**
     * Build the daily report data for a specific date (India time)
     *
     * @param string $date YYYY-MM-DD
     * @return array<string, mixed>
     */
    public function getDailyReport(string $date): array
    {
        // Calculate UTC bounds for this Indian day (00:00:00 to 23:59:59 IST)
        $startLocal = new DateTimeImmutable($date . ' 00:00:00', $this->timezone);
        $endLocal   = new DateTimeImmutable($date . ' 23:59:59', $this->timezone);

        $fromUtc  = $startLocal->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $untilUtc = $endLocal->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        // Human-friendly date labels
        $dateLabel = $startLocal->format('l, d F Y');
        $generatedAt = (new DateTimeImmutable('now', $this->timezone))->format('d M Y, h:i A');

        // 1. Fetch published articles for the day
        $sqlArticles = "
            SELECT 
                a.id, 
                a.title,
                a.type, 
                a.status,
                a.created_by,
                COALESCE(a.first_published_at, a.published_at) as pub_at,
                a.source_id,
                ns.name as source_name,
                (
                    SELECT au.staff_user_id 
                    FROM article_authors aa 
                    JOIN authors au ON au.id = aa.author_id 
                    WHERE aa.article_id = a.id AND au.staff_user_id IS NOT NULL 
                    ORDER BY aa.position ASC 
                    LIMIT 1
                ) as author_staff_id
            FROM articles a
            LEFT JOIN news_sources ns ON ns.id = a.source_id
            WHERE a.status = 'published'
              AND COALESCE(a.first_published_at, a.published_at) >= :from_utc
              AND COALESCE(a.first_published_at, a.published_at) <= :until_utc
        ";
        $stmtArt = $this->pdo->prepare($sqlArticles);
        $stmtArt->execute(['from_utc' => $fromUtc, 'until_utc' => $untilUtc]);
        $articles = $stmtArt->fetchAll(PDO::FETCH_ASSOC);

        // 2. Fetch web stories for the day
        $sqlWs = "
            SELECT id, created_by, published_at
            FROM web_stories
            WHERE status = 'published'
              AND deleted_at IS NULL
              AND published_at >= :from_utc
              AND published_at <= :until_utc
        ";
        $stmtWs = $this->pdo->prepare($sqlWs);
        $stmtWs->execute(['from_utc' => $fromUtc, 'until_utc' => $untilUtc]);
        $webStories = $stmtWs->fetchAll(PDO::FETCH_ASSOC);

        // 3. Section 1: Stories from Direct + TV + Reporter
        $sourceCounts = [
            'Direct'   => 0,
            'TV'       => 0,
            'Reporter' => 0,
        ];
        $otherCount = 0;

        foreach ($articles as $art) {
            $sName = trim((string)($art['source_name'] ?? ''));
            if (strcasecmp($sName, 'Direct') === 0) {
                $sourceCounts['Direct']++;
            } elseif (strcasecmp($sName, 'TV') === 0) {
                $sourceCounts['TV']++;
            } elseif (strcasecmp($sName, 'Reporter') === 0) {
                $sourceCounts['Reporter']++;
            } else {
                $otherCount++;
            }
        }

        $totalSources = array_sum($sourceCounts);

        // 4. Section 2: Count stories per user (active accounts)
        $userArticleCounts = [];
        foreach ($articles as $art) {
            $userId = (int)($art['author_staff_id'] ?: $art['created_by']);
            if ($userId > 0) {
                $userArticleCounts[$userId] = ($userArticleCounts[$userId] ?? 0) + 1;
            }
        }

        $userWebStoriesCounts = [];
        foreach ($webStories as $ws) {
            $userId = (int)$ws['created_by'];
            if ($userId > 0) {
                $userWebStoriesCounts[$userId] = ($userWebStoriesCounts[$userId] ?? 0) + 1;
            }
        }

        // Fetch all active staff accounts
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

        // Categorize into Direct, TV, Reporter
        $groups = [
            'Direct'   => [],
            'TV'       => [],
            'Reporter' => [],
        ];

        foreach ($activeStaff as $u) {
            $uid = (int)$u['id'];
            $stories = $userArticleCounts[$uid] ?? 0;
            $webStoriesCnt = $userWebStoriesCounts[$uid] ?? 0;
            $total = $stories + $webStoriesCnt;

            $userData = [
                'id'          => $uid,
                'name'        => $u['name'],
                'email'       => $u['email'],
                'stories'     => $stories,
                'web_stories' => $webStoriesCnt,
                'total'       => $total,
            ];

            if ($u['reporter_role'] === 'Reporter' || (int)$u['default_news_source_id'] === 3) {
                $groups['Reporter'][] = $userData;
            } elseif ((int)$u['default_news_source_id'] === 1 || strcasecmp((string)$u['default_source_name'], 'TV') === 0) {
                $groups['TV'][] = $userData;
            } elseif ((int)$u['default_news_source_id'] === 2 || strcasecmp((string)$u['default_source_name'], 'Direct') === 0) {
                $groups['Direct'][] = $userData;
            }
        }

        // 1. Sort Direct users by exact requested order
        $directOrderMap = [];
        foreach (self::DIRECT_USER_ORDER as $idx => $name) {
            $directOrderMap[strtolower(trim($name))] = $idx;
        }

        usort($groups['Direct'], function ($a, $b) use ($directOrderMap) {
            $idxA = $directOrderMap[strtolower(trim($a['name']))] ?? 999;
            $idxB = $directOrderMap[strtolower(trim($b['name']))] ?? 999;
            if ($idxA !== $idxB) {
                return $idxA <=> $idxB;
            }
            if ($b['total'] !== $a['total']) {
                return $b['total'] <=> $a['total'];
            }
            return strcasecmp($a['name'], $b['name']);
        });

        // 2. Organize TV users into exact requested departments and name order
        $tvDepartmentsData = [];
        foreach (self::TV_DEPARTMENTS as $deptName => $userList) {
            $tvDepartmentsData[$deptName] = [
                'name'        => $deptName,
                'users'       => [],
                'totals'      => ['stories' => 0, 'web_stories' => 0, 'total' => 0],
            ];
        }
        $otherTvUsers = [];

        foreach ($groups['TV'] as $u) {
            $matched = false;
            $cleanName = strtolower(trim($u['name']));

            foreach (self::TV_DEPARTMENTS as $deptName => $userList) {
                foreach ($userList as $orderIdx => $orderedUser) {
                    $cleanTarget = strtolower(trim($orderedUser));
                    if ($cleanName === $cleanTarget || (str_starts_with($cleanTarget, 'shraddha gosa') && str_starts_with($cleanName, 'shraddha gosa'))) {
                        $u['order_idx'] = $orderIdx;
                        $u['department'] = $deptName;
                        $tvDepartmentsData[$deptName]['users'][] = $u;
                        $tvDepartmentsData[$deptName]['totals']['stories'] += $u['stories'];
                        $tvDepartmentsData[$deptName]['totals']['web_stories'] += $u['web_stories'];
                        $tvDepartmentsData[$deptName]['totals']['total'] += $u['total'];
                        $matched = true;
                        break 2;
                    }
                }
            }

            if (!$matched) {
                $u['department'] = 'Other TV Staff';
                $otherTvUsers[] = $u;
            }
        }

        // Sort users within each department by order_idx
        foreach ($tvDepartmentsData as $deptName => &$dData) {
            usort($dData['users'], fn($a, $b) => ($a['order_idx'] ?? 999) <=> ($b['order_idx'] ?? 999));
        }
        unset($dData);

        // Sort any other TV users by total DESC, name ASC
        if (!empty($otherTvUsers)) {
            usort($otherTvUsers, function ($a, $b) {
                if ($b['total'] !== $a['total']) return $b['total'] <=> $a['total'];
                return strcasecmp($a['name'], $b['name']);
            });

            $tvDepartmentsData['Other TV Staff'] = [
                'name'   => 'Other TV Staff',
                'users'  => $otherTvUsers,
                'totals' => [
                    'stories'     => (int) array_sum(array_column($otherTvUsers, 'stories')),
                    'web_stories' => (int) array_sum(array_column($otherTvUsers, 'web_stories')),
                    'total'       => (int) array_sum(array_column($otherTvUsers, 'total')),
                ],
            ];
        }

        // Reassemble $groups['TV'] in exact department and user sequence
        $flattenedTv = [];
        foreach ($tvDepartmentsData as $deptName => $dData) {
            foreach ($dData['users'] as $u) {
                $flattenedTv[] = $u;
            }
        }
        $groups['TV'] = $flattenedTv;

        // 3. Sort Reporter group: Total DESC, Stories DESC, Name ASC
        usort($groups['Reporter'], function ($a, $b) {
            if ($b['total'] !== $a['total']) {
                return $b['total'] <=> $a['total'];
            }
            if ($b['stories'] !== $a['stories']) {
                return $b['stories'] <=> $a['stories'];
            }
            return strcasecmp($a['name'], $b['name']);
        });

        // Calculate group totals for all three sources
        $groupTotals = [];
        foreach ($groups as $gName => $list) {
            $groupTotals[$gName] = [
                'stories'     => (int) array_sum(array_column($list, 'stories')),
                'web_stories' => (int) array_sum(array_column($list, 'web_stories')),
                'total'       => (int) array_sum(array_column($list, 'total')),
            ];
        }

        return [
            'date'           => $date,
            'date_label'     => $dateLabel,
            'generated_at'   => $generatedAt,
            'sources'        => [
                ['name' => 'Direct',   'count' => $sourceCounts['Direct']],
                ['name' => 'TV',       'count' => $sourceCounts['TV']],
                ['name' => 'Reporter', 'count' => $sourceCounts['Reporter']],
            ],
            'total'          => $totalSources,
            'other_count'    => $otherCount,
            'groups'         => $groups,
            'group_totals'   => $groupTotals,
            'tv_departments' => $tvDepartmentsData,
        ];
    }
}
