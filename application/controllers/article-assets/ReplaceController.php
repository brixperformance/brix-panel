<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/configs/article_media.php';
require_once dirname(__DIR__, 2) . '/helpers/Session.php';
require_once dirname(__DIR__, 2) . '/configs/database.php';

header('Content-Type: application/json; charset=UTF-8');

function article_asset_replace_response(int $status, bool $ok, string $message): never
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message]);
    exit;
}

function article_asset_remove_tree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }

    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
        if ($item->isDir() && !$item->isLink()) {
            article_asset_remove_tree($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($path);
}

function article_asset_mark_article_updated(int $ordinal): void
{
    try {
        $statement = get_lp_pdo()->prepare(
            'UPDATE ms_article_head SET mah_update_date = CURRENT_TIMESTAMP WHERE mah_legacy_ordinal = :ordinal'
        );
        $statement->execute([':ordinal' => $ordinal]);
    } catch (Throwable $exception) {
        error_log('Article asset cache version update failed: ' . $exception->getMessage());
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['logged_in'])) {
    article_asset_replace_response(401, false, 'Authentication required.');
}
if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
    article_asset_replace_response(403, false, 'Session expired.');
}

$ordinal = trim((string) ($_POST['ordinal'] ?? ''));
$oldName = basename(trim((string) ($_POST['old_name'] ?? '')));
$uploadId = trim((string) ($_POST['upload_id'] ?? ''));
$config = get_article_media_config();
$allowed = array_map('strtolower', (array) ($config['allowed_extensions'] ?? []));
$extension = strtolower(pathinfo($oldName, PATHINFO_EXTENSION));

if (!preg_match('/^\d{1,6}$/', $ordinal) || (int) $ordinal < 1
    || !preg_match('/^[a-f0-9]{24,64}$/', $uploadId)
    || $oldName === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]*$/', $oldName)
    || !in_array($extension, $allowed, true)) {
    article_asset_replace_response(422, false, 'Invalid replacement request.');
}

$variantName = pathinfo($oldName, PATHINFO_FILENAME) . '.webp';
$remoteStorage = article_media_uses_remote_storage();

if ($remoteStorage) {
    $folder = article_media_remote_path((int) $ordinal);
    $stage = $folder . '/.replace-' . $uploadId;
    $backup = $folder . '/.replace-backup-' . $uploadId;
    $originalStage = $stage . '/original/' . $oldName;
    $mediumStage = $stage . '/medium/' . $variantName;
    $thumbStage = $stage . '/thumb/' . $variantName;
    $originalTarget = $folder . '/' . $oldName;
    $mediumTarget = $folder . '/medium/' . $variantName;
    $thumbTarget = $folder . '/thumb/' . $variantName;

    $command = implode(' ', [
        'set -e;',
        'test -f', escapeshellarg($originalTarget) . ';',
        'test -f', escapeshellarg($originalStage) . ';',
        'test -f', escapeshellarg($mediumStage) . ';',
        'test -f', escapeshellarg($thumbStage) . ';',
        'rm -rf', escapeshellarg($backup) . ';',
        'mkdir -p', escapeshellarg($backup), escapeshellarg($folder . '/medium'), escapeshellarg($folder . '/thumb') . ';',
        'cp -p', escapeshellarg($originalTarget), escapeshellarg($backup . '/original') . ';',
        'if test -f', escapeshellarg($mediumTarget) . '; then cp -p', escapeshellarg($mediumTarget), escapeshellarg($backup . '/medium') . '; else touch', escapeshellarg($backup . '/medium.missing') . '; fi;',
        'if test -f', escapeshellarg($thumbTarget) . '; then cp -p', escapeshellarg($thumbTarget), escapeshellarg($backup . '/thumb') . '; else touch', escapeshellarg($backup . '/thumb.missing') . '; fi;',
        'if mv -f', escapeshellarg($mediumStage), escapeshellarg($mediumTarget),
        '&& mv -f', escapeshellarg($thumbStage), escapeshellarg($thumbTarget),
        '&& mv -f', escapeshellarg($originalStage), escapeshellarg($originalTarget) . '; then',
        'chmod 0664', escapeshellarg($originalTarget), escapeshellarg($mediumTarget), escapeshellarg($thumbTarget), '2>/dev/null || true;',
        'rm -rf', escapeshellarg($backup), escapeshellarg($stage), '|| true;',
        'else',
        'cp -p', escapeshellarg($backup . '/original'), escapeshellarg($originalTarget) . ';',
        'if test -f', escapeshellarg($backup . '/medium.missing') . '; then rm -f', escapeshellarg($mediumTarget) . '; else cp -p', escapeshellarg($backup . '/medium'), escapeshellarg($mediumTarget) . '; fi;',
        'if test -f', escapeshellarg($backup . '/thumb.missing') . '; then rm -f', escapeshellarg($thumbTarget) . '; else cp -p', escapeshellarg($backup . '/thumb'), escapeshellarg($thumbTarget) . '; fi;',
        'rm -rf', escapeshellarg($backup), escapeshellarg($stage) . ';',
        'exit 1;',
        'fi',
    ]);

    if (!article_media_remote_command($command)) {
        article_asset_replace_response(500, false, 'The remote image could not be replaced. The original was preserved.');
    }
    article_asset_mark_article_updated((int) $ordinal);
    article_asset_replace_response(200, true, 'Image replaced successfully.');
}

