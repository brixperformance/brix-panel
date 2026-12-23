<?php

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/Session.php';
require_once __DIR__ . '/../../configs/database.php';

header('Content-Type: application/json; charset=UTF-8');

function article_status_response(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    article_status_response(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

if (empty($_SESSION['logged_in'])) {
    article_status_response(401, ['ok' => false, 'message' => 'Session expired. Please sign in again.']);
}

if (!csrf_verify(trim((string) ($_POST['csrf_token'] ?? '')))) {
    article_status_response(419, ['ok' => false, 'message' => 'Invalid CSRF token. Please refresh the page.']);
}

$code = strtoupper(trim((string) ($_POST['code'] ?? '')));
$status = strtoupper(trim((string) ($_POST['status'] ?? '')));

if (!preg_match('/^[A-Z0-9]{2,20}$/', $code)) {
    article_status_response(422, ['ok' => false, 'message' => 'Invalid article code.']);
}

if (!in_array($status, ['Y', 'N'], true)) {
    article_status_response(422, ['ok' => false, 'message' => 'Invalid article status.']);
}

try {
    $pdo = get_lp_pdo();
    $exists = $pdo->prepare('SELECT 1 FROM ms_article_head WHERE mah_id = ? LIMIT 1');
    $exists->execute([$code]);

    if (!$exists->fetchColumn()) {
        article_status_response(404, ['ok' => false, 'message' => 'Article not found.']);
    }

    $update = $pdo->prepare('UPDATE ms_article_head SET mah_status = ?, mah_update_date = NOW() WHERE mah_id = ? LIMIT 1');
    $update->execute([$status, $code]);

    article_status_response(200, [
        'ok' => true,
        'status' => $status,
        'label' => $status === 'Y' ? 'Active' : 'Inactive',
    ]);
} catch (Throwable $exception) {
    error_log('Master article status update failed: ' . $exception->getMessage());
    article_status_response(500, ['ok' => false, 'message' => 'Failed to update article status.']);
}
