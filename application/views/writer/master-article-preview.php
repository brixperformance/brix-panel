<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/configs/article_media.php';
require_once BASE_PATH . '/application/configs/database.php';

require_once BASE_PATH . '/application/services/master-article/ArticleBlocks.php';

bootstrap_page(null, false);
header('Cache-Control: private, no-store');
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

// A row action sends only a code. Drafts always use the current form, including unsaved changes.
$input = $_POST;
try {
    if (isset($_POST['preview_code'])) {
        require_once BASE_PATH . '/application/services/master-article/MasterArticleWriter.php';

        $code = is_string($_POST['preview_code']) ? trim($_POST['preview_code']) : '';
        $writer = new MasterArticleWriter(get_database_config('lp'));
        $article = $code !== '' ? $writer->getByCode($code) : null;
        if ($article === null) {
            http_response_code(404);
            exit('Article not found.');
        }

        $input = $writer->toOldArray($article);
        $rows = $writer->getBlocksByCode($code);
        $draft = ArticleBlocks::fromRows($rows, (int) $input['asset_ordinal']);
        $blocks = ArticleBlocks::fromEditor($draft, true);
    } else {
        $blocks = ArticleBlocks::decode($input['article_blocks'] ?? null, true);
    }
} catch (InvalidArgumentException | UnexpectedValueException $error) {
    http_response_code(422);
    exit(article_preview_e($error->getMessage()));
}

