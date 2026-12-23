<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/configs/database.php';
require_once BASE_PATH . '/application/models/master-article/MasterArticleView.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function master_article_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function master_article_category_label(string $category): string
{
    return match ($category) {
        'street-series' => 'Street Series',
        'competition-series' => 'Competition Series',
        'event' => 'Event',
        default => $category !== '' ? ucwords(str_replace('-', ' ', $category)) : '-',
    };
}

function master_article_status_badge($value): string
{
    $active = in_array((string) $value, ['1', 'Y', 'T', 'true', 'TRUE'], true);

    return $active
        ? '<span class="badge bg-success-lt text-success">Active</span>'
        : '<span class="badge bg-secondary-lt text-secondary">Inactive</span>';
}

function master_article_status_control(string $code, $value, string $csrfToken): string
{
    $active = in_array((string) $value, ['1', 'Y', 'T', 'true', 'TRUE'], true);
    $badge = master_article_status_badge($value);

    return '<div class="d-flex align-items-center gap-2" data-article-status-control>'
        . '<span data-article-status-badge>' . $badge . '</span>'
        . '<label class="form-check form-switch m-0" title="Toggle article status">'
        . '<input class="form-check-input" type="checkbox" role="switch"'
        . ($active ? ' checked' : '')
        . ' aria-label="Toggle status for ' . master_article_esc($code) . '"'
        . ' data-article-status-toggle'
        . ' data-article-code="' . master_article_esc($code) . '"'
        . ' data-csrf-token="' . master_article_esc($csrfToken) . '">'
        . '</label>'
        . '</div>';
}

$search = trim((string) ($_GET['search'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = panel_page_size();
$dbError = '';
$results = [];
$totalRows = 0;

$csrfToken = csrf_token();

$view = new MasterArticleView(get_database_config('lp'));
$countResult = $view->countArticles($search);
if (!empty($countResult['status'])) {
    $totalRows = (int) ($countResult['data'] ?? 0);
    $page = min($page, max(1, (int) ceil($totalRows / $limit)));
}
$rowsResult = $view->getArticles($search, ($page - 1) * $limit, $limit);

if (empty($rowsResult['status'])) {
    $dbError = (string) ($rowsResult['message'] ?? 'Gagal memuat data article.');
} else {
    $results = is_array($rowsResult['data'] ?? null) ? $rowsResult['data'] : [];
}

if (empty($countResult['status'])) {
    $dbError = $dbError !== '' ? $dbError : (string) ($countResult['message'] ?? 'Gagal menghitung data article.');
}

$tableColumns = [
    ['label' => 'Code'],
    ['label' => 'Article'],
    ['label' => 'Slug'],
    ['label' => 'Category'],
    ['label' => 'Date'],
    ['label' => 'Views'],
    ['label' => 'Status'],
    ['label' => 'Action', 'class' => 'w-1 text-end'],
];

$tableRows = [];
foreach ($results as $row) {
    $articleCode = (string) ($row['msa_code'] ?? '');
    $actionsHtml = '<div class="btn-list flex-nowrap justify-content-end">'
        . '<button type="button" class="iu-btn iu-small iu-ghost btn-icon" data-iu-icon="view" aria-label="Live Preview" aria-haspopup="dialog" data-article-preview="' . master_article_esc($articleCode) . '">Live Preview</button>'
        . '<a class="iu-btn iu-small btn btn-sm btn-outline-secondary" href="/master-article/update?code=' . urlencode((string) ($row['msa_code'] ?? '')) . '">Edit</a>'
        . '</div>';
    $tableRows[] = [
        'cells' => [
            ['html' => '<code>' . master_article_esc($row['msa_code'] ?? '') . '</code>'],
            ['text' => $row['msa_title'] ?? '-'],
            ['text' => $row['msa_slug'] ?? '-'],
            ['html' => master_article_esc(master_article_category_label((string) ($row['msa_category'] ?? '')))],
            ['html' => master_article_esc((string) ($row['msa_date'] ?? '-'))],
            ['html' => master_article_esc((string) ($row['msa_views'] ?? '0'))],
            ['html' => master_article_status_control($articleCode, $row['msa_flag'] ?? null, $csrfToken)],
            ['html' => $actionsHtml, 'class' => 'text-end w-1'],
        ],
    ];
}

ob_start();
?>
<form method="GET" action="" class="data-hub-search-form">
    <div class="input-group input-group-flat" style="min-width: 360px;">
        <span class="input-group-text">
            <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0" />
                <path d="M21 21l-6 -6" />
            </svg>
        </span>
        <input type="search" class="iu-input form-control" name="search" placeholder="Search code, title, or slug..." value="<?= master_article_esc($search) ?>">
    </div>
    <button type="submit" class="iu-btn iu-primary btn btn-primary">Search</button>
    <?php if ($search !== ''): ?>
        <a href="/master-article" class="iu-btn btn btn-outline-secondary">Reset</a>
    <?php endif; ?>
</form>
<?php
$tableFiltersHtml = (string) ob_get_clean();

ob_start();
?>
<a href="/master-article/create" class="iu-btn iu-primary btn btn-primary">
    <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M12 5l0 14" />
        <path d="M5 12l14 0" />
    </svg>
    New Article
</a>
<?php
$pageActionsHtml = (string) ob_get_clean();

$tableFooterHtml = panel_pager($totalRows, $page);

$tableId = 'master-article-table';
$pageTitle = 'Master Article';
$tableTitle = '';
$tableEmptyMessage = 'No articles found.';
$tableMobile = true;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>Master Article - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>

    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">

    <div class="page iu-layout">
        <?php include VIEW_PATH . '/layouts/sidebar.php'; ?>
        <div class="page-wrapper iu-page">
            <?php panel_topbar('BRIX Writer', $pageTitle, $pageActionsHtml); ?>
            <main class="page-body iu-page-body">
                <div class="container-xl">
                    <?php if ($dbError !== ''): ?>
                        <div class="alert alert-danger"><?= master_article_esc($dbError) ?></div>
                    <?php endif; ?>

                    <div class="row row-cards">
                        <div class="col-12">
                            <?php include VIEW_PATH . '/components/data-hub-table.php'; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

<script src="/assets/js/master-article/status.js?v=<?= (int) filemtime(BASE_PATH . '/assets/js/master-article/status.js') ?>" defer></script>
<?php require VIEW_PATH . '/writer/article-preview/dialog.php'; ?>
</body>
</html>
