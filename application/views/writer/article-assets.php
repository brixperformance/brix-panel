<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/configs/article_media.php';
require_once BASE_PATH . '/application/configs/database.php';

bootstrap_page(null, false);
if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

$requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$isLocalArticleAssets = $requestHost !== '' && (str_starts_with($requestHost, 'localhost') || str_starts_with($requestHost, '127.0.0.1'));

function article_assets_esc(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function article_assets_size(int $bytes): string
{
    if ($bytes < 1024) return number_format($bytes) . ' B';
    if ($bytes < 1048576) return number_format($bytes / 1024, 1) . ' KB';
    return number_format($bytes / 1048576, 1) . ' MB';
}

function article_assets_root(): array
{
    $configured = (string) (get_article_media_config()['root'] ?? '');
    $candidates = array_filter([
        $configured,
        dirname(BASE_PATH) . '/brix-prd/assets/images/photos/articles',
        BASE_PATH . '/uploads/photos/articles',
    ]);

    foreach ($candidates as $candidate) {
        $real = realpath($candidate);
        if ($real !== false && is_dir($real) && is_readable($real)) {
            return ['path' => $real, 'configured' => $configured, 'fallback' => $real !== realpath($configured)];
        }
    }

    return ['path' => '', 'configured' => $configured, 'fallback' => false];
}

function article_assets_thumbnail_url(string $directory, string $filename): string
{
    return '/article-assets/thumbnail?' . http_build_query(['ordinal' => (int) $directory, 'file' => $filename, 'v' => 3]);
}

function article_assets_files(string $root, string $directory, bool $withDimensions = false): array
{
    $folder = realpath($root . DIRECTORY_SEPARATOR . $directory);
    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if ($folder === false || !is_dir($folder) || !str_starts_with($folder . DIRECTORY_SEPARATOR, $rootPrefix)) {
        return [];
    }

    $allowed = array_map('strtolower', (array) (get_article_media_config()['allowed_extensions'] ?? []));
    $files = [];
    foreach (new DirectoryIterator($folder) as $entry) {
        if (!$entry->isFile() || !in_array(strtolower($entry->getExtension()), $allowed, true)) continue;
        $dimensions = $withDimensions ? @getimagesize($entry->getPathname()) : false;
        $variantName = pathinfo($entry->getFilename(), PATHINFO_FILENAME) . '.webp';
        $baseUrl = rtrim((string) (get_article_media_config()['base_url'] ?? ''), '/');
        $thumbPath = $folder . DIRECTORY_SEPARATOR . 'thumb' . DIRECTORY_SEPARATOR . $variantName;
        $mediumPath = $folder . DIRECTORY_SEPARATOR . 'medium' . DIRECTORY_SEPARATOR . $variantName;
        $version = (string) $entry->getMTime();
        $files[] = [
            'name' => $entry->getFilename(),
            'size' => $entry->getSize(),
            'modified' => $entry->getMTime(),
            'width' => is_array($dimensions) ? (int) ($dimensions[0] ?? 0) : 0,
            'height' => is_array($dimensions) ? (int) ($dimensions[1] ?? 0) : 0,
            'mime' => is_array($dimensions) ? (string) ($dimensions['mime'] ?? '') : '',
            'url' => article_media_public_url((int) $directory, $entry->getFilename()) . '?v=' . $version,
            'thumbnail_url' => is_file($thumbPath) ? $baseUrl . '/' . $directory . '/thumb/' . rawurlencode($variantName) . '?v=' . $version : article_assets_thumbnail_url($directory, $entry->getFilename()),
            'medium_url' => is_file($mediumPath) ? $baseUrl . '/' . $directory . '/medium/' . rawurlencode($variantName) . '?v=' . $version : article_media_public_url((int) $directory, $entry->getFilename()) . '?v=' . $version,
        ];
    }
    usort($files, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    return $files;
}

function article_assets_remote_index(): array
{
    $command = "ssh -o BatchMode=yes -o ConnectTimeout=5 brix@72.61.215.175 'find /var/www/brix-asset/images/photos/articles -mindepth 1 -maxdepth 2 -printf \"%y\\t%P\\t%s\\t%T@\\n\"' 2>/dev/null";
    $output = shell_exec($command);
    if (!is_string($output) || trim($output) === '') return [];

    $folders = [];
    $baseUrl = rtrim((string) (get_article_media_config()['base_url'] ?? ''), '/');
    $allowed = array_map('strtolower', (array) (get_article_media_config()['allowed_extensions'] ?? []));
    foreach (preg_split('/\R/', trim($output)) as $line) {
        $parts = explode("\t", $line);
        if (count($parts) < 4) continue;
        [$kind, $relative, $size, $modified] = $parts;
        $segments = explode('/', $relative);
        $ordinal = $segments[0] ?? '';
        if (!preg_match('/^\d+$/', $ordinal)) continue;
        $directory = article_media_directory_name((int) $ordinal);
        $folders[$directory] ??= ['modified' => (int) $modified, 'files' => []];
        $folders[$directory]['modified'] = max($folders[$directory]['modified'], (int) $modified);
        if ($kind !== 'f' || count($segments) !== 2) continue;
        $filename = basename($segments[1]);
        if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), $allowed, true)) continue;
        $version = (int) $modified;
        $url = $baseUrl . '/' . $directory . '/' . rawurlencode($filename) . '?v=' . $version;
        $variant = rawurlencode(pathinfo($filename, PATHINFO_FILENAME) . '.webp');
        $folders[$directory]['files'][] = [
            'name' => $filename, 'size' => (int) $size, 'modified' => (int) $modified,
            'width' => 0, 'height' => 0, 'mime' => '', 'url' => $url,
            'thumbnail_url' => $baseUrl . '/' . $directory . '/thumb/' . $variant . '?v=' . $version,
            'medium_url' => $baseUrl . '/' . $directory . '/medium/' . $variant . '?v=' . $version,
        ];
    }
    foreach ($folders as &$folder) usort($folder['files'], static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    unset($folder);
    return $folders;
}

