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

function page_event_detail_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function page_event_detail_info(string $label, string $description): string
{
    return '<span class="d-inline-flex align-items-center gap-1">' . page_event_detail_esc($label)
        . '<span class="text-secondary" role="button" tabindex="0" data-panel-toggle="tooltip" title="' . page_event_detail_esc($description) . '">'
        . '<span class="d-inline-flex align-items-center justify-content-center border rounded-circle" style="width:1.1rem;height:1.1rem;font-size:.7rem;line-height:1">?</span></span></span>';
}

function page_event_detail_sort_menu(string $field, string $firstLabel, string $firstDirection, string $secondLabel, string $secondDirection, array $query, string $currentField, string $currentDirection): string
{
    $buttonClass = $currentField === $field ? 'text-primary' : 'text-secondary';
    $item = static function (string $label, string $direction) use ($field, $query, $currentField, $currentDirection): string {
        $url = '?' . http_build_query(array_merge($query, ['sort_by' => $field, 'sort_dir' => $direction, 'page' => 1]));
        $active = $currentField === $field && $currentDirection === $direction;
        return '<a class="dropdown-item' . ($active ? ' active' : '') . '" href="' . page_event_detail_esc($url) . '">' . page_event_detail_esc($label) . '</a>';
    };

    return '<span class="dropdown"><button type="button" class="iu-btn iu-small btn btn-link btn-sm btn-icon p-0 ' . $buttonClass . '" data-panel-toggle="dropdown" aria-expanded="false" title="Sort ' . page_event_detail_esc($field) . '">'
        . '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l4 -4l4 4"/><path d="M7 5v14"/><path d="M21 15l-4 4l-4 -4"/><path d="M17 19v-14"/></svg></button>'
        . '<div class="dropdown-menu dropdown-menu-end">' . $item($firstLabel, $firstDirection) . $item($secondLabel, $secondDirection) . '</div></span>';
}

$pageEventGroup = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$showsDescription = in_array($pageEventGroup, ['competition-series', 'street-series', 'brake-pad'], true);
$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$preset = trim((string) ($_GET['period'] ?? '7d'));
if (!in_array($preset, ['today', '7d', '30d', 'custom'], true)) {
    $preset = '7d';
}
$startDate = $today->modify('-6 days')->format('Y-m-d');
$endDate = $today->format('Y-m-d');
if ($preset === 'today') {
    $startDate = $endDate;
} elseif ($preset === '30d') {
    $startDate = $today->modify('-29 days')->format('Y-m-d');
} elseif ($preset === 'custom') {
    $startDate = trim((string) ($_GET['start'] ?? $startDate));
    $endDate = trim((string) ($_GET['end'] ?? $endDate));
}

$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$sortBy = trim((string) ($_GET['sort_by'] ?? 'page'));
$sortDirection = trim((string) ($_GET['sort_dir'] ?? ($sortBy === 'page' ? 'asc' : 'desc')));
$searchValue = $_GET['search'] ?? '';
$search = is_scalar($searchValue) ? trim((string) $searchValue) : '';
$search = function_exists('mb_substr') ? mb_substr($search, 0, 120) : substr($search, 0, 120);
$detail = ['label' => 'Page detail', 'pages' => [], 'page' => 1, 'per_page' => 10, 'total_rows' => 0, 'total_pages' => 1, 'offset' => 0, 'sort_by' => 'page', 'sort_direction' => 'asc'];
$dbError = '';
try {
    $detail = user_activity_page_group_detail($pageEventGroup, $startDate, $endDate, $requestedPage, panel_page_size(), $sortBy, $sortDirection, $showsDescription ? $search : '', $traffic);
    $sortBy = (string) $detail['sort_by'];
    $sortDirection = (string) $detail['sort_direction'];
} catch (InvalidArgumentException $exception) {
    http_response_code($exception->getMessage() === 'Page group tidak ditemukan.' ? 404 : 400);
    $dbError = $exception->getMessage();
} catch (Throwable $exception) {
    $dbError = 'Activity database belum bisa diakses: ' . $exception->getMessage();
}

