<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/configs/billing_pdo.php';
require_once dirname(__DIR__) . '/configs/shop_pdo.php';

function billing_esc(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function billing_money(mixed $value): string
{
    return 'Rp' . number_format((float) $value, 0, ',', '.');
}

function billing_actor_id(): string
{
    return mb_substr((string) ($_SESSION['user_id'] ?? $_SESSION['username'] ?? 'system'), 0, 120);
}

function billing_actor_name(): string
{
    return mb_substr((string) ($_SESSION['username'] ?? 'System'), 0, 160);
}

function billing_require_access(string $scope = 'billing'): void
{
    $envName = $scope === 'accounting' ? 'BILLING_ACCOUNTING_USERS' : 'BILLING_ALLOWED_USERS';
    $configured = trim((string) (getenv($envName) ?: ''));
    if ($configured === '') return;
    $allowed = array_values(array_filter(array_map('trim', explode(',', mb_strtolower($configured)))));
    $username = mb_strtolower(trim((string) ($_SESSION['username'] ?? '')));
    if ($username === '' || !in_array($username, $allowed, true)) {
        http_response_code(403);
        echo 'You do not have permission to access this BRIX Billing area.';
        exit;
    }
}

function billing_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value !== '') {
            return mb_substr(trim(explode(',', $value)[0]), 0, 64);
        }
    }
    return '';
}

