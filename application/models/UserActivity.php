<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/configs/shop_pdo.php';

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

function user_activity_truncate($value, int $length): string
{
    $text = trim((string) $value);
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $length);
    }

    return substr($text, 0, $length);
}

function user_activity_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value === '') {
            continue;
        }

        return trim(explode(',', $value)[0]);
    }

    return '';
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

function user_activity_timeline_for_date(string $date): array
{
    $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dateTime) {
        $dateTime = new DateTimeImmutable('today');
    }

    $start = $dateTime->format('Y-m-d 00:00:00');
    $end = $dateTime->modify('+1 day')->format('Y-m-d 00:00:00');

    $rows = user_activity_rows("
        SELECT HOUR(lua_created_at) AS hour_value, COUNT(*) AS value
        FROM log_user_activity
        WHERE lua_created_at >= ? AND lua_created_at < ?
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

function user_activity_summary(): array
{
    return [
        'stats' => [
            'total_events' => user_activity_count('SELECT COUNT(*) FROM log_user_activity'),
            'page_views' => user_activity_count("SELECT COUNT(*) FROM log_user_activity WHERE lua_event_type = 'page_view'"),
            'clicks' => user_activity_count("SELECT COUNT(*) FROM log_user_activity WHERE lua_event_type = 'click'"),
            'unique_users' => user_activity_count('SELECT COUNT(DISTINCT COALESCE(lua_user_id, lua_session_id)) FROM log_user_activity WHERE COALESCE(lua_user_id, lua_session_id) IS NOT NULL'),
        ],
        'top_pages' => user_activity_rows("
            SELECT COALESCE(NULLIF(SUBSTRING_INDEX(lua_page_path, '?', 1), ''), '(unknown)') AS label, COUNT(*) AS value
            FROM log_user_activity
            WHERE lua_event_type = 'page_view'
            GROUP BY COALESCE(NULLIF(SUBSTRING_INDEX(lua_page_path, '?', 1), ''), '(unknown)')
            ORDER BY value DESC, label ASC
            LIMIT 8
        "),
        'top_targets' => user_activity_rows("
            SELECT
                COALESCE(NULLIF(lua_target_label, ''), NULLIF(lua_target_id, ''), '(unknown)') AS label,
                COALESCE(lua_target_type, 'click') AS type,
                COUNT(*) AS value
            FROM log_user_activity
            WHERE lua_event_type = 'click'
            GROUP BY label, type
            ORDER BY value DESC, label ASC
            LIMIT 8
        "),
        'event_types' => user_activity_rows("
            SELECT lua_event_type AS label, COUNT(*) AS value
            FROM log_user_activity
            GROUP BY lua_event_type
            ORDER BY value DESC, label ASC
            LIMIT 8
        "),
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
            ORDER BY lua_created_at DESC, lua_id DESC
            LIMIT 10
        "),
    ];
}
