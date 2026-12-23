<?php

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/Response.php';
require_once __DIR__ . '/../../models/UserActivity.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    send_json_response(['success' => false, 'message' => 'Authentication required.'], 401);
}

header('Cache-Control: private, no-store');

try {
    $period = trim((string) ($_GET['period'] ?? '7d'));
    $metric = trim((string) ($_GET['metric'] ?? 'events'));
    $pagePath = user_activity_truncate($_GET['page_path'] ?? '', 255);
    $traffic = activity_traffic($_GET['traffic'] ?? null);
    $comparison = user_activity_compare_period($period, $metric, $pagePath, $traffic);
    send_json_response(['success' => true] + $comparison);
} catch (InvalidArgumentException $exception) {
    send_json_response(['success' => false, 'message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('User activity timeline error: ' . $exception->getMessage());
    send_json_response(['success' => false, 'message' => 'Activity timeline belum dapat dimuat.'], 500);
}
