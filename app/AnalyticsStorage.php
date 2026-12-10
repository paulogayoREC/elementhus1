<?php

declare(strict_types=1);

require_once __DIR__ . '/SchemaManager.php';
require_once __DIR__ . '/Config.php';

function site_pageviews_table_sql(): string
{
    return "CREATE TABLE IF NOT EXISTS site_pageviews (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        page_path VARCHAR(160) NOT NULL,
        page_title VARCHAR(190) NULL,
        referrer_host VARCHAR(120) NULL,
        device_type VARCHAR(16) NOT NULL DEFAULT 'desktop',
        visitor_hash CHAR(64) NOT NULL,
        user_id BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY site_pageviews_created_index (created_at),
        KEY site_pageviews_path_created_index (page_path, created_at),
        KEY site_pageviews_visitor_created_index (visitor_hash, created_at),
        CONSTRAINT site_pageviews_user_id_foreign
            FOREIGN KEY (user_id) REFERENCES users (id)
            ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

function site_pageviews_probe_sql(): string
{
    return 'SELECT id, page_path, page_title, referrer_host, device_type, visitor_hash, user_id, created_at
            FROM site_pageviews
            WHERE 1 = 0';
}

function ensure_site_pageviews_table(PDO $pdo): void
{
    SchemaManager::ensureTable(
        $pdo,
        'site_pageviews',
        site_pageviews_probe_sql(),
        site_pageviews_table_sql()
    );
}

function normalize_analytics_path(string $rawPath): string
{
    $path = parse_url(trim($rawPath), PHP_URL_PATH);
    $path = is_string($path) ? trim($path) : '/';
    if ($path === '' || $path === '/index.html') {
        return '/';
    }

    $path = preg_replace('/\.html$/i', '', $path) ?: '/';
    $path = '/' . trim($path, '/');
    if ($path === '/index') {
        return '/';
    }

    return utf8_truncate($path, 160);
}

function normalize_analytics_referrer(?string $rawReferrer): string
{
    $raw = trim((string) $rawReferrer);
    if ($raw === '') {
        return 'Direto';
    }

    $host = parse_url($raw, PHP_URL_HOST);
    if (!is_string($host) || trim($host) === '') {
        return 'Direto';
    }

    $host = strtolower(preg_replace('/^www\./i', '', trim($host)) ?: '');
    $ownDomain = strtolower(preg_replace('/^www\./i', '', site_domain()) ?: 'encontreaquitech.com');

    if ($host === '' || $host === $ownDomain || $host === 'localhost' || $host === '127.0.0.1') {
        return 'Interno / Direto';
    }

    return utf8_truncate($host, 120);
}

function detect_device_type(?string $userAgent): string
{
    $ua = strtolower((string) $userAgent);
    if ($ua === '') {
        return 'desktop';
    }

    if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobi))/i', $ua)) {
        return 'tablet';
    }

    if (preg_match('/mobile|iphone|ipod|android|blackberry|iemobile|opera mini/i', $ua)) {
        return 'mobile';
    }

    return 'desktop';
}