$media = article_assets_root();
$remoteAssetIndex = $isLocalArticleAssets ? article_assets_remote_index() : [];
$mediaRoot = $isLocalArticleAssets ? '' : $media['path'];
$selectedOrdinal = trim((string) ($_GET['ordinal'] ?? ''));
$selectedDirectory = preg_match('/^\d{1,6}$/', $selectedOrdinal) ? article_media_directory_name((int) $selectedOrdinal) : '';
$search = trim((string) ($_GET['q'] ?? ''));
$articles = [];
$dbError = '';

try {
    $stmt = get_lp_pdo()->query('SELECT mah_id, mah_slug, mah_title_en, mah_title_id, mah_legacy_ordinal, mah_image, mah_status FROM ms_article_head ORDER BY mah_legacy_ordinal DESC, mah_id DESC');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $article) {
        $ordinal = (int) ($article['mah_legacy_ordinal'] ?? 0);
        if ($ordinal <= 0) continue;
        $directory = article_media_directory_name($ordinal);
        $article['directory'] = $directory;
        $article['files'] = $isLocalArticleAssets ? ($remoteAssetIndex[$directory]['files'] ?? []) : ($mediaRoot !== '' ? article_assets_files($mediaRoot, $directory, $selectedDirectory === $directory) : []);
        $article['total_size'] = array_sum(array_column($article['files'], 'size'));
        $article['folder_modified'] = $article['files'] ? max(array_column($article['files'], 'modified')) : 0;
        $article['preview_url'] = (string) ($article['mah_image'] ?? '') !== ''
            ? article_assets_thumbnail_url($directory, (string) $article['mah_image'])
            : ($article['files'][0]['thumbnail_url'] ?? '');
        $articles[$directory] = $article;
    }
} catch (Throwable $exception) {
    $dbError = 'Article database could not be loaded.';
}

if ($isLocalArticleAssets) {
    foreach ($remoteAssetIndex as $directory => $remoteFolder) {
        if (isset($articles[$directory])) continue;
        $files = $remoteFolder['files'];
        $articles[$directory] = [
            'mah_id' => '', 'mah_slug' => '', 'mah_title_en' => 'Unlinked asset folder', 'mah_title_id' => '',
            'mah_legacy_ordinal' => (int) $directory, 'mah_image' => '', 'mah_status' => 'N',
            'directory' => $directory, 'files' => $files, 'total_size' => array_sum(array_column($files, 'size')),
            'folder_modified' => $files ? max(array_column($files, 'modified')) : $remoteFolder['modified'],
            'preview_url' => $files[0]['thumbnail_url'] ?? '',
        ];
    }
} elseif ($mediaRoot !== '') {
    foreach (new DirectoryIterator($mediaRoot) as $entry) {
        if (!$entry->isDir() || $entry->isDot() || !preg_match('/^\d+$/', $entry->getFilename())) continue;
        $directory = article_media_directory_name((int) $entry->getFilename());
        if (isset($articles[$directory])) continue;
        $files = article_assets_files($mediaRoot, $directory, $selectedDirectory === $directory);
        $articles[$directory] = [
            'mah_id' => '', 'mah_slug' => '', 'mah_title_en' => 'Unlinked asset folder', 'mah_title_id' => '',
            'mah_legacy_ordinal' => (int) $directory, 'mah_image' => '', 'mah_status' => 'N',
            'directory' => $directory, 'files' => $files, 'total_size' => array_sum(array_column($files, 'size')),
            'folder_modified' => $files ? max(array_column($files, 'modified')) : $entry->getMTime(),
            'preview_url' => $files[0]['thumbnail_url'] ?? '',
        ];
    }
}

uksort($articles, static fn(string $a, string $b): int => (int) $b <=> (int) $a);
if ($search !== '') {
    $articles = array_filter($articles, static function (array $article) use ($search): bool {
        return stripos(implode(' ', [$article['mah_id'], $article['mah_title_en'], $article['mah_slug'], $article['directory']]), $search) !== false;
    });
}

$selectedArticle = $selectedDirectory !== '' ? ($articles[$selectedDirectory] ?? null) : null;
$selectedFiles = is_array($selectedArticle) ? $selectedArticle['files'] : [];
$totalFiles = array_sum(array_map(static fn(array $article): int => count($article['files']), $articles));
$totalSize = array_sum(array_column($articles, 'total_size'));
$folderCount = count($articles);
$folderLimit = panel_page_size();
$folderPage = max(1, min((int) ($_GET['page'] ?? 1), (int) ceil($folderCount / $folderLimit)));
$folderSort = in_array($_GET['sort'] ?? '', ['article', 'modified'], true) ? $_GET['sort'] : 'ordinal';
$folderDirection = ($_GET['direction'] ?? '') === 'asc' ? 'asc' : 'desc';
uasort($articles, static function (array $left, array $right) use ($folderSort, $folderDirection): int {
    $delta = match ($folderSort) {
        'article' => strnatcasecmp((string) $left['mah_title_en'], (string) $right['mah_title_en']),
        'modified' => $left['folder_modified'] <=> $right['folder_modified'],
        default => (int) $left['directory'] <=> (int) $right['directory'],
    };
    return $folderDirection === 'asc' ? $delta : -$delta;
});
$folderRows = array_slice($articles, ($folderPage - 1) * $folderLimit, $folderLimit, true);
$nextOrdinal = $articles ? max(array_map('intval', array_keys($articles))) + 1 : 1;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title>Article Assets - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>

<link href="/assets/css/article-assets.css?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/article-assets.css') ?>" rel="stylesheet"/>
    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">

