<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/configs/csrf.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($_SESSION['logged_in'])) {
    http_response_code(405);
    exit;
}

$ordinal = trim((string) ($_POST['ordinal'] ?? ''));
$oldName = basename(trim((string) ($_POST['old_name'] ?? '')));
$newName = basename(trim((string) ($_POST['new_name'] ?? '')));
$redirect = '/article-assets?ordinal=' . rawurlencode($ordinal);

if (!csrf_verify(trim((string) ($_POST['csrf_token'] ?? '')))) {
    header('Location: ' . $redirect . '&asset_error=' . rawurlencode('Your session expired. Please try again.'), true, 303);
    exit;
}

$config = get_article_media_config();
$allowed = array_map('strtolower', (array) ($config['allowed_extensions'] ?? []));
$remoteStorage = article_media_uses_remote_storage();
$directory = article_media_directory_name((int) $ordinal);
$validName = $newName !== ''
    && $newName !== '.'
    && $newName !== '..'
    && $newName === trim((string) ($_POST['new_name'] ?? ''))
    && preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]*$/', $newName)
    && strtolower(pathinfo($newName, PATHINFO_EXTENSION)) === strtolower(pathinfo($oldName, PATHINFO_EXTENSION))
    && in_array(strtolower(pathinfo($newName, PATHINFO_EXTENSION)), $allowed, true);

if ($remoteStorage && preg_match('/^\d{1,6}$/', $ordinal) && $oldName !== '' && $validName) {
    $folder = article_media_remote_path((int) $ordinal);
    $commands = ['test -f ' . escapeshellarg($folder . '/' . $oldName), 'test ! -e ' . escapeshellarg($folder . '/' . $newName), 'mv ' . escapeshellarg($folder . '/' . $oldName) . ' ' . escapeshellarg($folder . '/' . $newName)];
    $oldVariant = pathinfo($oldName, PATHINFO_FILENAME) . '.webp';
    $newVariant = pathinfo($newName, PATHINFO_FILENAME) . '.webp';
    foreach (['medium', 'thumb'] as $variantFolder) {
        $from = $folder . '/' . $variantFolder . '/' . $oldVariant;
        $to = $folder . '/' . $variantFolder . '/' . $newVariant;
        $commands[] = 'if test -f ' . escapeshellarg($from) . '; then mv ' . escapeshellarg($from) . ' ' . escapeshellarg($to) . '; fi';
    }
    $key = article_media_remote_command(implode(' && ', $commands)) ? 'asset_saved' : 'asset_error';
    $message = $key === 'asset_saved' ? $newName : 'The remote asset could not be renamed.';
    header('Location: ' . $redirect . '&' . $key . '=' . rawurlencode($message), true, 303);
    exit;
}
$root = realpath((string) ($config['root'] ?? ''));
if ($root === false || !is_readable($root)) {
    $fallback = realpath(dirname(__DIR__, 4) . '/brix-prd/assets/images/photos/articles');
    $root = $fallback !== false ? $fallback : false;
}

if (!preg_match('/^\d{1,6}$/', $ordinal) || $oldName === '' || !$validName || $root === false) {
    header('Location: ' . $redirect . '&asset_error=' . rawurlencode('The new filename is invalid.'), true, 303);
    exit;
}

$folder = realpath($root . DIRECTORY_SEPARATOR . $directory);
$source = $folder !== false ? realpath($folder . DIRECTORY_SEPARATOR . $oldName) : false;
$target = $folder !== false ? $folder . DIRECTORY_SEPARATOR . $newName : '';
$folderPrefix = $folder !== false ? rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : '';

if ($source === false || !is_file($source) || !str_starts_with($source, $folderPrefix)) {
    $message = 'The original asset could not be found.';
} elseif (strcasecmp($oldName, $newName) !== 0 && file_exists($target)) {
    $message = 'An asset with that filename already exists.';
} elseif ($oldName === $newName) {
    $message = 'No filename changes were made.';
} elseif (!@rename($source, $target)) {
    $message = 'The asset folder is not writable or the rename failed.';
} else {
    $oldVariant = pathinfo($oldName, PATHINFO_FILENAME) . '.webp';
    $newVariant = pathinfo($newName, PATHINFO_FILENAME) . '.webp';
    foreach (['medium', 'thumb'] as $variantFolder) {
        $variantSource = $folder . DIRECTORY_SEPARATOR . $variantFolder . DIRECTORY_SEPARATOR . $oldVariant;
        $variantTarget = $folder . DIRECTORY_SEPARATOR . $variantFolder . DIRECTORY_SEPARATOR . $newVariant;
        if ($oldVariant !== $newVariant && is_file($variantSource) && !file_exists($variantTarget)) {
            @rename($variantSource, $variantTarget);
        }
    }
    header('Location: ' . $redirect . '&asset_saved=' . rawurlencode($newName), true, 303);
    exit;
}

header('Location: ' . $redirect . '&asset_error=' . rawurlencode($message), true, 303);
exit;
