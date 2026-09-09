<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/configs/article_media.php';

$ordinal = trim((string) ($_GET['ordinal'] ?? ''));
$filename = basename(trim((string) ($_GET['file'] ?? '')));
if (!preg_match('/^\d{1,6}$/', $ordinal) || $filename === '') {
    http_response_code(400);
    exit;
}

$config = get_article_media_config();
if (article_media_uses_remote_storage()) {
    header('Cache-Control: public, max-age=86400');
    header('Location: ' . article_media_public_url((int) $ordinal, $filename), true, 302);
    exit;
}
$root = realpath((string) ($config['root'] ?? ''));
if ($root === false || !is_readable($root)) {
    $fallback = realpath(dirname(__DIR__, 4) . '/brix-prd/assets/images/photos/articles');
    $root = $fallback !== false && is_readable($fallback) ? $fallback : false;
}

$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
if ($root === false || !in_array($extension, (array) ($config['allowed_extensions'] ?? []), true)) {
    http_response_code(404);
    exit;
}

$directory = article_media_directory_name((int) $ordinal);
$source = realpath($root . DIRECTORY_SEPARATOR . $directory . DIRECTORY_SEPARATOR . $filename);
$allowedPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $directory . DIRECTORY_SEPARATOR;
if ($source === false || !is_file($source) || !str_starts_with($source, $allowedPrefix)) {
    http_response_code(404);
    exit;
}

if (!extension_loaded('gd')) {
    header('Cache-Control: public, max-age=86400');
    header('Location: ' . article_media_public_url((int) $ordinal, $filename), true, 302);
    exit;
}

$cacheDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'brix-article-thumbnails';
if (!is_dir($cacheDirectory)) {
    @mkdir($cacheDirectory, 0775, true);
}
$cacheKey = hash('sha256', 'v2|' . $source . '|' . filemtime($source) . '|' . filesize($source));
$cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . $cacheKey . '.jpg';

if (!is_file($cacheFile)) {
    $imageData = @file_get_contents($source);
    $sourceImage = is_string($imageData) ? @imagecreatefromstring($imageData) : false;
    if ($sourceImage === false) {
        http_response_code(415);
        exit;
    }

    $sourceWidth = imagesx($sourceImage);
    $sourceHeight = imagesy($sourceImage);
    $targetWidth = 640;
    $targetHeight = 360;
    $scale = min($targetWidth / max(1, $sourceWidth), $targetHeight / max(1, $sourceHeight));
    $renderWidth = max(1, (int) round($sourceWidth * $scale));
    $renderHeight = max(1, (int) round($sourceHeight * $scale));
    $renderX = (int) floor(($targetWidth - $renderWidth) / 2);
    $renderY = (int) floor(($targetHeight - $renderHeight) / 2);

    $thumbnail = imagecreatetruecolor($targetWidth, $targetHeight);
    $background = imagecolorallocate($thumbnail, 238, 242, 248);
    imagefill($thumbnail, 0, 0, $background);
    imagecopyresampled($thumbnail, $sourceImage, $renderX, $renderY, 0, 0, $renderWidth, $renderHeight, $sourceWidth, $sourceHeight);
    imagejpeg($thumbnail, $cacheFile, 78);
    imagedestroy($thumbnail);
    imagedestroy($sourceImage);
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . (string) filesize($cacheFile));
header('Cache-Control: public, max-age=2592000, immutable');
readfile($cacheFile);
exit;