<div class="page iu-layout">
    <?php include VIEW_PATH . '/layouts/sidebar.php'; ?>
    <div class="page-wrapper iu-page">
        <?php panel_topbar(
            'BRIX Writer',
            $selectedArticle ? 'Article Asset Detail' : 'Article Assets',
            '<button class="iu-btn iu-primary" type="button" data-panel-toggle="modal" data-panel-target="#article-assets-upload-modal">'
                . ($selectedArticle ? 'Upload assets' : 'New asset folder') . '</button>',
            $selectedArticle ? '<a href="/article-assets" class="iu-btn">Back to articles</a>' : ''
        ); ?>
        <main class="page-body iu-page-body">
            <div class="iu-muted"><?= $selectedArticle ? 'Asset files stored for article ordinal ' . article_assets_esc($selectedDirectory) . '.' : 'Browse article media grouped by ordinal folder.' ?></div>
            <div class="container-xl">
                <?php if (($isLocalArticleAssets && $remoteAssetIndex === []) || (!$isLocalArticleAssets && $mediaRoot === '')): ?><div class="alert alert-danger"><?= $isLocalArticleAssets ? 'VPS article asset storage could not be reached through SSH.' : 'Article media directory is unavailable or unreadable. Check ARTICLE_MEDIA_ROOT.' ?></div><?php endif; ?>
                <?php if ($dbError !== ''): ?><div class="alert alert-warning"><?= article_assets_esc($dbError) ?></div><?php endif; ?>
                <?php if (!$isLocalArticleAssets && !empty($media['fallback'])): ?><div class="alert alert-info">Using the local development article asset directory.</div><?php endif; ?>
                <?php if (!empty($_GET['asset_saved'])): ?><div class="alert alert-success">Asset renamed to <strong><?= article_assets_esc($_GET['asset_saved']) ?></strong>.</div><?php endif; ?>
                <?php if (!empty($_GET['asset_replaced'])): ?><div class="alert alert-success">Image <strong><?= article_assets_esc($_GET['asset_replaced']) ?></strong> was replaced together with its medium and thumbnail versions.</div><?php endif; ?>
                <?php if (!empty($_GET['asset_error'])): ?><div class="alert alert-danger"><?= article_assets_esc($_GET['asset_error']) ?></div><?php endif; ?>
                <?php if (!empty($_GET['asset_warning'])): ?><div class="alert alert-warning"><?= article_assets_esc($_GET['asset_warning']) ?></div><?php endif; ?>

                <?php if (!$selectedArticle): ?>
                    <div class="row row-cards mb-3">
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="text-secondary">Article folders</div><div class="h1 mb-0"><?= number_format(count($articles)) ?></div></div></div></div>
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="text-secondary">Media files</div><div class="h1 mb-0"><?= number_format($totalFiles) ?></div></div></div></div>
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="text-secondary">Storage used</div><div class="h1 mb-0"><?= article_assets_esc(article_assets_size((int) $totalSize)) ?></div></div></div></div>
                    </div>
                    <div class="card mb-3"><div class="card-body"><form method="get" class="row g-2"><div class="col"><input type="search" class="iu-input form-control" name="q" value="<?= article_assets_esc($search) ?>" placeholder="Search ordinal, code, title, or slug..."></div><div class="col-auto"><button class="iu-btn iu-primary btn btn-primary" type="submit">Search</button></div><?php if ($search !== ''): ?><div class="col-auto"><a class="iu-btn btn btn-outline-secondary" href="/article-assets">Reset</a></div><?php endif; ?></form></div></div>
                    <div class="card article-assets-drive-list">
                        <div class="table-responsive">
                            <table class="iu-table table table-vcenter card-table" data-asset-folder-table>
                                <thead><tr><th aria-sort="descending"><button class="article-assets-sort is-active" type="button" data-table-sort="ordinal" aria-label="Sort by VPS name">Nama di VPS <span class="article-assets-sort-icon" data-direction="desc" aria-hidden="true"></span></button></th><th aria-sort="none"><button class="article-assets-sort" type="button" data-table-sort="article" aria-label="Sort by article name">Nama article <span class="article-assets-sort-icon" aria-hidden="true"></span></button></th><th class="text-nowrap" aria-sort="none"><button class="article-assets-sort" type="button" data-table-sort="modified" aria-label="Sort by last modified">Last modified <span class="article-assets-sort-icon" aria-hidden="true"></span></button></th></tr></thead>
                                <tbody data-asset-folder-rows>
                        <?php foreach ($folderRows as $article): ?>
                            <tr class="article-assets-drive-row" data-href="/article-assets?ordinal=<?= urlencode((string) $article['directory']) ?>" tabindex="0">
                                <td><div class="d-flex align-items-center gap-3"><span class="article-assets-folder-icon" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 6a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/></svg></span><a class="fw-semibold text-reset text-decoration-none" href="/article-assets?ordinal=<?= urlencode((string) $article['directory']) ?>"><?= article_assets_esc($article['directory']) ?></a></div></td>
                                <td><?= article_assets_esc($article['mah_id'] ? $article['mah_title_en'] : 'Belum terhubung ke article') ?></td>
                                <td class="text-secondary text-nowrap"><?= $article['folder_modified'] > 0 ? article_assets_esc(date('d M Y, H:i', (int) $article['folder_modified'])) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$articles): ?><tr><td colspan="3"><div class="empty"><p class="empty-title">No article asset folders found</p><p class="empty-subtitle text-secondary">Try another search or check the media directory.</p></div></td></tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer"><?= panel_pager($folderCount, $folderPage) ?></div>
                    </div>
                <?php else: ?>
                    <div class="card mb-3"><div class="card-body"><div class="row align-items-center g-3"><div class="col"><div class="text-secondary small">Ordinal <?= article_assets_esc($selectedDirectory) ?> · <?= article_assets_esc($selectedArticle['mah_id']) ?></div><h2 class="h3 mb-1"><?= article_assets_esc($selectedArticle['mah_title_en']) ?></h2><div class="text-secondary"><?= number_format(count($selectedFiles)) ?> files · <?= article_assets_esc(article_assets_size((int) $selectedArticle['total_size'])) ?></div></div><?php if ($selectedArticle['mah_slug'] !== ''): ?><div class="col-auto"><a class="iu-btn btn btn-outline-primary" href="https://www.brix-performance.com/articles/<?= rawurlencode((string) $selectedArticle['mah_slug']) ?>" target="_blank" rel="noopener noreferrer">View article</a></div><?php endif; ?></div></div></div>
                    <div class="row row-cards">
                        <?php foreach ($selectedFiles as $assetIndex => $asset): ?>
                            <div class="col-sm-6 col-xl-4">
                                <div class="card h-100 article-asset-card">
                                    <button class="article-asset-card__preview" type="button" data-asset-lightbox="<?= (int) $assetIndex ?>" data-panel-toggle="modal" data-panel-target="#article-asset-lightbox" aria-label="Preview <?= article_assets_esc($asset['name']) ?>"><img src="<?= article_assets_esc($asset['thumbnail_url']) ?>" alt="<?= article_assets_esc($asset['name']) ?>" loading="lazy"></button>
                                    <div class="card-body"><h3 class="card-title text-truncate" title="<?= article_assets_esc($asset['name']) ?>"><?= article_assets_esc($asset['name']) ?></h3><div class="text-secondary small"><?= $asset['width'] > 0 ? number_format($asset['width']) . ' × ' . number_format($asset['height']) . ' px · ' : '' ?><?= article_assets_esc(article_assets_size((int) $asset['size'])) ?></div><div class="text-secondary small mt-1">Updated <?= article_assets_esc(date('d M Y, H:i', (int) $asset['modified'])) ?></div></div>
                                    <div class="card-footer"><button type="button" class="iu-btn iu-primary iu-small btn btn-sm btn-primary w-100" data-asset-detail="<?= (int) $assetIndex ?>" data-panel-toggle="modal" data-panel-target="#article-asset-modal">Detail</button></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$selectedFiles): ?><div class="col-12"><div class="empty"><p class="empty-title">No image assets in this folder</p><p class="empty-subtitle text-secondary">Ordinal <?= article_assets_esc($selectedDirectory) ?> does not contain a supported image file.</p></div></div><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<div class="modal modal-blur fade" id="article-assets-upload-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="post" action="/article-assets/upload" enctype="multipart/form-data" data-asset-upload-form>
            <div class="modal-header"><h2 class="modal-title"><?= $selectedArticle ? 'Upload assets' : 'New asset folder' ?></h2><button type="button" class="btn-close" data-panel-close aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?= article_assets_esc(csrf_token()) ?>">
                <div class="mb-3"><label class="form-label" for="asset-folder-ordinal">Folder ordinal</label><input class="iu-input form-control" id="asset-folder-ordinal" type="number" min="1" max="999999" name="ordinal" value="<?= article_assets_esc($selectedArticle ? $selectedDirectory : $nextOrdinal) ?>" <?= $selectedArticle ? 'readonly' : '' ?> required></div>
                <div><label class="form-label" for="asset-files">Image assets</label><input class="iu-input form-control" id="asset-files" type="file" name="assets[]" accept=".jpg,.jpeg,.png,.webp,.gif,image/*" multiple><div class="form-hint">Optional when creating a folder. Original, medium, and thumbnail versions are generated automatically.</div></div>
                <div class="progress mt-3 d-none" data-upload-progress-wrap><div class="progress-bar" style="width:0" data-upload-progress></div></div>
                <div class="small text-secondary mt-2 d-none" data-upload-status></div>
            </div>
            <div class="modal-footer"><button type="button" class="iu-btn btn btn-link link-secondary" data-panel-close>Cancel</button><button type="submit" class="iu-btn iu-primary btn btn-primary"><?= $selectedArticle ? 'Upload' : 'Create folder' ?></button></div>
        </form>
    </div>
