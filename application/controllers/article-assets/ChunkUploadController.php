<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/helpers/Session.php';

header('Content-Type: application/json; charset=UTF-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['logged_in'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Authentication required.']);
    exit;
}
if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Session expired.']);
    exit;
}

$ordinal = trim((string) ($_POST['ordinal'] ?? ''));
$config = get_article_media_config();
$root = realpath((string) ($config['root'] ?? ''));
$remoteStorage = article_media_uses_remote_storage();
$operation = (string) ($_POST['operation'] ?? 'upload');
if (!preg_match('/^\d{1,6}$/', $ordinal) || (int) $ordinal < 1 || (!$remoteStorage && ($root === false || !is_writable($root)))) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Invalid or unwritable asset folder.']);
    exit;
}

$folder = $remoteStorage ? article_media_remote_path((int) $ordinal) : $root . DIRECTORY_SEPARATOR . article_media_directory_name((int) $ordinal);
$folderReady = $remoteStorage
    ? article_media_remote_command('mkdir -p ' . escapeshellarg($folder) . ' && chmod 0777 ' . escapeshellarg($folder))
    : (is_dir($folder) || mkdir($folder, 0777, true));
if (!$remoteStorage && $folderReady) {
    @chmod($folder, 0777);
    $folderReady = is_writable($folder);
}
if (!$folderReady) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'The asset folder is not writable by the upload process.']);
    exit;
}
if (($_POST['action'] ?? '') === 'create') {
    echo json_encode(['ok' => true]);
    exit;
}

$uploadId = (string) ($_POST['upload_id'] ?? '');
$filename = basename((string) ($_POST['filename'] ?? ''));
$oldName = basename((string) ($_POST['old_name'] ?? ''));
$variant = (string) ($_POST['variant'] ?? 'original');
$chunkIndex = filter_var($_POST['chunk_index'] ?? null, FILTER_VALIDATE_INT);
$chunkTotal = filter_var($_POST['chunk_total'] ?? null, FILTER_VALIDATE_INT);
$chunk = $_FILES['chunk'] ?? null;
if (!preg_match('/^[a-f0-9]{24,64}$/', $uploadId) || !in_array($operation, ['upload', 'replace'], true)
    || !in_array($variant, ['original', 'medium', 'thumb'], true)
    || $filename === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]*$/', $filename) || $chunkIndex === false || $chunkTotal === false || $chunkIndex < 0 || $chunkTotal < 1 || $chunkIndex >= $chunkTotal
    || !is_array($chunk) || ($chunk['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Invalid upload chunk.']);
    exit;
}

$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$allowed = $variant === 'original' ? (array) ($config['allowed_extensions'] ?? []) : ['webp'];
if (!in_array($extension, $allowed, true)) {
    http_response_code(415);
    echo json_encode(['ok' => false, 'message' => 'Unsupported image format.']);
    exit;
}

if ($operation === 'replace') {
    $oldExtension = strtolower(pathinfo($oldName, PATHINFO_EXTENSION));
    $expectedFilename = $variant === 'original'
        ? $oldName
        : pathinfo($oldName, PATHINFO_FILENAME) . '.webp';
    if ($oldName === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]*$/', $oldName)
        || !in_array($oldExtension, (array) ($config['allowed_extensions'] ?? []), true)
        || $filename !== $expectedFilename) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Invalid replacement target.']);
        exit;
    }
}

$temp = sys_get_temp_dir() . '/brix-asset-' . hash('sha256', session_id() . '|' . $uploadId . '|' . $variant . '|' . $filename);
if ($chunkIndex === 0) {
    @unlink($temp);
}
$input = fopen((string) $chunk['tmp_name'], 'rb');
$output = fopen($temp, 'ab');
if ($input === false || $output === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Could not write upload chunk.']);
    exit;
}
stream_copy_to_stream($input, $output);
fclose($input);
fclose($output);

if ((int) @filesize($temp) > 25 * 1024 * 1024) {
    @unlink($temp);
    http_response_code(413);
    echo json_encode(['ok' => false, 'message' => 'The uploaded image exceeds the 25 MB limit.']);
    exit;
}

if ($chunkIndex + 1 === $chunkTotal) {
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
        @unlink($temp);
        http_response_code(415);
        echo json_encode(['ok' => false, 'message' => 'Uploaded content is not a valid image.']);
        exit;
    }
    $replaceStage = $folder . DIRECTORY_SEPARATOR . '.replace-' . $uploadId;
    $targetFolder = $operation === 'replace'
        ? $replaceStage . DIRECTORY_SEPARATOR . $variant
        : ($variant === 'original' ? $folder : $folder . DIRECTORY_SEPARATOR . $variant);
    if (!$remoteStorage && !is_dir($targetFolder) && !mkdir($targetFolder, 0775, true) && !is_dir($targetFolder)) {
        @unlink($temp);
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Could not prepare the upload directory.']);
        exit;
    }
    if (!$remoteStorage) {
        @chmod($targetFolder, 0777);
    }
    $target = $targetFolder . DIRECTORY_SEPARATOR . $filename;
    if ($operation === 'upload' && !$remoteStorage && file_exists($target)) {
        @unlink($temp);
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => $filename . ' already exists.']);
        exit;
    }
    $remoteGuard = $operation === 'upload' ? 'test ! -e ' . escapeshellarg($target) . ' && ' : '';
    $saved = $remoteStorage
        ? article_media_remote_command('mkdir -p ' . escapeshellarg($targetFolder) . ' && chmod 0777 ' . escapeshellarg($targetFolder) . ' && ' . $remoteGuard . 'cat > ' . escapeshellarg($target), $temp)
        : rename($temp, $target);
    if (!$saved) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Could not finalize uploaded asset.']);
        exit;
    }
    if ($remoteStorage) {
        @unlink($temp);
    } else {
        chmod($target, 0664);
    }
}

echo json_encode(['ok' => true, 'complete' => $chunkIndex + 1 === $chunkTotal]);
