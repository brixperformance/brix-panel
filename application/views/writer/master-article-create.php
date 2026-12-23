<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/configs/database.php';
require_once BASE_PATH . '/application/configs/article_media.php';
require_once BASE_PATH . '/application/services/master-article/MasterArticleWriter.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

$assetOrdinal = trim((string) ($_GET['ordinal'] ?? $_POST['asset_ordinal'] ?? ''));
require_once BASE_PATH . '/application/helpers/Article.php';
$articleNamesByOrdinal = [];
try {
    foreach (get_lp_pdo()->query("SELECT mah_legacy_ordinal, mah_title_en FROM ms_article_head WHERE mah_legacy_ordinal IS NOT NULL AND mah_legacy_ordinal <> ''") as $row) {
        $articleNamesByOrdinal[article_media_directory_name((int) $row['mah_legacy_ordinal'])] = (string) $row['mah_title_en'];
    }
} catch (Throwable) {
    $articleNamesByOrdinal = [];
}
$articleAssetBrowser = article_editor_folders($articleNamesByOrdinal);
$assetOrdinal = preg_match('/^\d{1,6}$/', $assetOrdinal) ? article_media_directory_name($assetOrdinal) : '';

$writer = new MasterArticleWriter(get_database_config('lp'));
$articleErrors = [];
$articleSuccess = '';
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$articleOld = [
    'msa_code' => '',
    'msa_title' => '',
    'msa_subtitle' => '',
    'msa_slug' => '',
    'msa_category' => '',
    'msa_date' => $now->format('Y-m-d'),
    'msa_time' => $now->format('H:i'),
    'msa_meta_description' => '',
    'head_header_alt' => '',
    'head_header_url' => '',
    'head_header_existing' => '',
];
$articleOld['asset_ordinal'] = $assetOrdinal;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_verify(trim((string) ($_POST['csrf_token'] ?? '')))) {
        $articleErrors[] = 'Invalid request. Coba submit ulang.';
    } else {
        $result = $writer->createFromPost($_POST, $_FILES);
        if (!empty($result['ok'])) {
            panel_form_result(true, (string) ($result['message'] ?? 'Article created.'));
        }
        if (!empty($result['ok'])) {
            $_SESSION['master_article_success'] = (string) ($result['message'] ?? 'Article berhasil dibuat.');
            header('Location: /master-article', true, 302);
            exit;
        }

        $articleErrors[] = (string) ($result['message'] ?? 'Gagal membuat article.');
        $articleOld = array_merge($articleOld, is_array($result['old'] ?? null) ? $result['old'] : []);
        $articleOld['asset_ordinal'] = $assetOrdinal;
        $articleOld['head_header_existing'] = trim((string) ($_POST['head_header_existing'] ?? ''));
    }
    panel_form_result(false, implode(' ', $articleErrors));
}

$articlePageTitle = 'New Article';
$articlePageDescription = 'Choose an asset folder, then add the article details and content.';
$articleFormAction = '/master-article/create';
$articleFormMode = 'create';
$articleSubmitLabel = 'Create Article';
$articleBackHref = '/master-article';
$articleBlocks = [['type' => 'text']];
if ($articleErrors && is_string($_POST['article_blocks'] ?? null)) {
    $submitted = json_decode($_POST['article_blocks'], true, 64);
    if (is_array($submitted) && array_is_list($submitted)) $articleBlocks = $submitted;
}
$articleStorage = get_article_media_config();

require VIEW_PATH . '/writer/master-article-editor.php';
