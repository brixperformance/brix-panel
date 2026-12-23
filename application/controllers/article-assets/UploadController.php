<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/helpers/Session.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($_SESSION['logged_in'])) {
    http_response_code(405);
    exit;
}

$ordinal = trim((string) ($_POST['ordinal'] ?? ''));
$redirect = '/article-assets' . (preg_match('/^\d{1,6}$/', $ordinal) ? '?ordinal=' . rawurlencode($ordinal) : '');

function article_asset_upload_redirect(string $url, string $key, string $message): never
{
    header('Location: ' . $url . (str_contains($url, '?') ? '&' : '?') . $key . '=' . rawurlencode($message), true, 303);
    exit;
}

if (!csrf_verify(trim((string) ($_POST['csrf_token'] ?? '')))) {
    article_asset_upload_redirect($redirect, 'asset_error', 'Your session expired. Please try again.');
}
if (!preg_match('/^\d{1,6}$/', $ordinal) || (int) $ordinal < 1) {
    article_asset_upload_redirect('/article-assets', 'asset_error', 'Use a valid numeric ordinal.');
}

$config = get_article_media_config();
$root = realpath((string) ($config['root'] ?? ''));
if ($root === false || !is_dir($root) || !is_writable($root)) {
    article_asset_upload_redirect($redirect, 'asset_error', 'The article asset directory is not writable.');
}

$directory = article_media_directory_name((int) $ordinal);
$folder = $root . DIRECTORY_SEPARATOR . $directory;
if (!is_dir($folder) && !mkdir($folder, 0775, true)) {
    article_asset_upload_redirect('/article-assets', 'asset_error', 'The asset folder could not be created.');
}
@chmod($folder, 0777);
if (!is_writable($folder)) {
    article_asset_upload_redirect($redirect, 'asset_error', 'The article asset folder is not writable.');
}

$uploads = $_FILES['assets'] ?? null;
$uploaded = 0;
$errors = [];
$allowedExtensions = array_map('strtolower', (array) ($config['allowed_extensions'] ?? []));
$allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

if (is_array($uploads) && is_array($uploads['name'] ?? null)) {
    foreach ($uploads['name'] as $index => $originalName) {
        $error = (int) ($uploads['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            $errors[] = basename((string) $originalName) . ' failed to upload.';
            continue;
        }

        $name = basename(trim((string) $originalName));
        $tmp = (string) ($uploads['tmp_name'][$index] ?? '');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = is_file($tmp) ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : false;
        if ($name === '' || !in_array($extension, $allowedExtensions, true) || !in_array($mime, $allowedMime, true)) {
            $errors[] = ($name ?: 'File') . ' is not a supported image.';
            continue;
        }
        if ((int) ($uploads['size'][$index] ?? 0) > 25 * 1024 * 1024) {
            $errors[] = $name . ' exceeds the 25 MB limit.';
            continue;
        }

        $safeBase = preg_replace('/[^A-Za-z0-9._ -]+/', '-', pathinfo($name, PATHINFO_FILENAME)) ?: 'asset';
        $safeName = trim($safeBase, '. -_') . '.' . $extension;
        $target = $folder . DIRECTORY_SEPARATOR . $safeName;
        if (file_exists($target)) {
            $errors[] = $safeName . ' already exists.';
            continue;
        }
        if (!is_uploaded_file($tmp) || !move_uploaded_file($tmp, $target)) {
            $errors[] = $safeName . ' could not be saved.';
            continue;
        }
        chmod($target, 0664);
        $uploaded++;
    }
}

$message = $uploaded > 0 ? $uploaded . ' asset(s) uploaded.' : 'Asset folder ' . $directory . ' created.';
if ($errors) {
    $message .= ' ' . implode(' ', $errors);
}
article_asset_upload_redirect('/article-assets?ordinal=' . rawurlencode($directory), $errors ? 'asset_warning' : 'asset_saved', $message);