$root = realpath((string) ($config['root'] ?? ''));
if ($root === false || !is_dir($root) || !is_writable($root)) {
    article_asset_replace_response(500, false, 'The article asset directory is not writable.');
}

$directory = article_media_directory_name((int) $ordinal);
$folder = realpath($root . DIRECTORY_SEPARATOR . $directory);
$rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
if ($folder === false || !is_dir($folder) || !str_starts_with($folder . DIRECTORY_SEPARATOR, $rootPrefix)) {
    article_asset_replace_response(404, false, 'The article asset folder was not found.');
}

$stage = $folder . DIRECTORY_SEPARATOR . '.replace-' . $uploadId;
$backup = $folder . DIRECTORY_SEPARATOR . '.replace-backup-' . $uploadId;
$originalStage = $stage . DIRECTORY_SEPARATOR . 'original' . DIRECTORY_SEPARATOR . $oldName;
$mediumStage = $stage . DIRECTORY_SEPARATOR . 'medium' . DIRECTORY_SEPARATOR . $variantName;
$thumbStage = $stage . DIRECTORY_SEPARATOR . 'thumb' . DIRECTORY_SEPARATOR . $variantName;
$originalTarget = $folder . DIRECTORY_SEPARATOR . $oldName;
$mediumFolder = $folder . DIRECTORY_SEPARATOR . 'medium';
$thumbFolder = $folder . DIRECTORY_SEPARATOR . 'thumb';
$mediumTarget = $mediumFolder . DIRECTORY_SEPARATOR . $variantName;
$thumbTarget = $thumbFolder . DIRECTORY_SEPARATOR . $variantName;

if (!is_file($originalTarget) || !is_file($originalStage) || !is_file($mediumStage) || !is_file($thumbStage)) {
    article_asset_remove_tree($stage);
    article_asset_replace_response(409, false, 'The replacement upload is incomplete. The original was preserved.');
}
if ((!is_dir($mediumFolder) && !mkdir($mediumFolder, 0775, true))
    || (!is_dir($thumbFolder) && !mkdir($thumbFolder, 0775, true))
    || (!mkdir($backup, 0775, true) && !is_dir($backup))) {
    article_asset_remove_tree($stage);
    article_asset_replace_response(500, false, 'Could not prepare the replacement. The original was preserved.');
}

$hadMedium = is_file($mediumTarget);
$hadThumb = is_file($thumbTarget);
$backupReady = copy($originalTarget, $backup . DIRECTORY_SEPARATOR . 'original')
    && (!$hadMedium || copy($mediumTarget, $backup . DIRECTORY_SEPARATOR . 'medium'))
    && (!$hadThumb || copy($thumbTarget, $backup . DIRECTORY_SEPARATOR . 'thumb'));

if (!$backupReady) {
    article_asset_remove_tree($backup);
    article_asset_remove_tree($stage);
    article_asset_replace_response(500, false, 'Could not back up the existing image. Nothing was changed.');
}

$saved = @rename($mediumStage, $mediumTarget)
    && @rename($thumbStage, $thumbTarget)
    && @rename($originalStage, $originalTarget);

if (!$saved) {
    @copy($backup . DIRECTORY_SEPARATOR . 'original', $originalTarget);
    $hadMedium ? @copy($backup . DIRECTORY_SEPARATOR . 'medium', $mediumTarget) : @unlink($mediumTarget);
    $hadThumb ? @copy($backup . DIRECTORY_SEPARATOR . 'thumb', $thumbTarget) : @unlink($thumbTarget);
    article_asset_remove_tree($backup);
    article_asset_remove_tree($stage);
    article_asset_replace_response(500, false, 'The image could not be replaced. The original was restored.');
}

@chmod($originalTarget, 0664);
@chmod($mediumTarget, 0664);
@chmod($thumbTarget, 0664);
article_asset_remove_tree($backup);
article_asset_remove_tree($stage);
article_asset_mark_article_updated((int) $ordinal);
article_asset_replace_response(200, true, 'Image replaced successfully.');
