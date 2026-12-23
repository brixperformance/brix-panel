<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$errorMessage = isset($_SESSION['error']) ? (string) $_SESSION['error'] : null;
unset($_SESSION['error']);

$demoMode = !is_file(BASE_PATH . '/.env');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>Login - BRIX Admin</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>
    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu panel panel-login">
    <main class="iu-card iu-stack">
        <img src="/assets/images/logos/logo-brix.svg" alt="BRIX" width="90">
        <div><h1 class="page-title">Sign in</h1><span class="iu-muted">BRIX administration panel</span></div>
        <?php if (isset($_GET['timeout'])): ?>
            <div class="alert alert-warning" role="alert">
                Your session expired because of inactivity. Please sign in again.
            </div>
        <?php endif; ?>

        <?php if ($demoMode): ?>
            <div class="alert alert-info" role="alert">
                Database is not configured yet. Demo login: <strong>admin</strong> / <strong>admin123</strong>.
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($errorMessage, ENT_QUOTES) ?>
            </div>
        <?php endif; ?>

        <form action="/login" method="post" class="iu-stack">
            <div class="mb-3">
                <label class="form-label" for="username">Username</label>
                <input id="username" class="iu-input" type="text" autocomplete="username" name="username" placeholder="Enter your username" required autofocus>
            </div>
            <div class="mb-2">
                <label class="form-label" for="password">Password</label>
                <input id="password" class="iu-input" type="password" autocomplete="current-password" name="password" placeholder="Enter your password" required>
            </div>
            <div class="form-footer">
                <button type="submit" class="iu-btn iu-primary w-100">Sign in</button>
            </div>
        </form>
    </main>
</body>
</html>
