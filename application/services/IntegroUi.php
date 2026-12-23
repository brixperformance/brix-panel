<?php

declare(strict_types=1);

require_once __DIR__ . '/../configs/env_loader.php';

function integro_ui_manifest(): array
{
    $manifest = json_decode((string) @file_get_contents(__DIR__ . '/../configs/integro-ui.lock.json'), true);
    $version = $manifest['version'] ?? '';
    if (!is_string($version) || !preg_match('/^\d+\.\d+\.\d+$/D', $version) || !is_array($manifest['integrity'] ?? null)) {
        throw new RuntimeException('Invalid UI release.');
    }

    return $manifest;
}

function integro_ui_signature(string $secret, string $project, string $origin, string $version, string $expires, string $file): string
{
    $message = implode("\n", ['integro-ui-v1', $project, $origin, $version, $expires, $file]);
    return hash_hmac('sha256', $message, hex2bin($secret));
}

function integro_ui_config(): array
{
    if (PHP_SAPI === 'cli-server' && defined('BRIX_LOCAL_UI_ORIGIN')) {
        return [
            'project' => 'brix-local',
            'origin' => BRIX_LOCAL_UI_ORIGIN,
            'host' => '',
            'secret' => $_SESSION['local_ui_key'] ??= bin2hex(random_bytes(32)),
        ];
    }

    $configPath = getenv('INTEGRO_UI_CONFIG') ?: '/etc/integro-ui/brix-panel.json';
    $config = json_decode((string) @file_get_contents($configPath), true);
    $project = $config['project'] ?? '';
    $origin = $config['origin'] ?? '';
    $secret = $config['secret'] ?? '';
    $host = 'https://ui.integro.id';
    $localPort = getenv('INTEGRO_UI_LOCAL_PORT');
    if (PHP_SAPI === 'cli-server' && $localPort && ctype_digit($localPort)) {
        $host = 'http://127.0.0.1:' . (int) $localPort;
    }

    if (!is_string($project) || !preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $project)
        || !is_string($origin) || !preg_match('~^(https://[a-z0-9.-]+|http://(?:localhost|127\.0\.0\.1))(?::[0-9]{1,5})?$~D', $origin)
        || !is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D', $secret)) {
        throw new RuntimeException('Missing or invalid UI project configuration.');
    }

    return compact('project', 'origin', 'host', 'secret');
}

function integro_ui_assets(bool $editor): array
{
    $manifest = integro_ui_manifest();
    $version = $manifest['version'];
    ['project' => $project, 'origin' => $origin, 'host' => $host, 'secret' => $secret] = integro_ui_config();
    $styles = ['integro.css'];
    $scripts = [];
    if (!empty($_SESSION['logged_in'])) {
        $styles = ['integro.css', 'admin.css', 'extended.css'];
        $scripts = ['integro.js', 'admin.js', 'workflows.js', 'extended.js'];
        if ($editor) {
            array_unshift($styles, 'vendor/quill/quill.core.css');
            array_unshift($scripts, 'vendor/quill/quill.js');
        }
    }

    // Reuse browser cache across nearby page loads without extending the five-minute limit.
    $expires = (string) (intdiv(time(), 60) * 60 + 300);
    $assets = [];
    foreach (array_merge($styles, $scripts) as $file) {
        $integrity = $manifest['integrity'][$file] ?? '';
        if (!is_string($integrity) || !preg_match('~^sha384-[A-Za-z0-9+/]{64}$~D', $integrity)) {
            throw new RuntimeException('Missing UI asset integrity.');
        }
        $signature = integro_ui_signature($secret, $project, $origin, $version, $expires, $file);
        $assets[$file] = [
            'url' => "{$host}/signed/{$project}/{$version}/{$expires}/{$signature}/{$file}",
            'integrity' => $integrity,
        ];
    }

    return compact('styles', 'scripts', 'assets');
}

function serve_local_ui_asset(string $path): never
{
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    if (PHP_SAPI !== 'cli-server' || !defined('BRIX_LOCAL_UI_ORIGIN')
        || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
        || !preg_match('~^/signed/brix-local/(\d+\.\d+\.\d+)/(\d{10})/([a-f0-9]{64})/([a-zA-Z0-9._/-]{1,128})$~D', $path, $parts)) {
        http_response_code(404);
        exit;
    }

    [, $version, $expires, $signature, $file] = $parts;
    session_start(['read_and_close' => true, 'cache_limiter' => '']);
    $secret = $_SESSION['local_ui_key'] ?? '';
    // The font URL is relative to integro.css and inherits its signature.
    $scope = $file === 'fonts/Geist-VariableFont_wght.ttf' ? 'integro.css' : $file;
    if (!$secret || (int) $expires <= time() || (int) $expires > time() + 330
        || !hash_equals(integro_ui_signature($secret, 'brix-local', BRIX_LOCAL_UI_ORIGIN, $version, $expires, $scope), $signature)) {
        http_response_code(403);
        exit;
    }

    $manifest = integro_ui_manifest();
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'ttf' => 'font/ttf'];
    $type = $types[pathinfo($file, PATHINFO_EXTENSION)] ?? null;
    if (!$type || str_contains($file, '..') || $version !== $manifest['version'] || !isset($manifest['integrity'][$file])) {
        http_response_code(404);
        exit;
    }

    $root = dirname(__DIR__, 4) . '/integro/integro-web-ui/ui';
    $content = @file_get_contents($root . '/' . $file);
    if ($content === false || $manifest['integrity'][$file] !== 'sha384-' . base64_encode(hash('sha384', $content, true))) {
        error_log('Check the local Integro UI checkout and integro-ui.lock.json for ' . $file);
        http_response_code(503);
        exit;
    }
    header('Content-Type: ' . $type);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo $content;
    }
    exit;
}
