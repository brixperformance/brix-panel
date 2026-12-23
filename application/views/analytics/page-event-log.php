<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/models/UserActivity.php';

bootstrap_page();
$traffic = activity_traffic($_GET['traffic'] ?? null);
if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function page_event_log_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$parts = array_values(array_filter(explode('/', trim($requestPath, '/'))));
$pageEventGroup = trim((string) ($_GET['event_group'] ?? ($parts[1] ?? '')));
$trackedPath = trim((string) ($_GET['event_path'] ?? ($_GET['path'] ?? '')));
if ($trackedPath === '' && ($parts[2] ?? '') === 'activity') {
    $trackedPath = $pageEventGroup === 'home' ? '/' : '/' . $pageEventGroup;
}
$preset = trim((string) ($_GET['period'] ?? '7d'));
$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$startDate = trim((string) ($_GET['start'] ?? $today->modify('-6 days')->format('Y-m-d')));
$endDate = trim((string) ($_GET['end'] ?? $today->format('Y-m-d')));
$page = max(1, (int) ($_GET['page'] ?? 1));
$searchValue = $_GET['search'] ?? '';
$search = is_scalar($searchValue) ? trim((string) $searchValue) : '';
$search = function_exists('mb_substr') ? mb_substr($search, 0, 120) : substr($search, 0, 120);

$data = ['events' => [], 'page' => 1, 'per_page' => panel_page_size(), 'total_rows' => 0, 'total_pages' => 1, 'offset' => 0];
$dbError = '';
try {
    $data = user_activity_page_event_log($pageEventGroup, $trackedPath, $startDate, $endDate, $page, panel_page_size(), $traffic);
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $dbError = $exception->getMessage();
} catch (Throwable $exception) {
    $dbError = 'Activity database belum bisa diakses: ' . $exception->getMessage();
}

$backQueryParams = ['traffic' => $traffic, 'per_page' => panel_page_size(), 'period' => $preset, 'start' => $startDate, 'end' => $endDate, 'sort_by' => $_GET['sort_by'] ?? 'page', 'sort_dir' => $_GET['sort_dir'] ?? 'asc'];
if ($search !== '') {
    $backQueryParams['search'] = $search;
}
$backQuery = http_build_query($backQueryParams);
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title>Event Details - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>

    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">
<div class="page iu-layout"><?php include VIEW_PATH . '/layouts/sidebar.php'; ?><div class="page-wrapper iu-page">
    <?php panel_topbar('BRIX Analytics / Page Events', 'Event Details',
        '<a class="iu-btn" href="/page-events/' . page_event_log_esc($pageEventGroup) . '?' . page_event_log_esc($backQuery) . '">Back to pages</a>'); ?>
    <main class="page-body iu-page-body">
        <?php require VIEW_PATH . '/analytics/traffic-filter.php'; ?>
        <div class="iu-muted"><code><?= page_event_log_esc($trackedPath) ?></code></div><div class="container-xl">
        <?php if ($dbError !== ''): ?><div class="alert alert-danger"><?= page_event_log_esc($dbError) ?></div><?php endif; ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap"><div><h3 class="card-title mb-1">Event Log</h3><div class="text-secondary small">Setiap event yang tercatat pada page ini.</div></div><div class="text-secondary small"><?= page_event_log_esc($startDate) ?> – <?= page_event_log_esc($endDate) ?> · WIB</div></div>
            <div class="table-responsive"><table class="iu-table table table-vcenter card-table"><thead><tr><th>Time</th><th>Visitor</th><th>Visitor ID</th><th>Event</th><th>Target</th><th>Target ID</th><th>Type</th><th>Target URL</th></tr></thead><tbody>
                <?php foreach ($data['events'] as $event): ?>
                    <tr><td class="text-nowrap"><?= page_event_log_esc($event['lua_created_at']) ?></td><td><div class="fw-medium"><?= page_event_log_esc($event['lua_user_name'] ?: 'Anonymous') ?></div></td><td><code class="small"><?= page_event_log_esc(substr((string) ($event['lua_user_id'] ?: $event['lua_session_id']), 0, 16)) ?></code></td><td><span class="badge bg-blue-lt"><?= page_event_log_esc($event['lua_event_type']) ?></span></td><td><div class="fw-medium"><?= page_event_log_esc($event['lua_target_label'] ?: '-') ?></div></td><td><div><?= page_event_log_esc($event['lua_target_id'] ?: '') ?></div></td><td><?= page_event_log_esc($event['lua_target_type'] ?: '-') ?></td><td class="text-truncate" style="max-width:18rem" title="<?= page_event_log_esc($event['lua_target_url']) ?>"><?= page_event_log_esc($event['lua_target_url'] ?: '-') ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$data['events']): ?><tr><td colspan="8" class="text-center text-secondary py-4">No events found.</td></tr><?php endif; ?>
            </tbody></table></div>
            <div class="card-footer"><?= panel_pager((int) $data['total_rows'], (int) $data['page']) ?></div>
        </div>
    </div></main>
</div></div></body></html>