function is_automated_bot_user_agent(?string $userAgent): bool
{
    $ua = strtolower((string) $userAgent);
    if ($ua === '') {
        return false;
    }

    return (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|headlesschrome|lighthouse|curl|wget|python-requests/i', $ua);
}

function record_site_pageview(
    PDO $pdo,
    string $rawPath,
    string $pageTitle,
    ?string $rawReferrer,
    ?string $clientIp,
    ?string $userAgent,
    ?int $userId
): bool {
    if (is_automated_bot_user_agent($userAgent)) {
        return false;
    }

    $pagePath = normalize_analytics_path($rawPath);
    if (strpos($pagePath, '/admin') === 0 || strpos($pagePath, '/api') === 0) {
        return false;
    }

    ensure_site_pageviews_table($pdo);

    $visitorSeed = implode('|', [
        gmdate('Y-m-d'),
        $clientIp ?? 'no-ip',
        $userAgent ?? 'no-ua',
        site_domain(),
    ]);
    $visitorHash = hash('sha256', $visitorSeed);

    $statement = $pdo->prepare(
        'INSERT INTO site_pageviews (
            page_path,
            page_title,
            referrer_host,
            device_type,
            visitor_hash,
            user_id
        ) VALUES (
            :page_path,
            :page_title,
            :referrer_host,
            :device_type,
            :visitor_hash,
            :user_id
        )'
    );
    $statement->execute([
        'page_path' => $pagePath,
        'page_title' => $pageTitle !== '' ? $pageTitle : null,
        'referrer_host' => normalize_analytics_referrer($rawReferrer),
        'device_type' => detect_device_type($userAgent),
        'visitor_hash' => $visitorHash,
        'user_id' => $userId,
    ]);

    return true;
}

function analytics_delta_percent(float $current, float $previous): ?float
{
    if ($previous <= 0.0) {
        return $current > 0.0 ? 100.0 : 0.0;
    }

    return round((($current - $previous) / $previous) * 100, 1);
}

function build_daily_date_labels(int $days): array
{
    $dates = [];
    $todayUtc = strtotime(gmdate('Y-m-d 00:00:00'));

    for ($i = $days - 1; $i >= 0; $i--) {
        $dates[] = gmdate('Y-m-d', $todayUtc - ($i * 86400));
    }

    return $dates;
}

