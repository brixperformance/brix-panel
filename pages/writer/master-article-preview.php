<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/application/configs/lp_pdo.php';

bootstrap_page(null, false);
if (empty($_SESSION['logged_in'])) {
    http_response_code(401);
    exit('Session expired. Reload the editor and sign in again.');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Preview accepts POST only.');
}

function article_preview_e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$language = ($_POST['preview_language'] ?? 'en') === 'id' ? 'id' : 'en';
$pick = static function (string $en, string $id = '') use ($language): string {
    $english = trim((string) ($_POST[$en] ?? ''));
    $indonesian = trim((string) ($_POST[$id] ?? ''));
    return $language === 'id' && $indonesian !== '' ? $indonesian : $english;
};
$title = $pick('msa_title', 'msa_title_id') ?: 'Untitled article';
$subtitle = $pick('msa_subtitle', 'msa_subtitle_id');
$categoryKey = (string) ($_POST['msa_category'] ?? '');
$categoryNames = ['street-series' => 'Street Series', 'competition-series' => 'Competition Series', 'event' => 'Event'];
$category = $categoryNames[$categoryKey] ?? ($categoryKey ?: 'Article');
$ordinal = (string) ($_POST['head_header_source_ordinal'] ?? $_POST['asset_ordinal'] ?? '');
$header = trim((string) ($_POST['head_header_existing'] ?? ''));
$headerUrl = $header !== '' ? article_media_public_url($ordinal, $header) : '';
$headerAlt = $pick('head_header_alt', 'head_header_alt_id');
$dateRaw = trim((string) ($_POST['msa_date'] ?? ''));
$date = $dateRaw;
if ($dateRaw !== '' && ($timestamp = strtotime($dateRaw)) !== false) {
    $date = $language === 'id'
        ? date('d/m/Y', $timestamp)
        : date('M j, Y', $timestamp);
}
$blocks = is_array($_POST['blocks'] ?? null) ? $_POST['blocks'] : [];
uasort($blocks, static fn(array $a, array $b): int => (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0));

$recentArticles = [];
try {
    $recentRows = get_lp_pdo()->query(
        "SELECT mah_title_en, mah_title_id, mah_excerpt_en, mah_excerpt_id, mah_slug,
                mah_mag_id, DATE(mah_publish_date) AS publish_date,
                mah_legacy_ordinal, mah_image
           FROM ms_article_head
          WHERE mah_status = 'Y'
          ORDER BY mah_publish_date DESC, mah_id DESC
          LIMIT 4"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($recentRows as $row) {
        $recentTitle = $language === 'id' && trim((string) ($row['mah_title_id'] ?? '')) !== ''
            ? (string) $row['mah_title_id']
            : (string) ($row['mah_title_en'] ?? '');
        $recentSubtitle = $language === 'id' && trim((string) ($row['mah_excerpt_id'] ?? '')) !== ''
            ? (string) $row['mah_excerpt_id']
            : (string) ($row['mah_excerpt_en'] ?? '');
        $recentCategory = ['C' => 'Competition Series', 'S' => 'Street Series', 'E' => 'Event'][(string) ($row['mah_mag_id'] ?? '')] ?? 'Article';
        $recentDateRaw = (string) ($row['publish_date'] ?? '');
        $recentTimestamp = $recentDateRaw !== '' ? strtotime($recentDateRaw) : false;
        $recentArticles[] = [
            'title' => $recentTitle,
            'subtitle' => $recentSubtitle,
            'category' => $recentCategory,
            'date' => $recentTimestamp === false ? $recentDateRaw : ($language === 'id' ? date('d/m/Y', $recentTimestamp) : date('M j, Y', $recentTimestamp)),
            'thumbnail' => article_media_public_url((string) ($row['mah_legacy_ordinal'] ?? ''), (string) ($row['mah_image'] ?? '')),
        ];
    }
} catch (Throwable) {
    $recentArticles = [];
}

$renderText = static function (string $text): void {
    if (preg_match('/<[a-z][\s\S]*>/i', $text)) {
        echo $text;
        return;
    }
    echo '<p>' . nl2br(article_preview_e($text), false) . '</p>';
};
$GLOBALS['siteLanguage'] = $language;
$previewSiteBaseUrl = rtrim((string) (getenv('BRIX_PRD_PREVIEW_BASE_URL') ?: ''), '/');
$previewStylesheetUrl = $previewSiteBaseUrl !== ''
    ? $previewSiteBaseUrl . '/assets/css/article-page.css'
    : '/brix-prd-assets/css/article-page.css';
