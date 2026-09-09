<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/configs/db_connections.php';
require_once dirname(__DIR__, 2) . '/application/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/application/configs/lp_pdo.php';
require_once dirname(__DIR__, 2) . '/application/models/master-article/MasterArticleWriter.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

$assetOrdinal = trim((string) ($_GET['ordinal'] ?? $_POST['asset_ordinal'] ?? ''));
$articleBlockTypes = [];
try {
    foreach (get_lp_pdo()->query('SELECT mabt_code, mabt_name FROM ms_article_block_type ORDER BY mabt_code') as $row) {
        $articleBlockTypes[(string) $row['mabt_code']] = (string) $row['mabt_name'];
    }
} catch (Throwable) {
    $articleBlockTypes = [];
}
if ($articleBlockTypes === []) {
    $articleBlockTypes = [
        'C' => 'Call to Action', 'LG' => 'Grouped List', 'H' => 'Heading', 'I' => 'Image',
        'II' => 'Image + Image', 'IIT' => 'Image + Image + Text', 'IT' => 'Image + Text',
        'IIII' => 'Image Grid 4', 'L' => 'List', 'T' => 'Text', 'TI' => 'Text + Image',
        'TII' => 'Text + Image + Image',
    ];
}
$assetRoot = realpath((string) (get_article_media_config()['root'] ?? ''));
$usedOrdinals = [];
$articleNamesByOrdinal = [];
try {
    foreach (get_lp_pdo()->query("SELECT mah_legacy_ordinal, mah_title_en FROM ms_article_head WHERE mah_legacy_ordinal IS NOT NULL AND mah_legacy_ordinal <> ''") as $row) {
        $usedOrdinals[article_media_directory_name((int) $row['mah_legacy_ordinal'])] = true;
        $articleNamesByOrdinal[article_media_directory_name((int) $row['mah_legacy_ordinal'])] = (string) $row['mah_title_en'];
    }
} catch (Throwable) {
    $usedOrdinals = [];
}

$assetFolders = [];
if ($assetRoot !== false && is_readable($assetRoot)) {
    foreach (new DirectoryIterator($assetRoot) as $entry) {
        if (!$entry->isDir() || $entry->isDot() || !preg_match('/^\d+$/', $entry->getFilename())) continue;
        $directory = article_media_directory_name((int) $entry->getFilename());
        if (isset($usedOrdinals[$directory])) continue;
        $fileCount = 0;
        $modified = $entry->getMTime();
        foreach (new DirectoryIterator($entry->getPathname()) as $file) {
            if (!$file->isFile()) continue;
            $extension = strtolower($file->getExtension());
            if (!in_array($extension, (array) get_article_media_config()['allowed_extensions'], true)) continue;
            $fileCount++;
            $modified = max($modified, $file->getMTime());
        }
        $assetFolders[$directory] = ['ordinal' => $directory, 'files' => $fileCount, 'modified' => $modified];
    }
}
uksort($assetFolders, static fn(string $a, string $b): int => (int) $b <=> (int) $a);

if ($assetOrdinal !== '' && preg_match('/^\d{1,6}$/', $assetOrdinal)) {
    $assetOrdinal = article_media_directory_name((int) $assetOrdinal);
} else {
    $assetOrdinal = '';
}