</div>
<?php if ($selectedFiles): ?>
<div class="modal modal-blur fade article-asset-lightbox" id="article-asset-lightbox" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close btn-close-white article-asset-lightbox__close" data-panel-close aria-label="Close"></button>
            <button class="iu-btn btn btn-dark btn-icon article-asset-modal__nav article-asset-modal__nav--prev" type="button" data-lightbox-prev aria-label="Previous asset"><span class="iu-chevron iu-chevron-left" aria-hidden="true"></span></button>
            <img src="" alt="" data-lightbox-image>
            <div class="article-asset-modal__loading" data-lightbox-loading>Loading full resolution…</div>
            <button class="iu-btn btn btn-dark btn-icon article-asset-modal__nav article-asset-modal__nav--next" type="button" data-lightbox-next aria-label="Next asset"><span class="iu-chevron iu-chevron-right" aria-hidden="true"></span></button>
        </div>
    </div>
</div>
<div class="modal modal-blur fade article-asset-modal" id="article-asset-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen" role="document">
        <div class="modal-content">
            <div class="article-asset-modal__topbar">
                <div><span class="text-secondary" data-modal-counter></span><strong class="ms-3" data-modal-name></strong></div>
                <button type="button" class="btn-close btn-close-white" data-panel-close aria-label="Close"></button>
            </div>
            <div class="article-asset-modal__layout">
                <div class="article-asset-modal__viewer">
                    <button class="iu-btn btn btn-dark btn-icon article-asset-modal__nav article-asset-modal__nav--prev" type="button" data-modal-prev aria-label="Previous asset"><span class="iu-chevron iu-chevron-left" aria-hidden="true"></span></button>
                    <img src="" alt="" data-modal-image>
                    <div class="article-asset-modal__loading" data-modal-loading>Loading full resolution…</div>
                    <button class="iu-btn btn btn-dark btn-icon article-asset-modal__nav article-asset-modal__nav--next" type="button" data-modal-next aria-label="Next asset"><span class="iu-chevron iu-chevron-right" aria-hidden="true"></span></button>
                </div>
                <form class="article-asset-modal__metadata" method="post" action="/article-assets/rename">
                    <input type="hidden" name="csrf_token" value="<?= article_assets_esc(csrf_token()) ?>">
                    <input type="hidden" name="ordinal" value="<?= article_assets_esc($selectedDirectory) ?>">
                    <input type="hidden" name="old_name" value="" data-modal-old-name>
                    <div class="mb-4"><div class="page-pretitle">Asset metadata</div><h2 class="h3 mt-1 mb-0" data-modal-title></h2></div>
                    <dl class="article-asset-metadata-list">
                        <div><dt>Ordinal</dt><dd><?= article_assets_esc($selectedDirectory) ?></dd></div>
                        <div><dt><label for="asset-new-name">Filename</label></dt><dd><input class="iu-input form-control" id="asset-new-name" name="new_name" required data-modal-filename></dd></div>
                        <div><dt>File type</dt><dd data-modal-type></dd></div>
                        <div><dt>Dimensions</dt><dd data-modal-dimensions></dd></div>
                        <div><dt>Aspect ratio</dt><dd data-modal-ratio></dd></div>
                        <div><dt>File size</dt><dd data-modal-size></dd></div>
                        <div><dt>Last modified</dt><dd data-modal-modified></dd></div>
                    </dl>
                    <div class="article-asset-replace mb-4">
                        <label class="form-label" for="asset-replacement-image">Change image</label>
                        <input class="iu-input form-control" id="asset-replacement-image" type="file" accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif" data-modal-replacement>
                        <div class="form-hint text-secondary mt-2">The filename stays unchanged so article references remain valid. The original, medium, and thumbnail files will all be replaced.</div>
                        <div class="progress mt-3 d-none" data-replace-progress-wrap><div class="progress-bar" style="width:0" data-replace-progress></div></div>
                        <div class="small text-secondary mt-2 d-none" data-replace-status></div>
                        <button class="iu-btn btn btn-warning w-100 mt-3" type="button" data-modal-replace disabled>Replace image</button>
                    </div>
                    <div class="mt-auto d-grid gap-2">
                        <button class="iu-btn iu-primary btn btn-primary" type="submit">Save filename</button>
                    </div>
                </form>
            </div>
            <div class="article-asset-confirm" data-replace-confirm hidden>
                <button class="article-asset-confirm__backdrop" type="button" data-replace-confirm-cancel aria-label="Cancel image replacement"></button>
                <section class="article-asset-confirm__dialog" role="dialog" aria-modal="true" aria-labelledby="replace-confirm-title" aria-describedby="replace-confirm-description">
                    <div class="article-asset-confirm__icon" aria-hidden="true">!</div>
                    <div class="article-asset-confirm__content">
                        <h2 class="article-asset-confirm__title" id="replace-confirm-title">Replace this image?</h2>
                        <p class="article-asset-confirm__description" id="replace-confirm-description">The existing original, medium, and thumbnail files will be replaced after the new versions are ready.</p>
                        <div class="article-asset-confirm__filename" data-replace-confirm-name></div>
                    </div>
                    <div class="article-asset-confirm__actions">
                        <button class="iu-btn btn btn-outline-secondary" type="button" data-replace-confirm-cancel>Cancel</button>
                        <button class="iu-btn btn btn-warning" type="button" data-replace-confirm-submit>Replace image</button>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
