<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/models/UserActivity.php';

bootstrap_page();

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function user_activity_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function user_activity_format_datetime(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '-';
    }

    try {
        return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');
    } catch (Throwable $exception) {
        return $value;
    }
}

function user_activity_build_url(array $overrides): string
{
    $query = array_merge($_GET, $overrides);
    foreach ($query as $key => $value) {
        if ($value === '' || $value === null) {
            unset($query[$key]);
        }
    }

    return '/user-activity' . ($query ? '?' . http_build_query($query) : '');
}

$eventType = trim((string) ($_GET['event_type'] ?? ''));
$pagePath = trim((string) ($_GET['page_path'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$timelineDate = trim((string) ($_GET['timeline_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $timelineDate)) {
    $timelineDate = date('Y-m-d');
}

$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 15;
$dbError = '';
$summary = [
    'stats' => ['total_events' => 0, 'unique_users' => 0, 'page_views' => 0, 'clicks' => 0],
    'top_pages' => [],
    'top_targets' => [],
    'event_types' => [],
    'recent' => [],
];
$activities = [];
$eventOptions = [];
$pageOptions = [];
$totalRows = 0;
$totalPages = 1;
$timeline = [];

try {
    $where = [];
    $params = [];

    if ($eventType !== '') {
        $where[] = 'lua_event_type = ?';
        $params[] = $eventType;
    }

    if ($pagePath !== '') {
        $where[] = 'lua_page_path = ?';
        $params[] = $pagePath;
    }

    if ($searchQuery !== '') {
        $where[] = '(lua_user_name LIKE ? OR lua_user_id LIKE ? OR lua_session_id LIKE ? OR lua_target_label LIKE ? OR lua_page_path LIKE ? OR lua_target_url LIKE ?)';
        $like = '%' . $searchQuery . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $totalRows = user_activity_count("SELECT COUNT(*) FROM log_user_activity {$whereSql}", $params);
    $totalPages = max(1, (int) ceil($totalRows / $pageSize));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $pageSize;

    $activities = user_activity_rows("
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
        {$whereSql}
        ORDER BY lua_created_at DESC, lua_id DESC
        LIMIT {$pageSize} OFFSET {$offset}
    ", $params);

    $summary = user_activity_summary();
    $eventOptions = user_activity_rows('SELECT DISTINCT lua_event_type AS value FROM log_user_activity ORDER BY lua_event_type ASC');
    $pageOptions = user_activity_rows('SELECT DISTINCT lua_page_path AS value FROM log_user_activity WHERE lua_page_path IS NOT NULL ORDER BY lua_page_path ASC');
    $timeline = user_activity_timeline_for_date($timelineDate);
} catch (Throwable $exception) {
    $dbError = 'Activity database belum bisa diakses: ' . $exception->getMessage();
    $timeline = array_map(static fn (int $hour): array => ['label' => sprintf('%02d:00', $hour), 'value' => 0], range(0, 23));
}

$topPageVisits = array_slice($summary['top_pages'], 0, 8);
$topPageVisitMax = 0;
foreach ($topPageVisits as $pageVisit) {
    $topPageVisitMax = max($topPageVisitMax, (int) $pageVisit['value']);
}

$timelineLabelsJson = json_encode(array_column($timeline, 'label'), JSON_UNESCAPED_UNICODE);
$timelineValuesJson = json_encode(array_map('intval', array_column($timeline, 'value')));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>User Activity - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-flags.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-socials.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-payments.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-vendors.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-marketing.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"/>
    <link href="/preview/css/demo.css" rel="stylesheet"/>
    <link href="/assets/css/dashboard.css" rel="stylesheet"/>
    <style>
        .activity-log-table { table-layout: fixed; min-width: 980px; }
        .activity-log-table__time { width: 11rem; }
        .activity-log-table__user { width: 14rem; }
        .activity-log-table__event { width: 8rem; }
        .activity-log-table__url { width: 16rem; }
        .activity-log-table__scroll-value {
            max-width: 100%;
            overflow-x: auto;
            white-space: nowrap;
        }
        .page-traffic-item {
            align-items: center;
            display: grid;
            gap: 1rem;
            grid-template-columns: minmax(0, 1fr) auto;
            margin-bottom: .75rem;
        }
        .page-traffic-path {
            background: var(--tblr-bg-surface-secondary);
            border-radius: 6px;
            min-height: 2rem;
            overflow: hidden;
            padding: .35rem .5rem;
            position: relative;
        }
        .page-traffic-bar {
            background: rgba(32, 107, 196, .18);
            bottom: 0;
            left: 0;
            position: absolute;
            top: 0;
        }
        .page-traffic-label {
            display: block;
            overflow: hidden;
            position: relative;
            text-overflow: ellipsis;
            white-space: nowrap;
            z-index: 1;
        }
    </style>
</head>
<body>
    <script src="/assets/dist/js/tabler-theme.js"></script>
    <div class="page">
        <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
        <div class="page-wrapper">
            <div class="page-header d-print-none">
                <div class="container-xl">
                    <div class="row g-2 align-items-center">
                        <div class="col">
                            <div class="page-pretitle">BRIX Analytics</div>
                            <h1 class="page-title">User Activity</h1>
                            <div class="text-secondary mt-1">Pantau page views, clicks, dan aktivitas admin panel BRIX.</div>
                        </div>
                    </div>
                </div>
            </div>
            <main class="page-body">
                <div class="container-xl">
                    <?php if ($dbError !== ''): ?>
                        <div class="alert alert-danger"><?= user_activity_esc($dbError) ?></div>
                    <?php endif; ?>

                    <div class="row row-cards mb-3">
                        <div class="col-sm-6 col-xl-3">
                            <div class="card h-100"><div class="card-body">
                                <div class="text-secondary mb-1">Total Events</div>
                                <div class="h1 mb-0"><?= number_format((int) $summary['stats']['total_events']) ?></div>
                            </div></div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="card h-100"><div class="card-body">
                                <div class="text-secondary mb-1">Unique Users</div>
                                <div class="h1 mb-0"><?= number_format((int) $summary['stats']['unique_users']) ?></div>
                            </div></div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="card h-100"><div class="card-body">
                                <div class="text-secondary mb-1">Page Views</div>
                                <div class="h1 mb-0"><?= number_format((int) $summary['stats']['page_views']) ?></div>
                            </div></div>
                        </div>
                        <div class="col-sm-6 col-xl-3">
                            <div class="card h-100"><div class="card-body">
                                <div class="text-secondary mb-1">Tracked Clicks</div>
                                <div class="h1 mb-0"><?= number_format((int) $summary['stats']['clicks']) ?></div>
                            </div></div>
                        </div>
                    </div>

                    <div class="row row-cards mb-3">
                        <div class="col-lg-8">
                            <div class="card h-100">
                                <div class="card-header d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                    <div>
                                        <h3 class="card-title mb-1">Activity Timeline</h3>
                                        <div class="text-secondary small">Hourly events for <?= user_activity_esc($timelineDate) ?></div>
                                    </div>
                                    <form method="get" class="d-flex align-items-end gap-2">
                                        <?php foreach ($_GET as $key => $value): ?>
                                            <?php if (in_array((string) $key, ['timeline_date', 'page'], true) || is_array($value)) continue; ?>
                                            <input type="hidden" name="<?= user_activity_esc($key) ?>" value="<?= user_activity_esc($value) ?>">
                                        <?php endforeach; ?>
                                        <div>
                                            <label class="form-label small mb-1">Date</label>
                                            <input class="form-control form-control-sm" type="date" name="timeline_date" value="<?= user_activity_esc($timelineDate) ?>">
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                                    </form>
                                </div>
                                <div class="card-body"><div id="chart-activity-timeline" style="min-height: 300px;"></div></div>
                            </div>
                        </div>
                        <div class="col-lg-4">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h3 class="card-title mb-4">Page Traffic</h3>
                                    <?php if (!$topPageVisits): ?>
                                        <div class="text-secondary">No page traffic recorded yet.</div>
                                    <?php else: ?>
                                        <?php foreach ($topPageVisits as $pageVisit): ?>
                                            <?php
                                                $visits = (int) $pageVisit['value'];
                                                $barWidth = $topPageVisitMax > 0 ? max(8, (int) round(($visits / $topPageVisitMax) * 100)) : 0;
                                            ?>
                                            <div class="page-traffic-item">
                                                <div class="page-traffic-path" title="<?= user_activity_esc($pageVisit['label']) ?>">
                                                    <span class="page-traffic-bar" style="width: <?= $barWidth ?>%;"></span>
                                                    <span class="page-traffic-label"><?= user_activity_esc($pageVisit['label']) ?></span>
                                                </div>
                                                <div class="fw-medium"><?= number_format($visits) ?></div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3">
                        <div class="card-body">
                            <form method="get" class="row g-3 align-items-end">
                                <input type="hidden" name="timeline_date" value="<?= user_activity_esc($timelineDate) ?>">
                                <div class="col-md-3">
                                    <label class="form-label">Event type</label>
                                    <select class="form-select" name="event_type">
                                        <option value="">All events</option>
                                        <?php foreach ($eventOptions as $option): ?>
                                            <option value="<?= user_activity_esc($option['value']) ?>" <?= $eventType === (string) $option['value'] ? 'selected' : '' ?>><?= user_activity_esc($option['value']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Page</label>
                                    <select class="form-select" name="page_path">
                                        <option value="">All pages</option>
                                        <?php foreach ($pageOptions as $option): ?>
                                            <option value="<?= user_activity_esc($option['value']) ?>" <?= $pagePath === (string) $option['value'] ? 'selected' : '' ?>><?= user_activity_esc($option['value']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Search</label>
                                    <input class="form-control" type="text" name="q" value="<?= user_activity_esc($searchQuery) ?>" placeholder="User, target, page, or URL">
                                </div>
                                <div class="col-md-2">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary flex-fill">Apply</button>
                                        <a href="/user-activity" class="btn btn-outline-secondary">Reset</a>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between gap-3 flex-wrap">
                            <div>
                                <h3 class="card-title mb-1">Activity Log</h3>
                                <div class="text-secondary small"><?= number_format($totalRows) ?> rows</div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table activity-log-table">
                                <colgroup>
                                    <col class="activity-log-table__time">
                                    <col class="activity-log-table__user">
                                    <col class="activity-log-table__event">
                                    <col>
                                    <col>
                                    <col class="activity-log-table__url">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>User</th>
                                        <th>Event</th>
                                        <th>Page</th>
                                        <th>Target</th>
                                        <th>URL</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activities as $activity): ?>
                                        <tr>
                                            <td class="text-nowrap"><?= user_activity_esc(user_activity_format_datetime($activity['lua_created_at'] ?? '')) ?></td>
                                            <td>
                                                <div class="fw-medium"><?= user_activity_esc($activity['lua_user_name'] ?: 'Unknown') ?></div>
                                                <div class="text-secondary small"><code><?= user_activity_esc(substr((string) ($activity['lua_user_id'] ?: $activity['lua_session_id']), 0, 16)) ?></code></div>
                                            </td>
                                            <td><span class="badge bg-blue-lt"><?= user_activity_esc($activity['lua_event_type']) ?></span></td>
                                            <td><div class="activity-log-table__scroll-value"><code><?= user_activity_esc($activity['lua_page_path'] ?: '-') ?></code></div></td>
                                            <td>
                                                <div><?= user_activity_esc($activity['lua_target_label'] ?: '-') ?></div>
                                                <div class="text-secondary small"><?= user_activity_esc($activity['lua_target_type'] ?: '') ?></div>
                                            </td>
                                            <td class="text-truncate" title="<?= user_activity_esc($activity['lua_target_url'] ?: '') ?>"><?= user_activity_esc($activity['lua_target_url'] ?: '-') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$activities): ?>
                                        <tr><td colspan="6" class="text-secondary">No activity yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="text-secondary small">Page <?= $currentPage ?> of <?= $totalPages ?></div>
                            <div class="btn-list">
                                <a class="btn btn-sm <?= $currentPage <= 1 ? 'disabled' : '' ?>" href="<?= $currentPage <= 1 ? '#' : user_activity_esc(user_activity_build_url(['page' => $currentPage - 1])) ?>" <?= $currentPage <= 1 ? 'aria-disabled="true"' : '' ?>>Previous</a>
                                <a class="btn btn-sm <?= $currentPage >= $totalPages ? 'disabled' : '' ?>" href="<?= $currentPage >= $totalPages ? '#' : user_activity_esc(user_activity_build_url(['page' => $currentPage + 1])) ?>" <?= $currentPage >= $totalPages ? 'aria-disabled="true"' : '' ?>>Next</a>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="/assets/dist/js/tabler.js"></script>
    <script src="/assets/dist/tabler-dev/core/libs/apexcharts/dist/apexcharts.min.js"></script>
    <script>
    (function () {
        var el = document.getElementById('chart-activity-timeline');
        if (!el || !window.ApexCharts) return;

        new ApexCharts(el, {
            chart: { type: 'area', height: 300, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
            series: [{ name: 'Events per hour', data: <?= $timelineValuesJson ?: '[]' ?> }],
            xaxis: { categories: <?= $timelineLabelsJson ?: '[]' ?>, labels: { rotate: -35 } },
            colors: ['#206bc4'],
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            fill: { opacity: 0.16 },
            grid: { strokeDashArray: 4 }
        }).render();
    }());
    </script>
    <script src="/assets/js/idle-timeout.js" defer></script>
</body>
</html>
