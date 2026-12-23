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

$writer = new MasterArticleWriter(get_database_config('lp'));
$code = trim((string) ($_GET['code'] ?? $_POST['code'] ?? ''));
$article = $code !== '' ? $writer->getByCode($code) : null;

if ($article === null) {
    http_response_code(404);
    echo 'Article not found.';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_verify(trim((string) ($_POST['csrf_token'] ?? '')))) {
        $result = ['ok' => false, 'errors' => ['Invalid request. Coba submit ulang.']];
    } else {
        $result = $writer->updateFromPost((string) ($article['msa_code'] ?? $code), $_POST, $_FILES);
    }
    $saved = !empty($result['ok']);
    $message = $saved ? 'Article berhasil diperbarui.' : implode(' ', (array) ($result['errors'] ?? ['Gagal update article.']));
    panel_form_result($saved, $message);
    $_SESSION[$saved ? 'master_article_success' : 'master_article_error'] = $message;

    header('Location: /master-article/update?code=' . urlencode((string) ($article['msa_code'] ?? $code)), true, 302);
    exit;
}

$articleSuccess = trim((string) ($_SESSION['master_article_success'] ?? ''));
$articleError = trim((string) ($_SESSION['master_article_error'] ?? ''));
unset($_SESSION['master_article_success'], $_SESSION['master_article_error']);

$articleOld = $writer->toOldArray($article);
require_once BASE_PATH . '/application/helpers/Article.php';
$folder = article_media_directory_name($article['msa_ordinal'] ?? 0);
$articleOld['asset_ordinal'] = $folder;
$articleAssetBrowser = article_editor_folders([$folder => (string) ($article['msa_title'] ?? '')], $folder);
try {
    $articleBlocks = ArticleBlocks::fromRows(
        $writer->getBlocksByCode((string) ($article['msa_code'] ?? '')),
        (int) ($article['msa_ordinal'] ?? 0)
    );
} catch (UnexpectedValueException $error) {
    $articleError = $error->getMessage() . ' Saving is disabled to protect the original article.';
    $articleBlocks = null;
}

$articlePageTitle = 'Edit Article';
$articlePageDescription = 'Edit article details, images and content blocks.';
$articleFormAction = '/master-article/update?code=' . urlencode((string) ($article['msa_code'] ?? ''));
$articleFormMode = 'update';
$articleSubmitLabel = 'Save Changes';
$articleBackHref = '/master-article';
$articleErrors = $articleError !== '' ? [$articleError] : [];
$articleStorage = get_article_media_config();

require VIEW_PATH . '/writer/master-article-editor.php';
