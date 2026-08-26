<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/models/UserActivity.php';

bootstrap_page();
if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function page_events_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function page_events_info(string $label, string $description): string
{
    return '<span class="d-inline-flex align-items-center gap-1">' . page_events_esc($label)
        . '<span class="text-secondary" role="button" tabindex="0" data-bs-toggle="tooltip" data-bs-placement="top" title="' . page_events_esc($description) . '">'
        . '<span class="d-inline-flex align-items-center justify-content-center border rounded-circle" style="width:1.1rem;height:1.1rem;font-size:.7rem;line-height:1">?</span></span></span>';
}

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$preset = trim((string) ($_GET['period'] ?? '7d'));
$allowedPresets = ['today', '7d', '30d', 'custom'];
if (!in_array($preset, $allowedPresets, true)) {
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

$pages = [];
$dbError = '';
try {
    $pages = user_activity_page_event_breakdown($startDate, $endDate);
} catch (Throwable $exception) {
    $dbError = $exception->getMessage();
}

?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title>Page Events - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-vendors.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"/>
    <link href="/preview/css/demo.css" rel="stylesheet"/>
    <link href="/assets/css/dashboard.css" rel="stylesheet"/>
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
                        <h1 class="page-title">Page Events</h1>
                        <div class="text-secondary mt-1">Event breakdown untuk halaman utama BRIX Shop.</div>
                    </div>
                    <div class="col-auto ms-auto"><a href="/user-activity" class="btn btn-outline-secondary">View raw activity</a></div>
                </div>
            </div>
        </div>
        <main class="page-body">
            <div class="container-xl">
                <?php if ($dbError !== ''): ?><div class="alert alert-danger"><?= page_events_esc($dbError) ?></div><?php endif; ?>

                <div class="card mb-3">
                    <div class="card-body">
                        <form method="get" class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label">Period</label>
                                <select class="form-select" name="period" id="page-events-period">
                                    <option value="today" <?= $preset === 'today' ? 'selected' : '' ?>>Today</option>
                                    <option value="7d" <?= $preset === '7d' ? 'selected' : '' ?>>Last 7 days</option>
                                    <option value="30d" <?= $preset === '30d' ? 'selected' : '' ?>>Last 30 days</option>
                                    <option value="custom" <?= $preset === 'custom' ? 'selected' : '' ?>>Custom</option>
                                </select>
                            </div>
                            <div class="col-md-3 <?= $preset === 'custom' ? '' : 'd-none' ?>" data-custom-date><label class="form-label">Start date</label><input class="form-control" type="date" name="start" value="<?= page_events_esc($startDate) ?>"></div>
                            <div class="col-md-3 <?= $preset === 'custom' ? '' : 'd-none' ?>" data-custom-date><label class="form-label">End date</label><input class="form-control" type="date" name="end" value="<?= page_events_esc($endDate) ?>"></div>
                            <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Apply period</button></div>
                        </form>
                    </div>
                </div>

                <?php if ($pages): ?>
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Page overview</h3></div>
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table">
                                <thead><tr><th>Page</th><th class="text-end"><?= page_events_info('Visitors', 'Jumlah user atau session unik yang membuka halaman.') ?></th><th class="text-end"><?= page_events_info('Views', 'Total halaman dibuka, termasuk kunjungan berulang dari visitor yang sama.') ?></th><th class="text-end"><?= page_events_info('Clicks', 'Total klik pada link, tombol, dan kontrol yang dilacak.') ?></th><th class="text-end"><?= page_events_info('Events', 'Total seluruh page view, click, form submit, dan event lain.') ?></th><th class="text-center">Detail</th></tr></thead>
                                <tbody>
                                <?php foreach ($pages as $page): $stats = $page['summary']; ?>
                                    <tr>
                                        <td><div class="fw-medium"><?= page_events_esc($page['label']) ?></div><div class="text-secondary small"><code><?= page_events_esc(implode(', ', $page['paths'])) ?></code></div></td>
                                        <td class="text-end"><?= number_format((int) ($stats['unique_visitors'] ?? 0)) ?></td>
                                        <td class="text-end"><?= number_format((int) ($stats['page_views'] ?? 0)) ?></td>
                                        <td class="text-end"><?= number_format((int) ($stats['clicks'] ?? 0)) ?></td>
                                        <td class="text-end fw-medium"><?= number_format((int) ($stats['total_events'] ?? 0)) ?></td>
                                        <td class="text-center">
                                            <a class="btn btn-icon btn-outline-secondary" href="/page-events/<?= page_events_esc($page['key']) ?>?<?= page_events_esc(http_build_query(['period' => $preset, 'start' => $startDate, 'end' => $endDate])) ?>" title="View <?= page_events_esc($page['label']) ?> detail" aria-label="View <?= page_events_esc($page['label']) ?> detail">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M2 12s3 -7 10 -7s10 7 10 7s-3 7 -10 7s-10 -7 -10 -7"/><path d="M12 12m-3 0a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/></svg>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="/assets/dist/js/tabler.js"></script>
<script>
(function () {
    const period = document.getElementById('page-events-period');
    const fields = document.querySelectorAll('[data-custom-date]');
    function toggleCustomDates() {
        fields.forEach(function (field) { field.classList.toggle('d-none', period.value !== 'custom'); });
    }
    period && period.addEventListener('change', toggleCustomDates);
    toggleCustomDates();
})();
</script>
<script src="/assets/js/idle-timeout.js" defer></script>
</body>
</html>