$language = ($_POST['preview_language'] ?? 'en') === 'id' ? 'id' : 'en';
$pick = static function (string $en, string $id = '') use ($language, $input): string {
    $english = trim((string) ($input[$en] ?? ''));
    $indonesian = trim((string) ($input[$id] ?? ''));
    return $language === 'id' && $indonesian !== '' ? $indonesian : $english;
};
$title = $pick('msa_title', 'msa_title_id') ?: 'Untitled article';
$subtitle = $pick('msa_subtitle', 'msa_subtitle_id');
$categoryKey = (string) ($input['msa_category'] ?? '');
$categoryNames = ['street-series' => 'Street Series', 'competition-series' => 'Competition Series', 'event' => 'Event'];
$category = $categoryNames[$categoryKey] ?? ($categoryKey ?: 'Article');
$ordinal = (string) ($input['head_header_source_ordinal'] ?? $input['asset_ordinal'] ?? '');
$header = trim((string) ($input['head_header_existing'] ?? ''));
$headerUrl = $header !== '' ? article_media_public_url($ordinal, $header) : '';
$headerAlt = $pick('head_header_alt', 'head_header_alt_id');
$dateRaw = trim((string) ($input['msa_date'] ?? ''));
$date = $dateRaw;
if ($dateRaw !== '' && ($timestamp = strtotime($dateRaw)) !== false) {
    $date = $language === 'id'
        ? date('d/m/Y', $timestamp)
        : date('M j, Y', $timestamp);
}
$translate = static fn(array $value): string => $language === 'id' && ($value['id'] ?? '') !== ''
    ? $value['id'] : ($value['en'] ?? '');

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
$siteRoot = dirname(BASE_PATH) . '/brix-prd';
$assetBase = $previewSiteBaseUrl !== '' ? $previewSiteBaseUrl . '/assets' : '/brix-prd-assets';
$previewStylesheetUrl = $assetBase . '/css/article-page.css';
if ($previewSiteBaseUrl === '') {
    $sharedCssRoot = $siteRoot . '/assets/css';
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

// Prefer the public site's current markup. A separately hosted panel can use its bundled partials.
$renderSitePartial = static function (string $name) use ($siteRoot, $assetBase): void {
    $template = $siteRoot . '/templates/' . $name . '.php';
    if (!is_readable($template)) {
        $template = VIEW_PATH . '/writer/article-preview/' . $name . '.php';
    }
    ob_start();
    require $template;
    echo str_replace('src="/assets/', 'src="' . article_preview_e($assetBase) . '/', ob_get_clean());
};

$contentsTemplate = $siteRoot . '/templates/article-table-of-contents.php';
$contents = [];
if (is_readable($contentsTemplate)) {
    require_once $contentsTemplate;
    $headings = [];
    foreach ($blocks as $index => $block) {
        if ($block['type'] !== 'H') continue;
        $headings[$index] = [
            'mabh_mabt_code' => 'H',
            'mabd_details' => [[
                'mabd_sort_order' => 1,
                'mabd_content_en' => $block['text']['en'],
                'mabd_content_id' => $block['text']['id'],
            ]],
        ];
    }
    $contents = buildArticleTableOfContents($headings);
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
        html,body{height:100%!important;min-height:0!important;overflow:hidden!important}.s-pagewrap{height:100%!important;min-height:0!important;overflow-x:hidden!important;overflow-y:auto!important;overscroll-behavior:contain}.preview-empty{width:100%;padding:48px;text-align:center;color:#777;font-family:Arial,sans-serif}.article-body a:not([href^="#"]),.preview-static-ui a,.preview-static-ui button,.preview-static-ui input,.preview-static-ui select{pointer-events:none!important;cursor:default!important}
    </style>
</head>
<body data-page="article">
<div class="s-pagewrap">
<div class="preview-static-ui" inert aria-label="Navigation preview">
    <?php $renderSitePartial('navbar'); ?>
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
        <?php if (!empty($contents['items'])): ?>
            <div class="column lg-12 article-toc-wrapper"><?php renderArticleTableOfContents($contents['items'], $language); ?></div>
        <?php endif; ?>
        <?php foreach ($blocks as $index => $block):
            $type = $block['type'];
            $text = $translate($block['text'] ?? []);
            if ($type === 'H'):
                $headingId = $contents['heading_ids'][$index] ?? ''; ?>
                <div class="column lg-12 text article-block article-block--h"><h2<?= $headingId !== '' ? ' id="' . article_preview_e($headingId) . '"' : '' ?>><?= article_preview_e($text) ?></h2></div>
            <?php elseif (in_array($type, ['T','I','II','IIII','IT','IIT','TI','TII'], true)):
                $imageCount = count($block['images']);
                $imageIndex = 0;
                foreach (str_split($type) as $part):
                    if ($part === 'T'): ?>
                        <div class="column <?= $imageCount ? 'lg-6 mob-12' : 'lg-12' ?> text article-block article-block--t">
                            <?php $renderText($text); ?>
                        </div>
                    <?php else:
                        $image = $block['images'][$imageIndex++];
                        if ($image['file'] === '') continue;
                        $alt = $translate($image['alt']);
                        $class = match (true) {
                            $imageCount >= 4 || ($imageCount === 2 && isset($block['text'])) => 'lg-3 md-6 mob-12',
                            $imageCount === 2 || isset($block['text']) => 'lg-6 mob-12',
                            default => 'lg-12',
                        }; ?>
                        <div class="column <?= $class ?> photo article-block article-block--i">
                            <img src="<?= article_preview_e(article_media_public_url($ordinal, $image['file'])) ?>" alt="<?= article_preview_e($alt) ?>">
                            <?php if ($alt !== ''): ?><div class="caption"><p><?= article_preview_e($alt) ?></p></div><?php endif; ?>
                        </div>
                    <?php endif;
                endforeach;
            else:
                $head = $translate($block['heading']);
                $footer = $translate($block['footer']); ?>
                <div class="column lg-12 text <?= $type === 'C' ? 'where-to-buy' : '' ?>">
                    <?php if ($head !== ''): ?><p><?= article_preview_e($head) ?></p><?php endif; ?>
                    <?php if ($type === 'C'):
                        $body = preg_replace('~<br\s*/?>~i', "\n", $translate($block['body']));
                        $links = [];
                        foreach ($block['items'] as $item) {
                            $label = article_preview_e($translate($item['text']));
                            if ($label !== '') {
                                $links[$label] = '<a href="' . article_preview_e($item['url']) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
                            }
                        } ?>
                        <p><?= nl2br(strtr(article_preview_e($body), $links), false) ?></p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($block['items'] as $item): ?>
                                <li>
                                    <?php if ($type === 'LG'): ?>
                                        <strong><?= article_preview_e($translate($item['text'])) ?></strong><br>
                                        <?= nl2br(article_preview_e($translate($item['body'])), false) ?>
                                    <?php else: ?>
                                        <?= article_preview_e($translate($item['text'])) ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($footer !== ''): ?><p><?= article_preview_e($footer) ?></p><?php endif; ?>
                    <?php endif; ?>
                </div>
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
    <?php $renderSitePartial('footer'); ?>
</div>
</div>

</body></html>