function fetch_admin_analytics(PDO $pdo, int $days = 30): array
{
    $days = in_array($days, [7, 30, 90], true) ? $days : 30;
    ensure_site_pageviews_table($pdo);
    ensure_user_admin_columns($pdo);

    $dates = build_daily_date_labels($days);
    $currentStart = $dates[0] . ' 00:00:00';
    $previousStart = gmdate('Y-m-d 00:00:00', strtotime($dates[0] . ' 00:00:00') - ($days * 86400));

    // 1. Tráfego (atual vs anterior)
    $pvCurrentStmt = $pdo->prepare(
        'SELECT COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
         FROM site_pageviews
         WHERE created_at >= :start'
    );
    $pvCurrentStmt->execute(['start' => $currentStart]);
    $pvCurrent = $pvCurrentStmt->fetch() ?: ['views' => 0, 'visitors' => 0];

    $pvPrevStmt = $pdo->prepare(
        'SELECT COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
         FROM site_pageviews
         WHERE created_at >= :prev_start AND created_at < :curr_start'
    );
    $pvPrevStmt->execute(['prev_start' => $previousStart, 'curr_start' => $currentStart]);
    $pvPrev = $pvPrevStmt->fetch() ?: ['views' => 0, 'visitors' => 0];

    $pvDailyStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS day, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
         FROM site_pageviews
         WHERE created_at >= :start
         GROUP BY DATE(created_at)
         ORDER BY day ASC'
    );
    $pvDailyStmt->execute(['start' => $currentStart]);
    $pvByDay = [];
    foreach ($pvDailyStmt->fetchAll() as $row) {
        $pvByDay[(string) $row['day']] = [
            'views' => (int) $row['views'],
            'visitors' => (int) $row['visitors'],
        ];
    }

    // 2. Usuários cadastrados
    $userTotals = $pdo->query(
        "SELECT
            COUNT(*) AS total_users,
            SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admin_users,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_users,
            SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended_users
         FROM users"
    )->fetch() ?: [];

    $usersBeforeStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM users WHERE created_at < :start');
    $usersBeforeStmt->execute(['start' => $currentStart]);
    $usersBeforePeriod = (int) ($usersBeforeStmt->fetch()['total'] ?? 0);

    $usersPrevPeriodStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total FROM users WHERE created_at >= :prev_start AND created_at < :curr_start'
    );
    $usersPrevPeriodStmt->execute(['prev_start' => $previousStart, 'curr_start' => $currentStart]);
    $newUsersPrev = (int) ($usersPrevPeriodStmt->fetch()['total'] ?? 0);

    $usersDailyStmt = $pdo->prepare(
        'SELECT DATE(created_at) AS day, COUNT(*) AS total
         FROM users
         WHERE created_at >= :start
         GROUP BY DATE(created_at)
         ORDER BY day ASC'
    );
    $usersDailyStmt->execute(['start' => $currentStart]);
    $usersByDay = [];
    $newUsersCurrent = 0;
    foreach ($usersDailyStmt->fetchAll() as $row) {
        $count = (int) $row['total'];
        $usersByDay[(string) $row['day']] = $count;
        $newUsersCurrent += $count;
    }

    // 3. Comentários & Avaliações
    $hasCommunity = SchemaManager::tableExists($pdo, 'SELECT id FROM community_comments WHERE 1 = 0');
    $hasArticles = SchemaManager::tableExists($pdo, 'SELECT id FROM article_comments WHERE 1 = 0');
    $hasLofi = SchemaManager::tableExists($pdo, 'SELECT id FROM lofi_video_ratings WHERE 1 = 0');

    $commentsByDay = [];
    $communityTotal = 0;
    $communityPeriod = 0;
    $communityPrev = 0;
    $avgCommunityRating = 0.0;
    $ratingDistribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

    if ($hasCommunity) {
        $ccSummary = $pdo->query(
            "SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating
             FROM community_comments
             WHERE status = 'published'"
        )->fetch() ?: [];
        $communityTotal = (int) ($ccSummary['total'] ?? 0);
        $avgCommunityRating = round((float) ($ccSummary['avg_rating'] ?? 0), 2);

        $ccPeriodStmt = $pdo->prepare(
            "SELECT DATE(created_at) AS day, COUNT(*) AS total
             FROM community_comments
             WHERE status = 'published' AND created_at >= :start
             GROUP BY DATE(created_at)"
        );
        $ccPeriodStmt->execute(['start' => $currentStart]);
        foreach ($ccPeriodStmt->fetchAll() as $row) {
            $day = (string) $row['day'];
            $count = (int) $row['total'];
            $communityPeriod += $count;
            $commentsByDay[$day] = ($commentsByDay[$day] ?? 0) + $count;
        }

        $ccPrevStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM community_comments
             WHERE status = 'published' AND created_at >= :prev_start AND created_at < :curr_start"
        );
        $ccPrevStmt->execute(['prev_start' => $previousStart, 'curr_start' => $currentStart]);
        $communityPrev = (int) ($ccPrevStmt->fetch()['total'] ?? 0);

        $distStmt = $pdo->query(
            "SELECT rating, COUNT(*) AS total
             FROM community_comments
             WHERE status = 'published'
             GROUP BY rating"
        );
        foreach ($distStmt->fetchAll() as $row) {
            $star = (int) $row['rating'];
            if (isset($ratingDistribution[$star])) {
                $ratingDistribution[$star] = (int) $row['total'];
            }
        }
    }

    $articleCommentsTotal = 0;
    $articleCommentsPeriod = 0;
    $articleCommentsPrev = 0;
    $topArticles = [];

    if ($hasArticles) {
        $articleCommentsTotal = (int) ($pdo->query(
            "SELECT COUNT(*) AS total FROM article_comments WHERE status = 'published'"
        )->fetch()['total'] ?? 0);

        $acPeriodStmt = $pdo->prepare(
            "SELECT DATE(created_at) AS day, COUNT(*) AS total
             FROM article_comments
             WHERE status = 'published' AND created_at >= :start
             GROUP BY DATE(created_at)"
        );
        $acPeriodStmt->execute(['start' => $currentStart]);
        foreach ($acPeriodStmt->fetchAll() as $row) {
            $day = (string) $row['day'];
            $count = (int) $row['total'];
            $articleCommentsPeriod += $count;
            $commentsByDay[$day] = ($commentsByDay[$day] ?? 0) + $count;
        }

        $acPrevStmt = $pdo->prepare(
            "SELECT COUNT(*) AS total
             FROM article_comments
             WHERE status = 'published' AND created_at >= :prev_start AND created_at < :curr_start"
        );
        $acPrevStmt->execute(['prev_start' => $previousStart, 'curr_start' => $currentStart]);
        $articleCommentsPrev = (int) ($acPrevStmt->fetch()['total'] ?? 0);

        $topArticlesStmt = $pdo->query(
            "SELECT content_slug, MAX(content_title) AS title, COUNT(*) AS total
             FROM article_comments
             WHERE status = 'published'
             GROUP BY content_slug
             ORDER BY total DESC
             LIMIT 6"
        );
        foreach ($topArticlesStmt->fetchAll() as $row) {
            $topArticles[] = [
                'slug' => (string) $row['content_slug'],
                'title' => (string) $row['title'],
                'comments' => (int) $row['total'],
            ];
        }
    }

    $lofiTotal = 0;
    $lofiAverage = 0.0;
    if ($hasLofi) {
        $lofiRow = $pdo->query(
            'SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS avg_rating FROM lofi_video_ratings'
        )->fetch() ?: [];
        $lofiTotal = (int) ($lofiRow['total'] ?? 0);
        $lofiAverage = round((float) ($lofiRow['avg_rating'] ?? 0), 2);
    }

    // 4. Séries temporais contínuas (zero-filled)
    $pageviewsSeries = [];
    $visitorsSeries = [];
    $newUsersSeries = [];
    $cumulativeUsersSeries = [];
    $commentsSeries = [];
    $runningUsers = $usersBeforePeriod;

    foreach ($dates as $day) {
        $pageviewsSeries[] = $pvByDay[$day]['views'] ?? 0;
        $visitorsSeries[] = $pvByDay[$day]['visitors'] ?? 0;
        $dailyNewUsers = $usersByDay[$day] ?? 0;
        $runningUsers += $dailyNewUsers;
        $newUsersSeries[] = $dailyNewUsers;
        $cumulativeUsersSeries[] = $runningUsers;
        $commentsSeries[] = $commentsByDay[$day] ?? 0;
    }

    // 5. Distribuições (páginas, fontes, dispositivos)
    $totalViewsPeriod = (int) ($pvCurrent['views'] ?? 0);

    $topPagesStmt = $pdo->prepare(
        'SELECT page_path, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
         FROM site_pageviews
         WHERE created_at >= :start
         GROUP BY page_path
         ORDER BY views DESC
         LIMIT 8'
    );
    $topPagesStmt->execute(['start' => $currentStart]);
    $topPages = [];
    foreach ($topPagesStmt->fetchAll() as $row) {
        $views = (int) $row['views'];
        $topPages[] = [
            'path' => (string) $row['page_path'],
            'views' => $views,
            'visitors' => (int) $row['visitors'],
            'share' => $totalViewsPeriod > 0 ? round(($views / $totalViewsPeriod) * 100, 1) : 0.0,
        ];
    }

    $sourcesStmt = $pdo->prepare(
        "SELECT COALESCE(NULLIF(referrer_host, ''), 'Direto') AS source, COUNT(*) AS views
         FROM site_pageviews
         WHERE created_at >= :start
         GROUP BY source
         ORDER BY views DESC
         LIMIT 6"
    );
    $sourcesStmt->execute(['start' => $currentStart]);
    $trafficSources = [];
    foreach ($sourcesStmt->fetchAll() as $row) {
        $views = (int) $row['views'];
        $trafficSources[] = [
            'source' => (string) $row['source'],
            'views' => $views,
            'share' => $totalViewsPeriod > 0 ? round(($views / $totalViewsPeriod) * 100, 1) : 0.0,
        ];
    }

    $devicesStmt = $pdo->prepare(
        'SELECT device_type, COUNT(*) AS views
         FROM site_pageviews
         WHERE created_at >= :start
         GROUP BY device_type'
    );
    $devicesStmt->execute(['start' => $currentStart]);
    $deviceCounts = ['desktop' => 0, 'mobile' => 0, 'tablet' => 0];
    foreach ($devicesStmt->fetchAll() as $row) {
        $type = strtolower((string) $row['device_type']);
        if (isset($deviceCounts[$type])) {
            $deviceCounts[$type] = (int) $row['views'];
        }
    }

    $engagementPeriod = $communityPeriod + $articleCommentsPeriod;
    $engagementPrev = $communityPrev + $articleCommentsPrev;

    $legal = legal_config();

    return [
        'periodDays' => $days,
        'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        'kpis' => [
            'pageviews' => [
                'value' => $totalViewsPeriod,
                'previous' => (int) ($pvPrev['views'] ?? 0),
                'deltaPercent' => analytics_delta_percent((float) $totalViewsPeriod, (float) ($pvPrev['views'] ?? 0)),
            ],
            'uniqueVisitors' => [
                'value' => (int) ($pvCurrent['visitors'] ?? 0),
                'previous' => (int) ($pvPrev['visitors'] ?? 0),
                'deltaPercent' => analytics_delta_percent((float) ($pvCurrent['visitors'] ?? 0), (float) ($pvPrev['visitors'] ?? 0)),
            ],
            'users' => [
                'total' => (int) ($userTotals['total_users'] ?? 0),
                'newInPeriod' => $newUsersCurrent,
                'previousPeriod' => $newUsersPrev,
                'deltaPercent' => analytics_delta_percent((float) $newUsersCurrent, (float) $newUsersPrev),
                'admins' => (int) ($userTotals['admin_users'] ?? 0),
                'active' => (int) ($userTotals['active_users'] ?? 0),
                'suspended' => (int) ($userTotals['suspended_users'] ?? 0),
            ],
            'engagement' => [
                'totalComments' => $communityTotal + $articleCommentsTotal,
                'newCommentsInPeriod' => $engagementPeriod,
                'deltaPercent' => analytics_delta_percent((float) $engagementPeriod, (float) $engagementPrev),
                'avgCommunityRating' => $avgCommunityRating,
                'lofiRatingsCount' => $lofiTotal,
                'lofiAvgRating' => $lofiAverage,
            ],
        ],
        'series' => [
            'dates' => $dates,
            'pageviews' => $pageviewsSeries,
            'uniqueVisitors' => $visitorsSeries,
            'newUsers' => $newUsersSeries,
            'cumulativeUsers' => $cumulativeUsersSeries,
            'comments' => $commentsSeries,
        ],
        'topPages' => $topPages,
        'trafficSources' => $trafficSources,
        'devices' => [
            ['label' => 'Desktop', 'key' => 'desktop', 'views' => $deviceCounts['desktop']],
            ['label' => 'Mobile', 'key' => 'mobile', 'views' => $deviceCounts['mobile']],
            ['label' => 'Tablet', 'key' => 'tablet', 'views' => $deviceCounts['tablet']],
        ],
        'ratingDistribution' => $ratingDistribution,
        'topArticles' => $topArticles,
        'system' => [
            'maintenanceEnabled' => is_maintenance_mode_enabled(),
            'phpVersion' => PHP_VERSION,
            'siteName' => (string) ($legal['site_name'] ?? 'Encontre Aqui Tech'),
            'domain' => site_domain(),
            'termsVersion' => (string) ($legal['terms_version'] ?? ''),
            'privacyVersion' => (string) ($legal['privacy_version'] ?? ''),
            'contactEmail' => (string) ($legal['contact_email'] ?? ''),
            'privacyEmail' => (string) ($legal['privacy_email'] ?? ''),
        ],
    ];
}