const articleAssets = <?= json_encode(array_values(array_map(static function (array $asset): array {
    return [
        'name' => $asset['name'],
        'url' => $asset['url'],
        'thumbnail' => $asset['thumbnail_url'],
        'medium' => $asset['medium_url'],
        'width' => $asset['width'],
        'height' => $asset['height'],
        'mime' => $asset['mime'],
        'size' => article_assets_size((int) $asset['size']),
        'modified' => date('d M Y, H:i', (int) $asset['modified']),
    ];
}, $selectedFiles)), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

document.querySelectorAll('[data-href]').forEach(function (row) {
    row.addEventListener('click', function (event) {
        if (event.target.closest('a, button')) return;
        window.location.href = row.dataset.href;
    });
    row.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') window.location.href = row.dataset.href;
    });
});

(function () {
    const form = document.querySelector('[data-asset-upload-form]');
    if (!form) return;
    const fileInput = form.querySelector('#asset-files');
    const submit = form.querySelector('[type="submit"]');
    const progressWrap = form.querySelector('[data-upload-progress-wrap]');
    const progress = form.querySelector('[data-upload-progress]');
    const status = form.querySelector('[data-upload-status]');
    const chunkSize = 512 * 1024;

    function resizedImage(file, maxWidth, quality) {
        return new Promise(function (resolve, reject) {
            const source = new Image();
            const objectUrl = URL.createObjectURL(file);
            source.onload = function () {
                const scale = Math.min(1, maxWidth / source.naturalWidth);
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(source.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(source.naturalHeight * scale));
                canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
                URL.revokeObjectURL(objectUrl);
                canvas.toBlob(function (blob) { blob ? resolve(blob) : reject(new Error('Image compression failed.')); }, 'image/webp', quality);
            };
            source.onerror = function () { URL.revokeObjectURL(objectUrl); reject(new Error('Image could not be read.')); };
            source.src = objectUrl;
        });
    }

    async function sendBlob(blob, details, onProgress) {
        const total = Math.max(1, Math.ceil(blob.size / chunkSize));
        for (let index = 0; index < total; index++) {
            const data = new FormData();
            Object.entries(details).forEach(function (entry) { data.append(entry[0], entry[1]); });
            data.append('chunk_index', String(index));
            data.append('chunk_total', String(total));
            data.append('chunk', blob.slice(index * chunkSize, Math.min(blob.size, (index + 1) * chunkSize)), 'chunk.bin');
            const response = await fetch('/article-assets/upload-chunk', {method: 'POST', body: data});
            const result = await response.json().catch(function () { return {ok: false, message: 'Upload server returned an invalid response.'}; });
            if (!response.ok || !result.ok) throw new Error(result.message || 'Upload failed.');
            onProgress(index + 1, total);
        }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (submit.disabled) return;
        status.classList.remove('text-danger');
        const ordinal = form.querySelector('[name="ordinal"]').value;
        const csrf = form.querySelector('[name="csrf_token"]').value;
        const files = Array.from(fileInput.files || []);
        submit.disabled = true;
        progressWrap.classList.remove('d-none');
        status.classList.remove('d-none');
        try {
            if (!files.length) {
                const data = new FormData();
                data.append('csrf_token', csrf); data.append('ordinal', ordinal); data.append('action', 'create');
                const response = await fetch('/article-assets/upload-chunk', {method: 'POST', body: data});
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Folder creation failed.');
            }
            for (let fileIndex = 0; fileIndex < files.length; fileIndex++) {
                const file = files[fileIndex];
                const cleanBase = file.name.replace(/\.[^.]+$/, '').replace(/[^A-Za-z0-9._ -]+/g, '-').replace(/^[. _-]+|[. _-]+$/g, '') || 'asset';
                const extension = (file.name.split('.').pop() || '').toLowerCase();
                const originalName = cleanBase + '.' + extension;
                const variantName = cleanBase + '.webp';
                const uploadId = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
                status.textContent = `Preparing ${file.name} (${fileIndex + 1}/${files.length})…`;
                const medium = await resizedImage(file, 1600, .82);
                const thumb = await resizedImage(file, 480, .72);
                const variants = [
                    {blob: file, variant: 'original', filename: originalName},
                    {blob: medium, variant: 'medium', filename: variantName},
                    {blob: thumb, variant: 'thumb', filename: variantName}
                ];
                for (const item of variants) {
                    status.textContent = `Uploading ${file.name} · ${item.variant}`;
                    await sendBlob(item.blob, {csrf_token: csrf, ordinal: ordinal, upload_id: uploadId, variant: item.variant, filename: item.filename}, function (done, total) {
                        const fileProgress = (fileIndex + done / total) / files.length;
                        progress.style.width = `${Math.round(fileProgress * 100)}%`;
                    });
                }
            }
            status.textContent = 'Upload complete.';
            await IntegroUI.showActionDialog({icon:'success', title:files.length ? 'Upload complete' : 'Folder created'});
            window.location.href = '/article-assets?ordinal=' + encodeURIComponent(ordinal);
        } catch (error) {
            status.textContent = error.message || 'Upload failed.';
            status.classList.remove('text-secondary');
            status.classList.add('text-danger');
            await IntegroUI.showActionDialog({icon:'error', title:'Upload failed', text:status.textContent});
            submit.disabled = false;
        }
    });
})();

