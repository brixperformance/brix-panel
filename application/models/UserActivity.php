<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/configs/database.php';
require_once dirname(__DIR__) . '/helpers/Activity.php';

function user_activity_pdo(): PDO
{
    $pdo = get_shop_pdo();
    user_activity_ensure_schema($pdo);

    return $pdo;
}

function user_activity_ensure_schema(PDO $pdo): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS log_user_activity (
          lua_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          lua_user_id VARCHAR(64) NULL,
          lua_user_name VARCHAR(150) NULL,
          lua_session_id VARCHAR(128) NULL,
          lua_event_type VARCHAR(40) NOT NULL,
          lua_page_path VARCHAR(255) NULL,
          lua_target_type VARCHAR(60) NULL,
          lua_target_id VARCHAR(120) NULL,
          lua_target_label VARCHAR(150) NULL,
          lua_target_url TEXT NULL,
          lua_metadata JSON NULL,
          lua_ip_address VARCHAR(45) NULL,
          lua_user_agent TEXT NULL,
          lua_referrer TEXT NULL,
          lua_created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (lua_id),
          KEY idx_lua_user_id (lua_user_id),
          KEY idx_lua_session_id (lua_session_id),
          KEY idx_lua_event_type (lua_event_type),
          KEY idx_lua_page_path (lua_page_path),
          KEY idx_lua_target_id (lua_target_id),
          KEY idx_lua_created_at (lua_created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $ensured = true;
}

function user_activity_insert(array $payload): void
{
    $pdo = user_activity_pdo();

    $metadata = $payload['metadata'] ?? null;
    $metadataJson = null;
    if (is_array($metadata) || is_object($metadata)) {
        $metadataJson = json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $sessionUserId = $_SESSION['user_id'] ?? null;
    $sessionUserName = $_SESSION['username'] ?? null;

    $stmt = $pdo->prepare('
        INSERT INTO log_user_activity (
            lua_user_id,
            lua_user_name,
            lua_session_id,
            lua_event_type,
            lua_page_path,
            lua_target_type,
            lua_target_id,
            lua_target_label,
            lua_target_url,
            lua_metadata,
            lua_ip_address,
            lua_user_agent,
            lua_referrer
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');

    $stmt->execute([
        user_activity_truncate($sessionUserId ?? ($payload['userId'] ?? ''), 64) ?: null,
        user_activity_truncate($sessionUserName ?? ($payload['userName'] ?? ''), 150) ?: null,
        user_activity_truncate($payload['sessionId'] ?? session_id(), 128) ?: null,
        user_activity_truncate($payload['eventType'] ?? '', 40) ?: 'event',
        user_activity_truncate($payload['pagePath'] ?? '', 255) ?: null,
        user_activity_truncate($payload['targetType'] ?? '', 60) ?: null,
        user_activity_truncate($payload['targetId'] ?? '', 120) ?: null,
        user_activity_truncate($payload['targetLabel'] ?? '', 150) ?: null,
        user_activity_truncate($payload['targetUrl'] ?? '', 1200) ?: null,
        $metadataJson,
        user_activity_truncate(user_activity_client_ip(), 45) ?: null,
        user_activity_truncate($_SERVER['HTTP_USER_AGENT'] ?? '', 1000) ?: null,
        user_activity_truncate($payload['referrer'] ?? ($_SERVER['HTTP_REFERER'] ?? ''), 1000) ?: null,
    ]);
}

function user_activity_rows(string $sql, array $params = []): array
{
    $stmt = user_activity_pdo()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function user_activity_count(string $sql, array $params = []): int
{
    $stmt = user_activity_pdo()->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

// Classify each event at read time. Missing user agents stay in the estimated human group.
function user_activity_traffic_sql(string $traffic): string
{
    if ($traffic === 'all') {
        return '1 = 1';
    }

    $pattern = 'meta-webindexer|meta-external(agent|fetcher)|facebookexternalhit|bot([^a-z]|$)|crawler|spider|slurp|bingpreview|headlesschrome|lighthouse|googleother|google-inspectiontool|bytespider|curl/|wget/|python-requests/';
    $operator = $traffic === 'bot' ? 'REGEXP' : 'NOT REGEXP';

    return "LOWER(COALESCE(lua_user_agent, '')) {$operator} '{$pattern}'";
}

function user_activity_timeline_for_date(string $date, string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dateTime) {
        $dateTime = new DateTimeImmutable('today');
    }

    $start = $dateTime->format('Y-m-d 00:00:00');
    $end = $dateTime->modify('+1 day')->format('Y-m-d 00:00:00');

    $rows = user_activity_rows("
        SELECT
            HOUR(lua_created_at) AS hour_value,
            COUNT(*) AS value
        FROM log_user_activity
        WHERE lua_created_at >= ? AND lua_created_at < ? AND {$trafficSql}
        GROUP BY HOUR(lua_created_at)
        ORDER BY hour_value ASC
    ", [$start, $end]);

    $counts = [];
    foreach ($rows as $row) {
        $counts[(int) $row['hour_value']] = (int) $row['value'];
    }

    $timeline = [];
    for ($hour = 0; $hour < 24; $hour++) {
        $timeline[] = [
            'label' => sprintf('%02d:00', $hour),
            'value' => $counts[$hour] ?? 0,
        ];
    }

    return $timeline;
}

function user_activity_compare_ranges(array $ranges, string $metric = 'events', string $pagePath = '', string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $metricMap = [
        'events' => ['aggregate' => 'COUNT(*)', 'event' => null],
        'page_views' => ['aggregate' => 'COUNT(*)', 'event' => 'page_view'],
        'clicks' => ['aggregate' => 'COUNT(*)', 'event' => 'click'],
        'unique_users' => [
            'aggregate' => 'COUNT(DISTINCT COALESCE(lua_user_id, lua_session_id))',
            'event' => null,
        ],
    ];
    if (!isset($metricMap[$metric])) {
        throw new InvalidArgumentException('Metric tidak valid.');
    }
    if (!$ranges || count($ranges) > 3) {
        throw new InvalidArgumentException('Pilih satu sampai tiga date ranges.');
    }

    $timezone = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $timezone);
    $validated = [];
    foreach (array_values($ranges) as $index => $range) {
        if (!is_array($range)) {
            throw new InvalidArgumentException('Date range tidak valid.');
        }
        $startText = trim((string) ($range['start'] ?? ''));
        $endText = trim((string) ($range['end'] ?? ''));
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startText, $timezone);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endText, $timezone);
        if (!$start || $start->format('Y-m-d') !== $startText || !$end || $end->format('Y-m-d') !== $endText) {
            throw new InvalidArgumentException('Tanggal harus menggunakan format YYYY-MM-DD.');
        }
        if ($start > $end) {
            throw new InvalidArgumentException('Start date tidak boleh setelah end date.');
        }
        if ($end > $today) {
            throw new InvalidArgumentException('Date range tidak boleh melewati hari ini.');
        }
        $days = ((int) $start->diff($end)->days) + 1;
        if ($days > 90) {
            throw new InvalidArgumentException('Maksimal 90 hari per date range.');
        }
        $label = user_activity_truncate($range['label'] ?? '', 40);
        $validated[] = [
            'id' => $index + 1,
            'label' => $label,
            'start' => $start,
            'end' => $end,
            'days' => $days,
        ];
    }

    $queries = [];
    $params = [];
    foreach ($validated as $range) {
        $conditions = ['lua_created_at >= ?', 'lua_created_at < ?', $trafficSql];
        $rangeParams = [
            $range['start']->format('Y-m-d 00:00:00'),
            $range['end']->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];
        if ($metricMap[$metric]['event'] !== null) {
            $conditions[] = 'lua_event_type = ?';
            $rangeParams[] = $metricMap[$metric]['event'];
        }
        if ($metric === 'unique_users') {
            $conditions[] = 'COALESCE(lua_user_id, lua_session_id) IS NOT NULL';
        }
        if ($pagePath !== '') {
            $conditions[] = 'lua_page_path = ?';
            $rangeParams[] = $pagePath;
        }
        $queries[] = '
            SELECT
                ' . (int) $range['id'] . ' AS range_id,
                DATE(lua_created_at) AS bucket_date,
                ' . $metricMap[$metric]['aggregate'] . ' AS value
            FROM log_user_activity
            WHERE ' . implode(' AND ', $conditions) . '
            GROUP BY DATE(lua_created_at)
        ';
        array_push($params, ...$rangeParams);
    }
    $rows = user_activity_rows(implode(' UNION ALL ', $queries), $params);
    $counts = [];
    foreach ($rows as $row) {
        $counts[(int) $row['range_id']][(string) $row['bucket_date']] = (int) $row['value'];
    }

    $maxDays = max(array_column($validated, 'days'));
    $series = [];
    foreach ($validated as $range) {
        $dates = [];
        $values = [];
        $total = 0;
        for ($offset = 0; $offset < $maxDays; $offset++) {
            if ($offset >= $range['days']) {
                $dates[] = null;
                $values[] = null;
                continue;
            }
            $date = $range['start']->modify('+' . $offset . ' days')->format('Y-m-d');
            $value = $counts[$range['id']][$date] ?? 0;
            $dates[] = $date;
            $values[] = $value;
            $total += $value;
        }
        $fallbackLabel = $range['start']->format('d M Y') . ' – ' . $range['end']->format('d M Y');
        $series[] = [
            'label' => $range['label'] !== '' ? $range['label'] . ' · ' . $fallbackLabel : $fallbackLabel,
            'start' => $range['start']->format('Y-m-d'),
            'end' => $range['end']->format('Y-m-d'),
            'days' => $range['days'],
            'dates' => $dates,
            'values' => $values,
            'total' => $total,
            'daily_average' => round($total / $range['days'], 2),
        ];
    }

    return [
        'timezone' => 'Asia/Jakarta',
        'granularity' => 'day',
        'metric' => $metric,
        'axis' => array_map(static fn (int $day): string => 'Day ' . $day, range(1, $maxDays)),
        'series' => $series,
    ];
}

function user_activity_compare_period(string $period, string $metric = 'events', string $pagePath = '', string $traffic = 'human'): array
{
    $allowedPeriods = ['1d', '3d', '7d', '14d', '1m'];
    if (!in_array($period, $allowedPeriods, true)) {
        throw new InvalidArgumentException('Period tidak valid.');
    }
    $timezone = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $timezone);

    if ($period === '1d') {
        return user_activity_compare_hours($today, $metric, $pagePath, $traffic);
    }

    if ($period === '1m') {
        $currentStart = $today->modify('first day of this month');
        $elapsedDays = ((int) $currentStart->diff($today)->days) + 1;
        $previousStart = $currentStart->modify('-1 month');
        $previousMonthEnd = $currentStart->modify('-1 day');
        $previousCandidateEnd = $previousStart->modify('+' . ($elapsedDays - 1) . ' days');
        $previousEnd = $previousCandidateEnd > $previousMonthEnd ? $previousMonthEnd : $previousCandidateEnd;
        return user_activity_compare_ranges([
            ['label' => 'Current MTD', 'start' => $currentStart->format('Y-m-d'), 'end' => $today->format('Y-m-d')],
            ['label' => 'Previous month', 'start' => $previousStart->format('Y-m-d'), 'end' => $previousEnd->format('Y-m-d')],
        ], $metric, $pagePath, $traffic);
    }

    $days = (int) substr($period, 0, -1);
    $currentStart = $today->modify('-' . ($days - 1) . ' days');
    $previousEnd = $currentStart->modify('-1 day');
    $previousStart = $previousEnd->modify('-' . ($days - 1) . ' days');
    return user_activity_compare_ranges([
        ['label' => 'Current', 'start' => $currentStart->format('Y-m-d'), 'end' => $today->format('Y-m-d')],
        ['label' => 'Previous', 'start' => $previousStart->format('Y-m-d'), 'end' => $previousEnd->format('Y-m-d')],
    ], $metric, $pagePath, $traffic);
}

function user_activity_compare_hours(DateTimeImmutable $day, string $metric, string $pagePath = '', string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $metricMap = [
        'events' => ['aggregate' => 'COUNT(*)', 'event' => null],
        'page_views' => ['aggregate' => 'COUNT(*)', 'event' => 'page_view'],
        'clicks' => ['aggregate' => 'COUNT(*)', 'event' => 'click'],
        'unique_users' => ['aggregate' => 'COUNT(DISTINCT COALESCE(lua_user_id, lua_session_id))', 'event' => null],
    ];
    if (!isset($metricMap[$metric])) {
        throw new InvalidArgumentException('Metric tidak valid.');
    }
    $days = [
        ['id' => 1, 'label' => 'Today', 'date' => $day],
        ['id' => 2, 'label' => 'Yesterday', 'date' => $day->modify('-1 day')],
    ];
    $queries = [];
    $params = [];
    foreach ($days as $item) {
        $conditions = ['lua_created_at >= ?', 'lua_created_at < ?', $trafficSql];
        $rangeParams = [$item['date']->format('Y-m-d 00:00:00'), $item['date']->modify('+1 day')->format('Y-m-d 00:00:00')];
        if ($metricMap[$metric]['event'] !== null) {
            $conditions[] = 'lua_event_type = ?';
            $rangeParams[] = $metricMap[$metric]['event'];
        }
        if ($metric === 'unique_users') {
            $conditions[] = 'COALESCE(lua_user_id, lua_session_id) IS NOT NULL';
        }
        if ($pagePath !== '') {
            $conditions[] = 'lua_page_path = ?';
            $rangeParams[] = $pagePath;
        }
        $queries[] = '
            SELECT
                ' . $item['id'] . ' AS range_id,
                HOUR(lua_created_at) AS bucket_hour,
                ' . $metricMap[$metric]['aggregate'] . ' AS value
            FROM log_user_activity
            WHERE ' . implode(' AND ', $conditions) . '
            GROUP BY HOUR(lua_created_at)
        ';
        array_push($params, ...$rangeParams);
    }
    $rows = user_activity_rows(implode(' UNION ALL ', $queries), $params);
    $counts = [];
    foreach ($rows as $row) {
        $counts[(int) $row['range_id']][(int) $row['bucket_hour']] = (int) $row['value'];
    }
    $series = [];
    foreach ($days as $item) {
        $values = [];
        $dates = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $values[] = $counts[$item['id']][$hour] ?? 0;
            $dates[] = $item['date']->format('Y-m-d') . ' ' . sprintf('%02d:00', $hour);
        }
        $total = array_sum($values);
        $series[] = [
            'label' => $item['label'] . ' · ' . $item['date']->format('d M Y'),
            'start' => $item['date']->format('Y-m-d'),
            'end' => $item['date']->format('Y-m-d'),
            'days' => 1,
            'dates' => $dates,
            'values' => $values,
            'total' => $total,
            'daily_average' => $total,
        ];
    }
    return [
        'timezone' => 'Asia/Jakarta',
        'granularity' => 'hour',
        'metric' => $metric,
        'axis' => array_map(static fn (int $hour): string => sprintf('%02d:00', $hour), range(0, 23)),
        'series' => $series,
    ];
}

function user_activity_summary(string $dateFrom = '', string $dateTo = '', string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $dateConditions = [$trafficSql];
    $dateParams = [];
    if ($dateFrom !== '') {
        $dateConditions[] = 'lua_created_at >= ?';
        $dateParams[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $end = (new DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d 00:00:00');
        $dateConditions[] = 'lua_created_at < ?';
        $dateParams[] = $end;
    }
    $dateSql = $dateConditions ? implode(' AND ', $dateConditions) : '';
    $where = static fn (string $condition = ''): string => ($dateSql !== '' || $condition !== '')
        ? ' WHERE ' . implode(' AND ', array_filter([$condition, $dateSql]))
        : '';

    return [
        'stats' => [
            'total_events' => user_activity_count('SELECT COUNT(*) FROM log_user_activity' . $where(), $dateParams),
            'page_views' => user_activity_count("SELECT COUNT(*) FROM log_user_activity" . $where("lua_event_type = 'page_view'"), $dateParams),
            'clicks' => user_activity_count("SELECT COUNT(*) FROM log_user_activity" . $where("lua_event_type = 'click'"), $dateParams),
            'unique_users' => user_activity_count('SELECT COUNT(DISTINCT COALESCE(lua_user_id, lua_session_id)) FROM log_user_activity' . $where('COALESCE(lua_user_id, lua_session_id) IS NOT NULL'), $dateParams),
        ],
        'top_pages' => user_activity_rows("
            SELECT
                COALESCE(NULLIF(SUBSTRING_INDEX(lua_page_path, '?', 1), ''), '(unknown)') AS label,
                COUNT(*) AS value
            FROM log_user_activity
            " . $where("lua_event_type = 'page_view'") . "
            GROUP BY COALESCE(NULLIF(SUBSTRING_INDEX(lua_page_path, '?', 1), ''), '(unknown)')
            ORDER BY value DESC, label ASC
            LIMIT 8
        ", $dateParams),
        'top_targets' => user_activity_rows("
            SELECT
                COALESCE(NULLIF(lua_target_label, ''), NULLIF(lua_target_id, ''), '(unknown)') AS label,
                COALESCE(lua_target_type, 'click') AS type,
                COUNT(*) AS value
            FROM log_user_activity
            " . $where("lua_event_type = 'click'") . "
            GROUP BY label, type
            ORDER BY value DESC, label ASC
            LIMIT 8
        ", $dateParams),
        'event_types' => user_activity_rows("
            SELECT
                lua_event_type AS label,
                COUNT(*) AS value
            FROM log_user_activity
            " . $where() . "
            GROUP BY lua_event_type
            ORDER BY value DESC, label ASC
            LIMIT 8
        ", $dateParams),
        'recent' => user_activity_rows("
            SELECT
                lua_id,
                lua_user_name,
                lua_user_id,
                lua_session_id,
                lua_event_type,
                lua_page_path,
                lua_target_type,
                lua_target_label,
                lua_target_url,
                lua_created_at
            FROM log_user_activity
            " . $where() . "
            ORDER BY lua_created_at DESC, lua_id DESC
            LIMIT 10
        ", $dateParams),
    ];
}

function user_activity_page_event_breakdown(string $startDate, string $endDate, string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $timezone = new DateTimeZone('Asia/Jakarta');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);
    if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate || $start > $end) {
        throw new InvalidArgumentException('Date range tidak valid.');
    }
    if (((int) $start->diff($end)->days) + 1 > 366) {
        throw new InvalidArgumentException('Date range maksimal 366 hari.');
    }

    $from = $start->format('Y-m-d 00:00:00');
    $until = $end->modify('+1 day')->format('Y-m-d 00:00:00');
    $normalizedPath = "COALESCE(NULLIF(TRIM(TRAILING '/' FROM SUBSTRING_INDEX(lua_page_path, '?', 1)), ''), '/')";
    $definitions = [
        ['key' => 'home', 'label' => 'Home', 'paths' => ['/', '/home']],
        ['key' => 'competition-series', 'label' => 'Competition Series', 'paths' => ['/competition-series']],
        ['key' => 'brake-pad', 'label' => 'Brake Pad', 'paths' => ['/brake-pad']],
        ['key' => 'street-series', 'label' => 'Street Series', 'paths' => ['/street-series']],
        ['key' => 'shipping', 'label' => 'Shipping', 'paths' => ['/shipping']],
    ];

    $result = [];
    foreach ($definitions as $definition) {
        $placeholders = implode(', ', array_fill(0, count($definition['paths']), '?'));
        $baseParams = [$from, $until, ...$definition['paths']];
        $summary = user_activity_rows("
            SELECT
                COUNT(*) AS total_events,
                SUM(lua_event_type = 'page_view') AS page_views,
                SUM(lua_event_type = 'click') AS clicks,
                COUNT(DISTINCT COALESCE(lua_user_id, lua_session_id)) AS unique_users,
                COUNT(DISTINCT CASE WHEN lua_event_type = 'page_view' THEN COALESCE(lua_user_id, lua_session_id) END) AS unique_visitors
            FROM log_user_activity
            WHERE lua_created_at >= ? AND lua_created_at < ? AND {$trafficSql}
              AND {$normalizedPath} IN ({$placeholders})
        ", $baseParams)[0] ?? [];

        $result[] = $definition + ['summary' => $summary];
    }

    return $result;
}

function user_activity_page_group_detail(string $group, string $startDate, string $endDate, int $page = 1, int $perPage = 10, string $sortBy = 'page', string $sortDirection = 'asc', string $search = '', string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $definitions = [
        'home' => ['label' => 'Home', 'paths' => ['/', '/home'], 'product_prefix' => null],
        'competition-series' => ['label' => 'Competition Series', 'paths' => ['/competition-series'], 'product_prefix' => '/competition-series/'],
        'brake-pad' => ['label' => 'Brake Pad', 'paths' => ['/brake-pad'], 'product_prefix' => '/brake-pad/'],
        'street-series' => ['label' => 'Street Series', 'paths' => ['/street-series'], 'product_prefix' => '/street-series/'],
        'shipping' => ['label' => 'Shipping', 'paths' => ['/shipping'], 'product_prefix' => null],
    ];
    if (!isset($definitions[$group])) {
        throw new InvalidArgumentException('Page group tidak ditemukan.');
    }

    $timezone = new DateTimeZone('Asia/Jakarta');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);
    if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate || $start > $end) {
        throw new InvalidArgumentException('Date range tidak valid.');
    }
    if (((int) $start->diff($end)->days) + 1 > 366) {
        throw new InvalidArgumentException('Date range maksimal 366 hari.');
    }

    $definition = $definitions[$group];
    $normalizedPath = "COALESCE(NULLIF(TRIM(TRAILING '/' FROM SUBSTRING_INDEX(lua_page_path, '?', 1)), ''), '/')";
    $conditions = [];
    $pathParams = [];
    foreach ($definition['paths'] as $path) {
        $conditions[] = "{$normalizedPath} = ?";
        $pathParams[] = $path;
    }
    if ($definition['product_prefix'] !== null) {
        $conditions[] = "{$normalizedPath} REGEXP ?";
        $pathParams[] = '^' . $definition['product_prefix'] . '[0-9]+$';
    }

    $dateParams = [
        $start->format('Y-m-d 00:00:00'),
        $end->modify('+1 day')->format('Y-m-d 00:00:00'),
    ];
    $whereSql = "lua_created_at >= ? AND lua_created_at < ? AND {$trafficSql} AND (" . implode(' OR ', $conditions) . ")";
    $queryParams = [...$dateParams, ...$pathParams];
    $perPage = max(1, min(500, $perPage));
    $sortColumns = [
        'visitors' => 'unique_visitors',
        'views' => 'page_views',
        'clicks' => 'clicks',
        'events' => 'total_events',
        'activity' => 'last_activity',
    ];
    if ($sortBy !== 'page' && !isset($sortColumns[$sortBy])) {
        $sortBy = 'page';
    }
    $sortDirection = strtolower($sortDirection) === 'desc' ? 'desc' : 'asc';

    $catalogGroups = [
        'competition-series' => ['type_code' => 'disc_competition', 'description' => 'Competition Series product listing.'],
        'street-series' => ['type_code' => 'disc_street', 'description' => 'Street Series product listing.'],
        'brake-pad' => ['type_code' => 'brake_pad', 'description' => 'Brake Pad product listing.'],
    ];
    if (isset($catalogGroups[$group])) {
        $catalogGroup = $catalogGroups[$group];
        $listingPath = (string) $definition['paths'][0];
        $productPrefix = (string) $definition['product_prefix'];
        $typeCode = (string) $catalogGroup['type_code'];
        $listingDescription = (string) $catalogGroup['description'];
        $search = trim($search);
        $searchPattern = '%' . strtr($search, ['=' => '==', '%' => '=%', '_' => '=_']) . '%';
        $includeListing = $search === '' ? 1 : 0;
        $totalRows = user_activity_count("
            SELECT ? + COUNT(*)
            FROM ms_products p
            INNER JOIN ms_product_types pt ON pt.mpt_id = p.mpr_mpt_id
            WHERE p.mpr_is_active = 'Y'
              AND pt.mpt_code = ?
              AND (? = '' OR p.mpr_title LIKE ? ESCAPE '=')
        ", [$includeListing, $typeCode, $search, $searchPattern]);
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $page = min(max(1, $page), $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($sortBy === 'page') {
            $direction = strtoupper($sortDirection);
            $orderBy = "catalog_page.sort_order {$direction}, catalog_page.product_id {$direction}";
        } else {
            $orderBy = $sortColumns[$sortBy] . ' ' . strtoupper($sortDirection) . ', catalog_page.sort_order ASC, catalog_page.product_id ASC';
        }

        $rows = user_activity_rows("
            SELECT
                catalog_page.page_path,
                catalog_page.description,
                COALESCE(activity.unique_visitors, 0) AS unique_visitors,
                COALESCE(activity.page_views, 0) AS page_views,
                COALESCE(activity.clicks, 0) AS clicks,
                COALESCE(activity.total_events, 0) AS total_events,
                activity.last_activity
            FROM (
                SELECT
                    ? AS page_path,
                    ? AS description,
                    0 AS sort_order,
                    0 AS product_id
                WHERE ? = 1
                UNION ALL
                SELECT
                    CONCAT(?, p.mpr_id),
                    p.mpr_title,
                    1,
                    p.mpr_id
                FROM ms_products p
                INNER JOIN ms_product_types pt ON pt.mpt_id = p.mpr_mpt_id
                WHERE p.mpr_is_active = 'Y'
                  AND pt.mpt_code = ?
                  AND (? = '' OR p.mpr_title LIKE ? ESCAPE '=')
            ) catalog_page
            LEFT JOIN (
                SELECT
                    {$normalizedPath} AS page_path,
                    COUNT(DISTINCT CASE WHEN lua_event_type = 'page_view' THEN COALESCE(lua_user_id, lua_session_id) END) AS unique_visitors,
                    SUM(lua_event_type = 'page_view') AS page_views,
                    SUM(lua_event_type = 'click') AS clicks,
                    COUNT(*) AS total_events,
                    MAX(lua_created_at) AS last_activity
                FROM log_user_activity
                WHERE lua_created_at >= ? AND lua_created_at < ? AND {$trafficSql}
                  AND ({$normalizedPath} = ? OR {$normalizedPath} REGEXP ?)
                GROUP BY page_path
            ) activity ON activity.page_path = catalog_page.page_path
            ORDER BY {$orderBy}
            LIMIT {$perPage} OFFSET {$offset}
        ", [
            $listingPath,
            $listingDescription,
            $includeListing,
            $productPrefix,
            $typeCode,
            $search,
            $searchPattern,
            ...$dateParams,
            $listingPath,
            '^' . $productPrefix . '[0-9]+$',
        ]);

        return [
            'key' => $group,
            'label' => $definition['label'],
            'pages' => $rows,
            'page' => $page,
            'per_page' => $perPage,
            'total_rows' => $totalRows,
            'total_pages' => $totalPages,
            'offset' => $offset,
            'sort_by' => $sortBy,
            'sort_direction' => $sortDirection,
        ];
    }

    $totalRows = user_activity_count("
        SELECT COUNT(DISTINCT {$normalizedPath})
        FROM log_user_activity
        WHERE {$whereSql}
    ", $queryParams);
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min(max(1, $page), $totalPages);
    $offset = ($page - 1) * $perPage;

    if ($sortBy === 'page') {
        $pageDirection = strtoupper($sortDirection);
        $orderBy = "CASE WHEN page_path IN (" . implode(', ', array_fill(0, count($definition['paths']), '?')) . ") THEN 0 ELSE 1 END {$pageDirection}, CAST(SUBSTRING_INDEX(page_path, '/', -1) AS UNSIGNED) {$pageDirection}, page_path {$pageDirection}";
    } else {
        $orderBy = $sortColumns[$sortBy] . ' ' . strtoupper($sortDirection) . ', page_path ASC';
    }
    $sortParams = $sortBy === 'page' ? $definition['paths'] : [];

    $rows = user_activity_rows("
        SELECT
            {$normalizedPath} AS page_path,
            COUNT(DISTINCT CASE WHEN lua_event_type = 'page_view' THEN COALESCE(lua_user_id, lua_session_id) END) AS unique_visitors,
            SUM(lua_event_type = 'page_view') AS page_views,
            SUM(lua_event_type = 'click') AS clicks,
            COUNT(*) AS total_events,
            MAX(lua_created_at) AS last_activity
        FROM log_user_activity
        WHERE {$whereSql}
        GROUP BY page_path
        ORDER BY {$orderBy}
        LIMIT {$perPage} OFFSET {$offset}
    ", [
        ...$queryParams,
        ...$sortParams,
    ]);

    return [
        'key' => $group,
        'label' => $definition['label'],
        'pages' => $rows,
        'page' => $page,
        'per_page' => $perPage,
        'total_rows' => $totalRows,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'sort_by' => $sortBy,
        'sort_direction' => $sortDirection,
    ];
}

function user_activity_page_event_log(string $group, string $pagePath, string $startDate, string $endDate, int $page = 1, int $perPage = 10, string $traffic = 'human'): array
{
    $trafficSql = user_activity_traffic_sql($traffic);
    $allowed = [
        'home' => '#^/(?:home)?$#',
        'competition-series' => '#^/competition-series(?:/[0-9]+)?$#',
        'brake-pad' => '#^/brake-pad(?:/[0-9]+)?$#',
        'street-series' => '#^/street-series(?:/[0-9]+)?$#',
        'shipping' => '#^/shipping$#',
    ];
    if (!isset($allowed[$group]) || !preg_match($allowed[$group], $pagePath)) {
        throw new InvalidArgumentException('Page tidak valid untuk group ini.');
    }

    $timezone = new DateTimeZone('Asia/Jakarta');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);
    if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate || $start > $end) {
        throw new InvalidArgumentException('Date range tidak valid.');
    }

    $normalizedPath = "COALESCE(NULLIF(TRIM(TRAILING '/' FROM SUBSTRING_INDEX(lua_page_path, '?', 1)), ''), '/')";
    $params = [$start->format('Y-m-d 00:00:00'), $end->modify('+1 day')->format('Y-m-d 00:00:00'), $pagePath];
    $whereSql = "lua_created_at >= ? AND lua_created_at < ? AND {$trafficSql} AND {$normalizedPath} = ?";
    $totalRows = user_activity_count("SELECT COUNT(*) FROM log_user_activity WHERE {$whereSql}", $params);
    $perPage = max(1, min(500, $perPage));
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min(max(1, $page), $totalPages);
    $offset = ($page - 1) * $perPage;

    $rows = user_activity_rows("
        SELECT
            lua_id,
            lua_user_name,
            lua_user_id,
            lua_session_id,
            lua_event_type,
            lua_target_type,
            lua_target_id,
            lua_target_label,
            lua_target_url,
            lua_created_at
        FROM log_user_activity
        WHERE {$whereSql}
        ORDER BY lua_created_at DESC, lua_id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ", $params);

    return [
        'events' => $rows,
        'page' => $page,
        'per_page' => $perPage,
        'total_rows' => $totalRows,
        'total_pages' => $totalPages,
        'offset' => $offset,
    ];
}