if ($previewSiteBaseUrl === '') {
    $sharedCssRoot = dirname(__DIR__, 2) . '/../brix-prd/assets/css';
    $sharedCssFiles = [
        $sharedCssRoot . '/article-page.css',
        $sharedCssRoot . '/article-page/article.css',
        $sharedCssRoot . '/article-page/recent-articles.css',
        $sharedCssRoot . '/global/root.css',
        $sharedCssRoot . '/global/style.css',
        $sharedCssRoot . '/global/navbar.css',
        $sharedCssRoot . '/global/footer.css',
    ];
    $sharedCssVersion = max(array_map(static fn(string $file): int => is_file($file) ? (int) filemtime($file) : 0, $sharedCssFiles));
    $previewStylesheetUrl .= '?v=' . $sharedCssVersion;
}
?>
<!doctype html>
<html lang="<?= $language ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= article_preview_e($title) ?> | Preview</title>
    <link rel="stylesheet" href="<?= article_preview_e($previewStylesheetUrl) ?>">
    <style>
        html,body{height:100%!important;min-height:0!important;overflow:hidden!important}.s-pagewrap{height:100%!important;min-height:0!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain}.preview-empty{width:100%;padding:48px;text-align:center;color:#777;font-family:Arial,sans-serif}.preview-static-ui a,.preview-static-ui button,.preview-static-ui input,.preview-static-ui select{pointer-events:none!important;cursor:default!important}.preview-badge{position:fixed;right:14px;bottom:14px;z-index:1000;padding:7px 10px;border-radius:5px;background:#206bc4;color:#fff;font:12px Arial,sans-serif;box-shadow:0 4px 18px #0004}
    </style>
</head>
<body data-page="article">
<div class="s-pagewrap">
<div class="preview-static-ui" inert aria-label="Navigation preview">
    <?php require dirname(__DIR__, 2) . '/templates/article-preview/navbar.php'; ?>
</div>
<main class="article-page-layout">
<section class="article">
    <div class="article-head"><div class="column">
        <div class="article-category"><p><?= article_preview_e(strtoupper($category)) ?></p></div>
        <h1 class="article-title"><?= article_preview_e($title) ?></h1>
        <?php if ($subtitle !== ''): ?><h5 class="article-subtitle"><?= article_preview_e($subtitle) ?></h5><?php endif; ?>
        <?php if ($date !== ''): ?><div class="date"><p><?= article_preview_e($date) ?></p></div><?php endif; ?>
    </div></div>
    <?php if ($headerUrl !== ''): ?><div class="article-hero column"><img src="<?= article_preview_e($headerUrl) ?>" alt="<?= article_preview_e($headerAlt) ?>"></div><?php endif; ?>
    <div class="article-body"><div class="column"><div class="article-body-wrapper">
        <?php if ($blocks === []): ?><div class="preview-empty">Add an Article Body block to preview the content.</div><?php endif; ?>
        <?php foreach ($blocks as $blockId => $block):
            $type = strtoupper(trim((string) ($block['type'] ?? '')));
            $contentEn = is_array($block['content'] ?? null) ? '' : trim((string) ($block['content'] ?? ''));
            $contentId = trim((string) ($block['content_id'] ?? ''));
            $text = $language === 'id' && $contentId !== '' ? $contentId : $contentEn;
            if ($type === 'H'): ?>
                <div class="column lg-12 text article-block article-block--h"><h2><?= article_preview_e($text) ?></h2></div>
            <?php elseif ($type === 'T'): ?>
                <div class="column lg-12 text article-block article-block--t"><?php $renderText($text); ?></div>
            <?php elseif (in_array($type, ['I','II','IIII','IT','IIT','TI','TII'], true)):
                $imageCount = substr_count($type, 'I'); $hasText = str_contains($type, 'T'); $sequence = str_split($type); $imageIndex = 0;
                foreach ($sequence as $part):
                    if ($part === 'T') { $class = $hasText ? 'lg-6 mob-12' : 'lg-12'; ?><div class="column <?= $class ?> text article-block article-block--t"><?php $renderText($text); ?></div><?php continue; }
                    $filename = trim((string) ($_POST['block_' . $blockId . '_img_' . $imageIndex . '_existing'] ?? ''));
                    $altEn = trim((string) ($_POST['block_' . $blockId . '_img_' . $imageIndex . '_alt'] ?? ''));
                    $altId = trim((string) ($_POST['block_' . $blockId . '_img_' . $imageIndex . '_alt_id'] ?? ''));
                    $alt = $language === 'id' && $altId !== '' ? $altId : $altEn;
                    if ($imageCount >= 4) $class = 'lg-3 md-6 mob-12'; elseif ($imageCount === 2 && $hasText) $class = 'lg-3 md-6 mob-12'; elseif ($imageCount === 2 || $hasText) $class = 'lg-6 mob-12'; else $class = 'lg-12';
                    if ($filename !== ''): ?><div class="column <?= $class ?> photo article-block article-block--i"><img src="<?= article_preview_e(article_media_public_url($ordinal, $filename)) ?>" alt="<?= article_preview_e($alt) ?>"><?php if ($alt !== ''): ?><div class="caption"><p><?= article_preview_e($alt) ?></p></div><?php endif; ?></div><?php endif; $imageIndex++;
                endforeach;
            elseif ($type === 'C'):
                $c = is_array($block['content'] ?? null) ? $block['content'] : []; $head = trim((string) ($language === 'id' && !empty($c['head_id']) ? $c['head_id'] : ($c['head'] ?? ''))); $body = trim((string) ($language === 'id' && !empty($c['body_id']) ? $c['body_id'] : ($c['body'] ?? ''))); $body = preg_replace('/<br\s*\/?>/i', "\n", $body) ?? $body; $safeBody = nl2br(article_preview_e($body), false);
                foreach ((array) ($c['links'] ?? []) as $link) { $label = trim((string) ($language === 'id' && !empty($link['label_id']) ? $link['label_id'] : ($link['label'] ?? ''))); $url = trim((string) ($link['url'] ?? '')); if ($label !== '' && $url !== '') $safeBody = str_replace(article_preview_e($label), '<a href="' . article_preview_e($url) . '" target="_blank">' . article_preview_e($label) . '</a>', $safeBody); } ?>
                <div class="column lg-12 text where-to-buy"><?php if ($head !== ''): ?><p><?= article_preview_e($head) ?></p><?php endif; ?><p><?= $safeBody ?></p></div>
            <?php elseif ($type === 'L' || $type === 'LG'):
                $c = is_array($block['content'] ?? null) ? $block['content'] : []; ?>
                <div class="column lg-12 text"><?php if (!empty($c['head'])): ?><p><?= article_preview_e($c['head']) ?></p><?php endif; ?><ul><?php foreach ((array) ($c['items'] ?? []) as $item): ?><li><?php if (is_array($item)): ?><strong><?= article_preview_e($item['title'] ?? '') ?></strong><br><?= nl2br(article_preview_e($item['body'] ?? ''), false) ?><?php else: ?><?= article_preview_e($item) ?><?php endif; ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div></div></div>
</section>
<section class="recent-articles">
    <div class="recent-articles-head"><div class="column">
        <h2 class="recent-articles-title"><?= $language === 'id' ? 'ARTIKEL TERBARU' : 'RECENT ARTICLES' ?></h2>
    </div></div>
    <div class="recent-articles-body"><div class="column">
        <div id="recent-articles-body-wrapper" class="recent-articles-body-wrapper">
            <?php foreach ($recentArticles as $recent): ?>
                <div class="column collapse lg-3 md-6 mob-12 article-card-wrapper">
                    <div class="recent-articles-card">
                        <div class="recent-articles-category"><p><?= article_preview_e(strtoupper($recent['category'])) ?></p></div>
                        <div class="recent-articles-img"><img loading="lazy" src="<?= article_preview_e($recent['thumbnail']) ?>" alt="<?= article_preview_e($recent['title']) ?>"></div>
                        <div class="recent-articles-caption">
                            <div class="date"><span class="recent-inline-category"><?= article_preview_e(strtoupper($recent['category'])) ?></span><p><?= article_preview_e($recent['date']) ?></p></div>
                            <div class="title"><p><?= article_preview_e($recent['title']) ?></p></div>
                            <div class="subtitle"><p><?= article_preview_e($recent['subtitle']) ?></p></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div></div>
</section>
</main>
<div class="preview-static-ui" inert aria-label="Footer preview">
    <?php require dirname(__DIR__, 2) . '/templates/article-preview/footer.php'; ?>
</div>
</div>
<div class="preview-badge">LOCAL PREVIEW</div>
</body></html>