(function () {
    const table = document.querySelector('[data-asset-folder-table]');
    if (!table) return;
    const activeKey = <?= json_encode($folderSort) ?>;
    const direction = <?= json_encode($folderDirection) ?>;
    table.querySelectorAll('[data-table-sort]').forEach(button => {
        const active = button.dataset.tableSort === activeKey;
        const icon = button.querySelector('.article-assets-sort-icon');
        button.classList.toggle('is-active', active);
        if (active) icon.dataset.direction = direction;
        else delete icon.dataset.direction;
        button.closest('th').setAttribute('aria-sort', active ? (direction === 'asc' ? 'ascending' : 'descending') : 'none');
        button.onclick = () => {
            const url = new URL(location.href);
            url.searchParams.set('sort', button.dataset.tableSort);
            url.searchParams.set('direction', active && direction === 'asc' ? 'desc' : 'asc');
            url.searchParams.set('page', 1);
            location.assign(url);
        };
    });
})();

(function () {
    if (!articleAssets.length) return;
    let detailIndex = 0;
    let detailSequence = 0;
    let lightboxIndex = 0;
    let lightboxSequence = 0;
    const modal = document.getElementById('article-asset-modal');
    const image = modal.querySelector('[data-modal-image]');
    const loading = modal.querySelector('[data-modal-loading]');
    const lightbox = document.getElementById('article-asset-lightbox');
    const lightboxImage = lightbox.querySelector('[data-lightbox-image]');
    const lightboxLoading = lightbox.querySelector('[data-lightbox-loading]');
    const metadataForm = modal.querySelector('.article-asset-modal__metadata');
    const replaceInput = modal.querySelector('[data-modal-replacement]');
    const replaceButton = modal.querySelector('[data-modal-replace]');
    const replaceProgressWrap = modal.querySelector('[data-replace-progress-wrap]');
    const replaceProgress = modal.querySelector('[data-replace-progress]');
    const replaceStatus = modal.querySelector('[data-replace-status]');
    const replaceConfirm = document.querySelector('[data-replace-confirm]');
    const replaceConfirmName = replaceConfirm.querySelector('[data-replace-confirm-name]');
    const replaceConfirmSubmit = replaceConfirm.querySelector('[data-replace-confirm-submit]');
    const replacementChunkSize = 512 * 1024;
    let replaceConfirmResolve = null;

    function closeReplacementConfirmation(confirmed) {
        if (replaceConfirm.hidden) return;
        replaceConfirm.hidden = true;
        document.removeEventListener('keydown', replacementConfirmationKeydown, true);
        const resolve = replaceConfirmResolve;
        replaceConfirmResolve = null;
        if (resolve) resolve(confirmed);
        replaceButton.focus();
    }

    function replacementConfirmationKeydown(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeReplacementConfirmation(false);
            return;
        }
        if (event.key === 'Tab') {
            const focusable = Array.from(replaceConfirm.querySelectorAll('.article-asset-confirm__dialog button:not([disabled])'));
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    }

    function requestReplacementConfirmation(filename) {
        if (replaceConfirmResolve) return Promise.resolve(false);
        replaceConfirmName.textContent = filename;
        replaceConfirm.hidden = false;
        document.addEventListener('keydown', replacementConfirmationKeydown, true);
        window.requestAnimationFrame(function () { replaceConfirmSubmit.focus(); });
        return new Promise(function (resolve) { replaceConfirmResolve = resolve; });
    }

    replaceConfirm.querySelectorAll('[data-replace-confirm-cancel]').forEach(function (button) {
        button.addEventListener('click', function () { closeReplacementConfirmation(false); });
    });
    replaceConfirmSubmit.addEventListener('click', function () { closeReplacementConfirmation(true); });

    function renderReplacement(file, maxWidth, mime, quality) {
        return new Promise(function (resolve, reject) {
            const source = new Image();
            const objectUrl = URL.createObjectURL(file);
            source.onload = function () {
                const scale = Math.min(1, maxWidth / source.naturalWidth);
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(source.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(source.naturalHeight * scale));
                const context = canvas.getContext('2d');
                if (mime === 'image/jpeg') {
                    context.fillStyle = '#ffffff';
                    context.fillRect(0, 0, canvas.width, canvas.height);
                }
                context.drawImage(source, 0, 0, canvas.width, canvas.height);
                URL.revokeObjectURL(objectUrl);
                canvas.toBlob(function (blob) {
                    blob ? resolve(blob) : reject(new Error('The replacement image could not be processed.'));
                }, mime, quality);
            };
            source.onerror = function () {
                URL.revokeObjectURL(objectUrl);
                reject(new Error('The replacement image could not be read.'));
            };
            source.src = objectUrl;
        });
    }

    function replacementOriginal(file, targetName) {
        const extension = (targetName.split('.').pop() || '').toLowerCase();
        const targetMime = extension === 'jpg' || extension === 'jpeg'
            ? 'image/jpeg'
            : extension === 'png'
                ? 'image/png'
                : extension === 'webp'
                    ? 'image/webp'
                    : extension === 'gif'
                        ? 'image/gif'
                        : '';
        if (!targetMime) return Promise.reject(new Error('This asset format cannot be replaced.'));
        if (targetMime === 'image/gif') {
            return file.type === targetMime
                ? Promise.resolve(file)
                : Promise.reject(new Error('A GIF asset must be replaced with another GIF.'));
        }
        if (file.type === targetMime) return Promise.resolve(file);
        return renderReplacement(file, Number.MAX_SAFE_INTEGER, targetMime, .92);
    }

    async function sendReplacementBlob(blob, details, onProgress) {
        const total = Math.max(1, Math.ceil(blob.size / replacementChunkSize));
        for (let index = 0; index < total; index++) {
            const data = new FormData();
            Object.entries(details).forEach(function (entry) { data.append(entry[0], entry[1]); });
            data.append('chunk_index', String(index));
            data.append('chunk_total', String(total));
            data.append('chunk', blob.slice(index * replacementChunkSize, Math.min(blob.size, (index + 1) * replacementChunkSize)), 'chunk.bin');
            const response = await fetch('/article-assets/upload-chunk', {method: 'POST', body: data});
            const result = await response.json().catch(function () { return {ok: false, message: 'Upload server returned an invalid response.'}; });
            if (!response.ok || !result.ok) throw new Error(result.message || 'Replacement upload failed.');
            onProgress(index + 1, total);
        }
    }

    function greatestCommonDivisor(a, b) {
        while (b) [a, b] = [b, a % b];
        return a || 1;
    }

    function showAsset(index) {
        detailIndex = (index + articleAssets.length) % articleAssets.length;
        const asset = articleAssets[detailIndex];
        const sequence = ++detailSequence;
        const divisor = greatestCommonDivisor(asset.width, asset.height);
        const ratio = asset.width && asset.height ? `${asset.width / divisor}:${asset.height / divisor}` : 'Unknown';
        image.src = asset.thumbnail;
        image.alt = asset.name;
        loading.textContent = 'Loading full resolution…';
        loading.hidden = false;

        const fullImage = new Image();
        fullImage.onload = function () {
            if (sequence !== detailSequence) return;
            image.src = asset.medium;
            loading.hidden = true;
        };
        fullImage.onerror = function () {
            if (sequence === detailSequence) loading.textContent = 'Full resolution unavailable';
        };
        fullImage.src = asset.medium;
        modal.querySelector('[data-modal-counter]').textContent = `${detailIndex + 1} / ${articleAssets.length}`;
        modal.querySelector('[data-modal-name]').textContent = asset.name;
        modal.querySelector('[data-modal-title]').textContent = asset.name;
        modal.querySelector('[data-modal-filename]').value = asset.name;
        modal.querySelector('[data-modal-old-name]').value = asset.name;
        modal.querySelector('[data-modal-type]').textContent = asset.mime || 'Unknown';
        modal.querySelector('[data-modal-dimensions]').textContent = asset.width && asset.height ? `${asset.width.toLocaleString()} × ${asset.height.toLocaleString()} px` : 'Unknown';
        modal.querySelector('[data-modal-ratio]').textContent = ratio;
        modal.querySelector('[data-modal-size]').textContent = asset.size;
        modal.querySelector('[data-modal-modified]').textContent = asset.modified;
        replaceInput.value = '';
        replaceButton.disabled = true;
        replaceProgressWrap.classList.add('d-none');
        replaceProgress.style.width = '0';
        replaceStatus.className = 'small text-secondary mt-2 d-none';
        replaceStatus.textContent = '';
    }

    function showLightbox(index) {
        lightboxIndex = (index + articleAssets.length) % articleAssets.length;
        const asset = articleAssets[lightboxIndex];
        const sequence = ++lightboxSequence;
        lightboxImage.src = asset.thumbnail;
        lightboxImage.alt = asset.name;
        lightboxLoading.textContent = 'Loading full resolution…';
        lightboxLoading.hidden = false;
        const fullImage = new Image();
        fullImage.onload = function () {
            if (sequence !== lightboxSequence) return;
            lightboxImage.src = asset.medium;
            lightboxLoading.hidden = true;
        };
        fullImage.onerror = function () {
            if (sequence === lightboxSequence) lightboxLoading.textContent = 'Full resolution unavailable';
        };
        fullImage.src = asset.medium;
    }

    document.querySelectorAll('[data-asset-detail]').forEach(function (trigger) {
        trigger.addEventListener('click', function () { showAsset(Number(trigger.dataset.assetDetail || 0)); });
    });
    document.querySelectorAll('[data-asset-lightbox]').forEach(function (trigger) {
        trigger.addEventListener('click', function () { showLightbox(Number(trigger.dataset.assetLightbox || 0)); });
    });
    replaceInput.addEventListener('change', function () {
        replaceButton.disabled = !(replaceInput.files && replaceInput.files.length);
    });
    replaceButton.addEventListener('click', async function () {
        const file = replaceInput.files && replaceInput.files[0];
        const asset = articleAssets[detailIndex];
        if (!file || !asset) return;
        if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(file.type)) {
            replaceStatus.className = 'small text-danger mt-2';
            replaceStatus.textContent = 'Choose a JPG, PNG, WebP, or GIF image.';
            return;
        }
        if (file.size > 25 * 1024 * 1024) {
            replaceStatus.className = 'small text-danger mt-2';
            replaceStatus.textContent = 'The replacement image exceeds the 25 MB limit.';
            return;
        }
        if (!await requestReplacementConfirmation(asset.name)) return;

        replaceButton.disabled = true;
        replaceInput.disabled = true;
        replaceProgressWrap.classList.remove('d-none');
        replaceStatus.className = 'small text-secondary mt-2';
        replaceStatus.textContent = 'Preparing replacement image…';

        try {
            const original = await replacementOriginal(file, asset.name);
            const medium = await renderReplacement(file, 1600, 'image/webp', .82);
            const thumb = await renderReplacement(file, 480, 'image/webp', .72);
            const dot = asset.name.lastIndexOf('.');
            const variantName = (dot > 0 ? asset.name.slice(0, dot) : asset.name) + '.webp';
            const uploadId = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
            const variants = [
                {blob: original, variant: 'original', filename: asset.name},
                {blob: medium, variant: 'medium', filename: variantName},
                {blob: thumb, variant: 'thumb', filename: variantName}
            ];
            const totalChunks = variants.reduce(function (sum, item) {
                return sum + Math.max(1, Math.ceil(item.blob.size / replacementChunkSize));
            }, 0);
            let completedChunks = 0;

            for (const item of variants) {
                replaceStatus.textContent = `Uploading ${item.variant} version…`;
                await sendReplacementBlob(item.blob, {
                    csrf_token: metadataForm.querySelector('[name="csrf_token"]').value,
                    ordinal: metadataForm.querySelector('[name="ordinal"]').value,
                    upload_id: uploadId,
                    operation: 'replace',
                    old_name: asset.name,
                    variant: item.variant,
                    filename: item.filename
                }, function (done) {
                    replaceProgress.style.width = `${Math.round((completedChunks + done) / totalChunks * 100)}%`;
                });
                completedChunks += Math.max(1, Math.ceil(item.blob.size / replacementChunkSize));
            }

            replaceStatus.textContent = 'Installing replacement…';
            const finalize = new FormData();
            finalize.append('csrf_token', metadataForm.querySelector('[name="csrf_token"]').value);
            finalize.append('ordinal', metadataForm.querySelector('[name="ordinal"]').value);
            finalize.append('old_name', asset.name);
            finalize.append('upload_id', uploadId);
            const response = await fetch('/article-assets/replace', {method: 'POST', body: finalize});
            const result = await response.json().catch(function () { return {ok: false, message: 'Replace server returned an invalid response.'}; });
            if (!response.ok || !result.ok) throw new Error(result.message || 'Image replacement failed.');

            replaceProgress.style.width = '100%';
            replaceStatus.textContent = 'Image replaced successfully.';
            const ordinal = metadataForm.querySelector('[name="ordinal"]').value;
            await IntegroUI.showActionDialog({icon:'success', title:'Image replaced', text:asset.name});
            window.location.href = '/article-assets?ordinal=' + encodeURIComponent(ordinal);
        } catch (error) {
            replaceStatus.className = 'small text-danger mt-2';
            replaceStatus.textContent = error.message || 'Image replacement failed.';
            await IntegroUI.showActionDialog({icon:'error', title:'Unable to replace image', text:replaceStatus.textContent});
            replaceButton.disabled = false;
            replaceInput.disabled = false;
        }
    });
    modal.querySelector('[data-modal-prev]').addEventListener('click', function () { showAsset(detailIndex - 1); });
    modal.querySelector('[data-modal-next]').addEventListener('click', function () { showAsset(detailIndex + 1); });
    lightbox.querySelector('[data-lightbox-prev]').addEventListener('click', function () { showLightbox(lightboxIndex - 1); });
    lightbox.querySelector('[data-lightbox-next]').addEventListener('click', function () { showLightbox(lightboxIndex + 1); });
    modal.addEventListener('keydown', function (event) {
        if (event.target.matches('input,textarea') || !replaceConfirm.hidden) return;
        if (event.key === 'ArrowLeft') showAsset(detailIndex - 1);
        if (event.key === 'ArrowRight') showAsset(detailIndex + 1);
    });
    lightbox.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowLeft') showLightbox(lightboxIndex - 1);
        if (event.key === 'ArrowRight') showLightbox(lightboxIndex + 1);
    });
    modal.addEventListener('panel:closed', function () {
        detailSequence++;
        image.src = '';
        loading.hidden = true;
        loading.textContent = 'Loading full resolution…';
    });
    lightbox.addEventListener('panel:closed', function () {
        lightboxSequence++;
        lightboxImage.src = '';
        lightboxLoading.hidden = true;
        lightboxLoading.textContent = 'Loading full resolution…';
    });
})();
</script>
</body>
</html>