function billing_audit(PDO $pdo, string $action, string $entityType, string|int|null $entityId = null, ?string $reference = null, ?array $before = null, ?array $after = null): void
{
    $stmt = $pdo->prepare('INSERT INTO log_audit_activity
        (laa_actor_id, laa_actor_name, laa_action, laa_entity_type, laa_entity_id,
         laa_entity_reference, laa_before_data, laa_after_data, laa_ip_address, laa_user_agent)
        VALUES (:actor_id, :actor_name, :action, :entity_type, :entity_id, :reference,
                :before_data, :after_data, :ip, :user_agent)');
    $stmt->execute([
        ':actor_id' => billing_actor_id(),
        ':actor_name' => billing_actor_name(),
        ':action' => mb_substr($action, 0, 64),
        ':entity_type' => mb_substr($entityType, 0, 64),
        ':entity_id' => $entityId !== null ? (string) $entityId : null,
        ':reference' => $reference !== null ? mb_substr($reference, 0, 120) : null,
        ':before_data' => $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ':after_data' => $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ':ip' => billing_client_ip() ?: null,
        ':user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null,
    ]);
}

function billing_redirect(string $path, string $message = '', string $error = '', array $extra = []): never
{
    $query = array_filter(array_merge($extra, ['message' => $message, 'error' => $error]), static fn (mixed $value): bool => $value !== '' && $value !== null);
    header('Location: ' . $path . ($query ? '?' . http_build_query($query) : ''), true, 302);
    exit;
}

function billing_public_error(Throwable $error): string
{
    if ($error instanceof PDOException) {
        error_log('BRIX Billing database error: ' . $error->getMessage());
        return str_contains((string)$error->getCode(), '23000')
            ? 'Data tersebut sudah digunakan atau melanggar relasi data.'
            : 'Operasi database gagal. Detail teknis telah dicatat di server.';
    }
    return mb_substr(trim($error->getMessage()) ?: 'Operasi gagal.', 0, 500);
}

function billing_status_badge(string $status): string
{
    return match ($status) {
        'PAID', 'COMPLETED', 'CONFIRMED', 'GENERATED' => 'bg-success-lt text-success',
        'PARTIALLY_PAID', 'AUTO_MATCHED', 'RUNNING' => 'bg-info-lt text-info',
        'ISSUED', 'REVIEW_REQUIRED', 'PENDING', 'PARTIAL' => 'bg-warning-lt text-warning',
        'CANCELLED', 'FAILED', 'NOT_FOUND', 'VOIDED' => 'bg-danger-lt text-danger',
        default => 'bg-secondary-lt text-secondary',
    };
}

function billing_page_start(string $title, string $pretitle = 'BRIX Billing'): void
{
    $safeTitle = billing_esc($title);
    $safePretitle = billing_esc($pretitle);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">';
    echo '<title>' . $safeTitle . ' - BRIX</title><link rel="icon" href="/favicon.ico" type="image/x-icon">';
    echo '<link href="/assets/dist/css/tabler.css" rel="stylesheet"><link href="/assets/dist/css/tabler-themes.css" rel="stylesheet">';
    echo '<link href="/preview/css/demo.css" rel="stylesheet"><link href="/assets/css/dashboard.css" rel="stylesheet">';
    echo '<link href="/assets/css/data-hub-table.css" rel="stylesheet"><link href="/assets/css/data-hub-modal.css" rel="stylesheet"></head><body>';
    echo '<script src="/assets/dist/js/tabler-theme.js"></script><div class="page">';
    include dirname(__DIR__, 2) . '/templates/sidebar.php';
    echo '<div class="page-wrapper"><div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col">';
    echo '<div class="page-pretitle">' . $safePretitle . '</div><h1 class="page-title">' . $safeTitle . '</h1></div></div></div></div>';
    echo '<main class="page-body"><div class="container-xl">';
}

function billing_page_end(string $extraScripts = ''): void
{
    echo '</div></main></div></div><script src="/assets/dist/js/tabler.js" defer></script><script src="/assets/js/idle-timeout.js" defer></script>';
    echo $extraScripts;
    echo '</body></html>';
}

function billing_flash(): void
{
    $message = trim((string) ($_GET['message'] ?? ''));
    $error = trim((string) ($_GET['error'] ?? ''));
    if ($message !== '') {
        echo '<div class="alert alert-success" role="alert">' . billing_esc($message) . '</div>';
    }
    if ($error !== '') {
        echo '<div class="alert alert-danger" role="alert">' . billing_esc($error) . '</div>';
    }
}

function billing_parse_amount(mixed $value): float
{
    $text = trim((string) $value);
    if ($text === '') {
        return 0.0;
    }
    $text = preg_replace('/[^0-9,.-]/', '', $text) ?? '0';
    if (str_contains($text, ',') && str_contains($text, '.')) {
        $text = str_replace('.', '', $text);
        $text = str_replace(',', '.', $text);
    } elseif (str_contains($text, ',')) {
        $text = str_replace(',', '.', $text);
    }
    return max(0.0, (float) $text);
}

function billing_invoice_recalculate(PDO $pdo, int $invoiceId): void
{
    $stmt = $pdo->prepare('SELECT tri_grand_total FROM tr_invoices WHERE tri_id = :id FOR UPDATE');
    $stmt->execute([':id' => $invoiceId]);
    $total = (float) $stmt->fetchColumn();
    $payment = $pdo->prepare("SELECT COALESCE(SUM(trp_amount), 0) FROM tr_payments WHERE trp_tri_id = :id AND trp_status = 'RECORDED'");
    $payment->execute([':id' => $invoiceId]);
    $paid = min($total, (float) $payment->fetchColumn());
    $balance = max(0.0, $total - $paid);
    $status = $paid <= 0 ? 'ISSUED' : ($balance > 0 ? 'PARTIALLY_PAID' : 'PAID');
    $current = $pdo->prepare('SELECT tri_status FROM tr_invoices WHERE tri_id = :id');
    $current->execute([':id' => $invoiceId]);
    $previous = (string) $current->fetchColumn();
    $pdo->prepare('UPDATE tr_invoices SET tri_paid_amount = :paid, tri_balance_due = :balance, tri_status = :status, tri_updated_by = :actor WHERE tri_id = :id')
        ->execute([':paid' => $paid, ':balance' => $balance, ':status' => $status, ':actor' => billing_actor_id(), ':id' => $invoiceId]);
    if ($previous !== $status) {
        $pdo->prepare('INSERT INTO hist_invoice_status (his_tri_id, his_previous_status, his_new_status, his_notes, his_changed_by) VALUES (:id, :previous, :status, :notes, :actor)')
            ->execute([':id' => $invoiceId, ':previous' => $previous, ':status' => $status, ':notes' => 'Updated from payment balance', ':actor' => billing_actor_id()]);
    }
}