$overviewQuery = http_build_query(['traffic' => $traffic, 'period' => $preset, 'start' => $startDate, 'end' => $endDate]);
$baseQuery = ['traffic' => $traffic, 'per_page' => panel_page_size(), 'period' => $preset, 'start' => $startDate, 'end' => $endDate];
if ($showsDescription && $search !== '') {
    $baseQuery['search'] = $search;
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title><?= page_event_detail_esc($detail['label']) ?> Events - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>

    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">

<div class="page iu-layout">
    <?php include VIEW_PATH . '/layouts/sidebar.php'; ?>
    <div class="page-wrapper iu-page">
        <?php panel_topbar('BRIX Analytics / Page Events', (string) $detail['label'],
            '<a class="iu-btn" href="/page-events?' . page_event_detail_esc($overviewQuery) . '">Back to overview</a>'); ?>
        <main class="page-body iu-page-body">
            <?php require VIEW_PATH . '/analytics/traffic-filter.php'; ?>
            <div class="iu-muted">Performa diurutkan per URL halaman, termasuk product detail <code>/{id}</code>.</div>
            <div class="container-xl">
                <?php if ($dbError !== ''): ?><div class="alert alert-danger"><?= page_event_detail_esc($dbError) ?></div><?php endif; ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                        <div><h3 class="card-title mb-1"><?= page_event_detail_esc($detail['label']) ?> Pages</h3><div class="text-secondary small">Analytics per listing dan product detail URL.</div></div>
                        <div class="text-secondary small"><?= page_event_detail_esc($startDate) ?> – <?= page_event_detail_esc($endDate) ?> · WIB</div>
                    </div>
                    <div class="card-body border-bottom py-3">
                        <form method="get" class="row g-2 align-items-end">
                            <input type="hidden" name="traffic" value="<?= $traffic ?>">
                            <input type="hidden" name="sort_by" value="<?= page_event_detail_esc($sortBy) ?>">
                            <input type="hidden" name="sort_dir" value="<?= page_event_detail_esc($sortDirection) ?>">
                            <?php if ($showsDescription): ?>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label" for="detail-search">Description</label>
                                    <input class="iu-input form-control" type="search" name="search" id="detail-search" maxlength="120" value="<?= page_event_detail_esc($search) ?>" placeholder="Search product name">
                                </div>
                            <?php endif; ?>
                            <div class="col-sm-6 col-md-3 col-lg-2">
                                <label class="form-label">Period</label>
                                <select class="form-select" name="period" id="detail-period">
                                    <option value="today" <?= $preset === 'today' ? 'selected' : '' ?>>Today</option>
                                    <option value="7d" <?= $preset === '7d' ? 'selected' : '' ?>>Last 7 days</option>
                                    <option value="30d" <?= $preset === '30d' ? 'selected' : '' ?>>Last 30 days</option>
                                    <option value="custom" <?= $preset === 'custom' ? 'selected' : '' ?>>Custom</option>
                                </select>
                            </div>
                            <div class="col-sm-6 col-md-3 col-lg-2 <?= $preset === 'custom' ? '' : 'd-none' ?>" data-detail-custom-date>
                                <label class="form-label">Start date</label>
                                <input class="iu-input form-control" type="date" name="start" id="detail-start" value="<?= page_event_detail_esc($startDate) ?>">
                            </div>
                            <div class="col-sm-6 col-md-3 col-lg-2 <?= $preset === 'custom' ? '' : 'd-none' ?>" data-detail-custom-date>
                                <label class="form-label">End date</label>
                                <input class="iu-input form-control" type="date" name="end" id="detail-end" value="<?= page_event_detail_esc($endDate) ?>">
                            </div>
                            <div class="col-auto"><button type="submit" class="iu-btn iu-primary btn btn-primary">Apply filters</button></div>
                        </form>
                    </div>
                    <div class="table-responsive">
                        <table class="iu-table table table-vcenter card-table">
                            <thead><tr>
                                <th><span class="d-inline-flex align-items-center gap-1">Page <?= page_event_detail_sort_menu('page', 'Ascending', 'asc', 'Descending', 'desc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <?php if ($showsDescription): ?><th>Description</th><?php endif; ?>
                                <th class="text-end"><span class="d-inline-flex align-items-center gap-1"><?= page_event_detail_info('Visitors', 'Jumlah user atau session unik yang membuka URL ini.') ?> <?= page_event_detail_sort_menu('visitors', 'Highest to lowest', 'desc', 'Lowest to highest', 'asc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <th class="text-end"><span class="d-inline-flex align-items-center gap-1"><?= page_event_detail_info('Views', 'Total URL dibuka, termasuk kunjungan berulang dari visitor yang sama.') ?> <?= page_event_detail_sort_menu('views', 'Highest to lowest', 'desc', 'Lowest to highest', 'asc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <th class="text-end"><span class="d-inline-flex align-items-center gap-1"><?= page_event_detail_info('Clicks', 'Total klik pada link, tombol, dan kontrol yang dilacak di URL ini.') ?> <?= page_event_detail_sort_menu('clicks', 'Highest to lowest', 'desc', 'Lowest to highest', 'asc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <th class="text-end"><span class="d-inline-flex align-items-center gap-1"><?= page_event_detail_info('Events', 'Total seluruh page view, click, form submit, dan event lain di URL ini.') ?> <?= page_event_detail_sort_menu('events', 'Highest to lowest', 'desc', 'Lowest to highest', 'asc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <th><span class="d-inline-flex align-items-center gap-1"><?= page_event_detail_info('Last activity', 'Waktu event terbaru yang tercatat pada URL ini dalam zona WIB.') ?> <?= page_event_detail_sort_menu('activity', 'Newest to oldest', 'desc', 'Oldest to newest', 'asc', $baseQuery, $sortBy, $sortDirection) ?></span></th>
                                <th class="text-center">Detail</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($detail['pages'] as $page): ?>
                                <?php
                                    $detailPath = (string) $page['page_path'];
                                    $detailRoute = '/page-events/' . $pageEventGroup . '/activity';
                                    if (preg_match('#^/' . preg_quote($pageEventGroup, '#') . '/(\d+)$#', $detailPath, $productMatch)) {
                                        $detailRoute = '/page-events/' . $pageEventGroup . '/' . $productMatch[1];
                                    }
                                ?>
                                <tr>
                                    <td><code><?= page_event_detail_esc($page['page_path']) ?></code></td>
                                    <?php if ($showsDescription): ?><td><?= page_event_detail_esc($page['description'] ?? '') ?></td><?php endif; ?>
                                    <td class="text-end"><?= number_format((int) $page['unique_visitors']) ?></td>
                                    <td class="text-end"><?= number_format((int) $page['page_views']) ?></td>
                                    <td class="text-end"><?= number_format((int) $page['clicks']) ?></td>
                                    <td class="text-end fw-medium"><?= number_format((int) $page['total_events']) ?></td>
                                    <td class="text-nowrap"><?= page_event_detail_esc($page['last_activity']) ?></td>
                                    <td class="text-center">
                                        <a class="iu-btn btn btn-icon btn-outline-secondary position-relative" style="z-index:2" href="<?= page_event_detail_esc($detailRoute) ?>?<?= page_event_detail_esc(http_build_query(array_merge($baseQuery, ['sort_by' => $sortBy, 'sort_dir' => $sortDirection]))) ?>" title="View event details" aria-label="View event details">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M2 12s3 -7 10 -7s10 7 10 7s-3 7 -10 7s-10 -7 -10 -7"/><path d="M12 12m-3 0a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/></svg>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$detail['pages']): ?><tr><td colspan="<?= $showsDescription ? 8 : 7 ?>" class="text-secondary">No page activity recorded in this period.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer"><?= panel_pager((int) $detail['total_rows'], (int) $detail['page']) ?></div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
(function () {
    const period = document.getElementById('detail-period');
    const start = document.getElementById('detail-start');
    const end = document.getElementById('detail-end');
    const fields = document.querySelectorAll('[data-detail-custom-date]');
    function toggleCustomDates() {
        fields.forEach(function (field) { field.classList.toggle('d-none', period.value !== 'custom'); });
    }
    period && period.addEventListener('change', toggleCustomDates);
    [start, end].forEach(function (input) {
        input && input.addEventListener('change', function () { period.value = 'custom'; });
    });
    toggleCustomDates();
})();
</script>

</body>
</html>
