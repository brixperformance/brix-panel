<?php

declare(strict_types=1);

function ensure_page_session_timeout(int $timeoutSeconds = 900): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = time();
        return;
    }

    if ((time() - (int) $_SESSION['last_activity']) > $timeoutSeconds) {
        session_unset();
        session_destroy();
        header('Location: /login?timeout=1');
        exit();
    }

    $_SESSION['last_activity'] = time();
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function csrf_verify(string $token): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    $expected = (string) ($_SESSION['csrf_token'] ?? '');

    if ($expected === '' || $token === '') {
        return false;
    }

    return hash_equals($expected, $token);
}

function bootstrap_page(?string $controllerRelativePath = null, bool $enforceTimeout = true): array
{
    if ($enforceTimeout) {
        ensure_page_session_timeout();
    } elseif (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if ($controllerRelativePath === null || $controllerRelativePath === '') {
        return [];
    }

    return load_page_controller_scope($controllerRelativePath);
}

function load_page_controller_scope(string $controllerRelativePath): array
{
    $controllerPath = dirname(__DIR__, 2) . $controllerRelativePath;

    return (static function (string $__controllerPath): array
    {
        require $__controllerPath;
        $scope = get_defined_vars();
        unset($scope['__controllerPath']);
        return $scope;
    })($controllerPath);
}