$articleHeaderAssets = [];
$articleAssetBrowser = [];
if ($assetRoot !== false) {
    foreach (new DirectoryIterator($assetRoot) as $browserFolder) {
        if (!$browserFolder->isDir() || $browserFolder->isDot() || !preg_match('/^\d+$/', $browserFolder->getFilename())) continue;
        $browserOrdinal = article_media_directory_name((int) $browserFolder->getFilename());
        $browserFiles = [];
        foreach (new DirectoryIterator($browserFolder->getPathname()) as $browserFile) {
            if (!$browserFile->isFile() || !in_array(strtolower($browserFile->getExtension()), (array) get_article_media_config()['allowed_extensions'], true)) continue;
            $browserFiles[] = ['name' => $browserFile->getFilename(), 'url' => article_media_public_url((int) $browserOrdinal, $browserFile->getFilename())];
        }
        usort($browserFiles, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        $articleAssetBrowser[$browserOrdinal] = ['ordinal' => $browserOrdinal, 'article' => $articleNamesByOrdinal[$browserOrdinal] ?? 'Belum terhubung ke article', 'files' => $browserFiles];
    }
    uksort($articleAssetBrowser, static fn(string $a, string $b): int => (int) $b <=> (int) $a);
} elseif (article_media_uses_remote_storage()) {
    $command = "ssh -o BatchMode=yes -o ConnectTimeout=5 brix@72.61.215.175 'find /var/www/brix-asset/images/photos/articles -mindepth 2 -maxdepth 2 -type f -printf \"%P\\n\"' 2>/dev/null";
    $output = shell_exec($command);
    if (is_string($output)) {
        foreach (preg_split('/\R/', trim($output)) as $relative) {
            if (!preg_match('~^(\d+)/([^/]+)$~', $relative, $matches)) continue;
            $browserOrdinal = article_media_directory_name((int) $matches[1]);
            $filename = basename($matches[2]);
            if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), (array) get_article_media_config()['allowed_extensions'], true)) continue;
            $articleAssetBrowser[$browserOrdinal] ??= ['ordinal' => $browserOrdinal, 'article' => $articleNamesByOrdinal[$browserOrdinal] ?? 'Belum terhubung ke article', 'files' => []];
            $articleAssetBrowser[$browserOrdinal]['files'][] = ['name' => $filename, 'url' => article_media_public_url((int) $browserOrdinal, $filename)];
        }
        foreach ($articleAssetBrowser as &$browserFolder) usort($browserFolder['files'], static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        unset($browserFolder);
        uksort($articleAssetBrowser, static fn(string $a, string $b): int => (int) $b <=> (int) $a);
    }
}
if ($assetRoot !== false && $assetOrdinal !== '') {
    $selectedAssetFolder = realpath($assetRoot . DIRECTORY_SEPARATOR . $assetOrdinal);
    if ($selectedAssetFolder !== false && is_dir($selectedAssetFolder)) {
        foreach (new DirectoryIterator($selectedAssetFolder) as $assetEntry) {
            if (!$assetEntry->isFile()) continue;
            if (!in_array(strtolower($assetEntry->getExtension()), (array) get_article_media_config()['allowed_extensions'], true)) continue;
            $articleHeaderAssets[] = [
                'name' => $assetEntry->getFilename(),
                'url' => article_media_public_url((int) $assetOrdinal, $assetEntry->getFilename()),
            ];
        }
        usort($articleHeaderAssets, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    }
}

$writer = new MasterArticleWriter(get_database_config('lp'));
$articleErrors = [];
$articleSuccess = '';
$articleOld = [
    'msa_code' => '',
    'msa_title' => '',
    'msa_subtitle' => '',
    'msa_slug' => '',
    'msa_category' => '',
    'msa_date' => date('Y-m-d'),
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
            $_SESSION['master_article_success'] = (string) ($result['message'] ?? 'Article berhasil dibuat.');
            header('Location: /master-article', true, 302);
            exit;
        }

        $articleErrors[] = (string) ($result['message'] ?? 'Gagal membuat article.');
        $articleOld = array_merge($articleOld, is_array($result['old'] ?? null) ? $result['old'] : []);
        $articleOld['asset_ordinal'] = $assetOrdinal;
        $articleOld['head_header_existing'] = trim((string) ($_POST['head_header_existing'] ?? ''));
    }
}

$articlePageTitle = 'Create Article';
$articlePageDescription = 'Bawa flow article dari BRIX Admin ke UI panel dengan koneksi BRIX LP.';
$articleFormAction = '/master-article/create';
$articleFormMode = 'create';
$articleSubmitLabel = 'Create Article';
$articleBackHref = '/master-article';
$articleBlocksHtml = '';
$articleStorage = get_article_media_config();

require dirname(__DIR__, 2) . '/templates/master-article-editor.php';
