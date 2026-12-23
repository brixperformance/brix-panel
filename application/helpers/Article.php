<?php

declare(strict_types=1);

require_once __DIR__ . '/../configs/article_media.php';

// Updates keep filenames within the article's existing media directory.
function article_editor_folders(array $articleNamesByOrdinal, ?string $folder = null): array
{
    $assetRoot = realpath((string) get_article_media_config()['root']);
    $articleAssetBrowser = [];
    if ($assetRoot !== false && is_readable($assetRoot)) {
        foreach (new DirectoryIterator($assetRoot) as $browserFolder) {
            if (!$browserFolder->isDir() || $browserFolder->isDot() || !preg_match('/^\d+$/', $browserFolder->getFilename())) {
                continue;
            }
            $browserOrdinal = article_media_directory_name((int) $browserFolder->getFilename());
            if ($folder !== null && $folder !== $browserOrdinal) {
                continue;
            }
            if (!$browserFolder->isReadable()) {
                continue;
            }
            $browserFiles = [];
            foreach (new DirectoryIterator($browserFolder->getPathname()) as $browserFile) {
                if (!$browserFile->isFile() || !in_array(strtolower($browserFile->getExtension()), (array) get_article_media_config()['allowed_extensions'], true)) {
                    continue;
                }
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
                if (!preg_match('~^(\d+)/([^/]+)$~', $relative, $matches)) {
                    continue;
                }
                $browserOrdinal = article_media_directory_name((int) $matches[1]);
                if ($folder !== null && $folder !== $browserOrdinal) {
                    continue;
                }
                $filename = basename($matches[2]);
                if (!in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), (array) get_article_media_config()['allowed_extensions'], true)) {
                    continue;
                }
                $articleAssetBrowser[$browserOrdinal] ??= ['ordinal' => $browserOrdinal, 'article' => $articleNamesByOrdinal[$browserOrdinal] ?? 'Belum terhubung ke article', 'files' => []];
                $articleAssetBrowser[$browserOrdinal]['files'][] = ['name' => $filename, 'url' => article_media_public_url((int) $browserOrdinal, $filename)];
            }
            foreach ($articleAssetBrowser as &$browserFolder) usort($browserFolder['files'], static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
            unset($browserFolder);
            uksort($articleAssetBrowser, static fn(string $a, string $b): int => (int) $b <=> (int) $a);
        }
    }
    return $articleAssetBrowser;
}
