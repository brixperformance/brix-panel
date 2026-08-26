<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/shop_pdo.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function shop_customers_esc(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function shop_customers_money(mixed $value): string
{
    return 'IDR' . number_format((float) $value, 0, ',', '.');
}

$allowedStatuses = ['ACTIVE', 'INACTIVE', 'BLOCKED'];
$queryParam = $_GET['q'] ?? '';
$statusParam = $_GET['status'] ?? '';
$query = mb_substr(trim(is_scalar($queryParam) ? (string) $queryParam : ''), 0, 100);
$status = strtoupper(trim(is_scalar($statusParam) ? (string) $statusParam : ''));
$status = in_array($status, $allowedStatuses, true) ? $status : '';
$pageNum = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, [
    'options' => ['default' => 1, 'min_range' => 1, 'max_range' => 10000],
]);
$detailId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, [
    'options' => ['default' => 0, 'min_range' => 1],
]);
$perPage = 10;
$customers = [];
$customerDetail = null;
$addresses = [];
$recentOrders = [];
$totalCustomers = 0;
$activeCustomers = 0;
$blockedCustomers = 0;
$totalPages = 1;
$dbError = null;

try {
    $pdo = get_shop_pdo();
    $where = [];
    $params = [];

    if ($status !== '') {
        $where[] = 'u.msu_status = :status';
        $params[':status'] = $status;
    }
    if ($query !== '') {
        $escapedQuery = addcslashes($query, '\\%_');
        $where[] = "(u.msu_code LIKE :q_code ESCAPE '\\\\' OR u.msu_name LIKE :q_name ESCAPE '\\\\' OR u.msu_email LIKE :q_email ESCAPE '\\\\' OR u.msu_phone LIKE :q_phone ESCAPE '\\\\')";
        foreach ([':q_code', ':q_name', ':q_email', ':q_phone'] as $key) {
            $params[$key] = '%' . $escapedQuery . '%';
        }
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM ms_users u $whereSql");
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $totalCustomers = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalCustomers / $perPage));
    $pageNum = min($pageNum, $totalPages);
    $offset = ($pageNum - 1) * $perPage;

    $summary = $pdo->query("SELECT SUM(msu_status = 'ACTIVE') active_count, SUM(msu_status = 'BLOCKED') blocked_count FROM ms_users")->fetch(PDO::FETCH_ASSOC) ?: [];
    $activeCustomers = (int) ($summary['active_count'] ?? 0);
    $blockedCustomers = (int) ($summary['blocked_count'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT u.msu_id, u.msu_code, u.msu_name, u.msu_email, COALESCE(u.msu_phone, '') msu_phone,
               u.msu_status, u.msu_created_at, u.msu_updated_at,
               COALESCE(w.muw_balance_amount, 0) wallet_balance, COALESCE(w.muw_status, '-') wallet_status,
               COALESCE(o.order_count, 0) order_count, COALESCE(o.paid_total, 0) paid_total,
               l.last_login_at
        FROM ms_users u
        LEFT JOIN ms_user_wallets w ON w.muw_msu_id = u.msu_id
        LEFT JOIN (
            SELECT ord_user_id, COUNT(*) order_count,
                   SUM(CASE WHEN ord_status = 'PAID' THEN ord_payable_amount ELSE 0 END) paid_total
            FROM tr_orders WHERE ord_user_id IS NOT NULL GROUP BY ord_user_id
        ) o ON o.ord_user_id = u.msu_id
        LEFT JOIN (
            SELECT lla_msu_id, MAX(lla_created_at) last_login_at
            FROM log_login_attempts WHERE lla_status = 'SUCCESS' AND lla_msu_id IS NOT NULL GROUP BY lla_msu_id
        ) l ON l.lla_msu_id = u.msu_id
        $whereSql
        ORDER BY u.msu_created_at DESC, u.msu_id DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($detailId > 0) {
        $detailStmt = $pdo->prepare("
            SELECT u.msu_id, u.msu_code, u.msu_name, u.msu_email, COALESCE(u.msu_phone, '') msu_phone,
                   u.msu_status, u.msu_created_at, u.msu_updated_at,
                   COALESCE(w.muw_code, '-') wallet_code, COALESCE(w.muw_balance_amount, 0) wallet_balance,
                   COALESCE(w.muw_currency, 'IDR') wallet_currency, COALESCE(w.muw_status, '-') wallet_status,
                   (SELECT MAX(lla_created_at) FROM log_login_attempts WHERE lla_msu_id = u.msu_id AND lla_status = 'SUCCESS') last_login_at
            FROM ms_users u LEFT JOIN ms_user_wallets w ON w.muw_msu_id = u.msu_id
            WHERE u.msu_id = :id LIMIT 1
        ");
        $detailStmt->bindValue(':id', $detailId, PDO::PARAM_INT);
        $detailStmt->execute();
        $customerDetail = $detailStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($customerDetail !== null) {
            $addressStmt = $pdo->prepare('SELECT mua_label, mua_receiver_name, mua_receiver_phone, mua_province, mua_city, mua_district, mua_postal_code, mua_detail, mua_note, mua_is_primary FROM ms_user_addresses WHERE mua_msu_id = :id ORDER BY mua_is_primary DESC, mua_id DESC');
            $addressStmt->bindValue(':id', $detailId, PDO::PARAM_INT);
            $addressStmt->execute();
            $addresses = $addressStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $orderStmt = $pdo->prepare('SELECT ord_code, ord_status, ord_payable_amount, ord_created_at FROM tr_orders WHERE ord_user_id = :id ORDER BY ord_created_at DESC, ord_id DESC LIMIT 10');
            $orderStmt->bindValue(':id', $detailId, PDO::PARAM_INT);
            $orderStmt->execute();
            $recentOrders = $orderStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }
} catch (Throwable $e) {
    $dbError = 'Customer data is currently unavailable.';
}

$statusBadge = static fn (string $value): string => match ($value) {
    'ACTIVE' => 'bg-success-lt text-success',
    'BLOCKED' => 'bg-danger-lt text-danger',
    'INACTIVE' => 'bg-warning-lt text-warning',
    default => 'bg-secondary-lt text-secondary',
};

function shop_customers_url(array $changes = []): string
{
    $query = [];
    foreach (['q', 'status', 'page'] as $key) {
        if (isset($_GET[$key]) && is_scalar($_GET[$key]) && (string) $_GET[$key] !== '') {
            $query[$key] = (string) $_GET[$key];
        }
    }
    unset($query['id']);
    foreach ($changes as $key => $value) {
        if ($value === null || $value === '') {
            unset($query[$key]);
        } else {
            $query[$key] = $value;
        }
    }
    return '/shop/customers' . ($query ? '?' . http_build_query($query) : '');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title>Customers - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"/>
    <link href="/preview/css/demo.css" rel="stylesheet"/>
    <link href="/assets/css/dashboard.css" rel="stylesheet"/>
</head>
<body>
<script src="/assets/dist/js/tabler-theme.js"></script>
<div class="page">
    <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>
    <div class="page-wrapper">
        <div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">BRIX Shop</div><h1 class="page-title">Customers</h1></div></div></div></div>
        <main class="page-body"><div class="container-xl">
            <?php if ($dbError !== null): ?><div class="alert alert-warning"><?= shop_customers_esc($dbError) ?></div><?php endif; ?>

            <div class="row row-cards mb-4">
                <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Filtered Customers</div><div class="h1 mb-0"><?= number_format($totalCustomers) ?></div></div></div></div>
                <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Active Accounts</div><div class="h1 mb-0 text-success"><?= number_format($activeCustomers) ?></div></div></div></div>
                <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Blocked Accounts</div><div class="h1 mb-0 text-danger"><?= number_format($blockedCustomers) ?></div></div></div></div>
            </div>

            <?php if ($customerDetail !== null): ?>
                <div class="card mb-4">
                    <div class="card-header"><h3 class="card-title">Customer Detail</h3><div class="card-actions"><a href="<?= shop_customers_esc(shop_customers_url(['id' => null])) ?>" class="btn btn-sm btn-outline-secondary">Close</a></div></div>
                    <div class="card-body"><div class="row g-4">
                        <div class="col-md-6"><dl class="row mb-0"><dt class="col-4">Code</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['msu_code']) ?></dd><dt class="col-4">Name</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['msu_name']) ?></dd><dt class="col-4">Email</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['msu_email']) ?></dd><dt class="col-4">Phone</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['msu_phone'] ?: '-') ?></dd><dt class="col-4">Status</dt><dd class="col-8"><span class="badge <?= $statusBadge((string) $customerDetail['msu_status']) ?>"><?= shop_customers_esc($customerDetail['msu_status']) ?></span></dd><dt class="col-4">Registered</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['msu_created_at']) ?></dd><dt class="col-4">Last login</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['last_login_at'] ?: '-') ?></dd></dl></div>
                        <div class="col-md-6"><dl class="row mb-0"><dt class="col-4">Wallet</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['wallet_code']) ?></dd><dt class="col-4">Balance</dt><dd class="col-8 fw-bold"><?= shop_customers_esc(shop_customers_money($customerDetail['wallet_balance'])) ?></dd><dt class="col-4">Wallet status</dt><dd class="col-8"><?= shop_customers_esc($customerDetail['wallet_status']) ?></dd></dl></div>
                    </div></div>
                    <div class="card-body border-top"><h4>Addresses</h4><div class="row row-cards"><?php if (!$addresses): ?><div class="text-secondary">No saved address.</div><?php endif; ?><?php foreach ($addresses as $address): ?><div class="col-md-6"><div class="card card-sm"><div class="card-body"><div class="d-flex justify-content-between"><strong><?= shop_customers_esc($address['mua_label'] ?: 'Address') ?></strong><?php if ((int) $address['mua_is_primary'] === 1): ?><span class="badge bg-primary-lt text-primary">Primary</span><?php endif; ?></div><div class="mt-2"><?= shop_customers_esc($address['mua_receiver_name']) ?> · <?= shop_customers_esc($address['mua_receiver_phone']) ?></div><div class="text-secondary"><?= nl2br(shop_customers_esc($address['mua_detail'])) ?><br><?= shop_customers_esc($address['mua_district'] . ', ' . $address['mua_city'] . ', ' . $address['mua_province'] . ' ' . $address['mua_postal_code']) ?></div></div></div></div><?php endforeach; ?></div></div>
                    <div class="card-body border-top"><h4>Recent Orders</h4><div class="table-responsive"><table class="table table-sm table-vcenter"><thead><tr><th>Order</th><th>Status</th><th>Total</th><th>Date</th></tr></thead><tbody><?php if (!$recentOrders): ?><tr><td colspan="4" class="text-secondary text-center">No orders.</td></tr><?php endif; ?><?php foreach ($recentOrders as $order): ?><tr><td><?= shop_customers_esc($order['ord_code']) ?></td><td><?= shop_customers_esc($order['ord_status']) ?></td><td><?= shop_customers_esc(shop_customers_money($order['ord_payable_amount'])) ?></td><td><?= shop_customers_esc($order['ord_created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
                </div>
            <?php endif; ?>

            <div class="card shop-table-card"><div class="card-header"><div><h3 class="card-title mb-1">Customer List</h3><div class="text-secondary small">Search customer accounts and review their Shop activity.</div></div></div>
            <div class="card-body border-bottom py-3 shop-table-filters"><form class="row g-2 align-items-end" method="get" action="/shop/customers"><div class="col-sm"><label class="form-label">Search</label><input class="form-control" name="q" maxlength="100" placeholder="Code, name, email, or phone..." value="<?= shop_customers_esc($query) ?>"></div><div class="col-sm-auto"><label class="form-label">Status</label><select class="form-select" name="status"><option value="">All Status</option><?php foreach ($allowedStatuses as $option): ?><option value="<?= $option ?>" <?= $status === $option ? 'selected' : '' ?>><?= $option ?></option><?php endforeach; ?></select></div><div class="col-auto"><button class="btn btn-primary">Search</button><?php if ($query !== '' || $status !== ''): ?><a href="/shop/customers" class="btn btn-outline-secondary ms-1">Reset</a><?php endif; ?></div></form></div>
            <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Customer</th><th>Contact</th><th>Status</th><th>Orders</th><th>Wallet</th><th>Last Login</th><th class="w-1">Action</th></tr></thead><tbody>
                <?php if (!$customers): ?><tr><td colspan="7" class="text-secondary text-center py-4">No customers found.</td></tr><?php endif; ?>
                <?php foreach ($customers as $customer): ?><tr><td><div class="fw-medium"><?= shop_customers_esc($customer['msu_name']) ?></div><div class="text-secondary small"><?= shop_customers_esc($customer['msu_code']) ?> · <?= shop_customers_esc($customer['msu_created_at']) ?></div></td><td><div><?= shop_customers_esc($customer['msu_email']) ?></div><div class="text-secondary small"><?= shop_customers_esc($customer['msu_phone'] ?: '-') ?></div></td><td><span class="badge <?= $statusBadge((string) $customer['msu_status']) ?>"><?= shop_customers_esc($customer['msu_status']) ?></span></td><td><div><?= number_format((int) $customer['order_count']) ?> orders</div><div class="text-secondary small"><?= shop_customers_esc(shop_customers_money($customer['paid_total'])) ?> paid</div></td><td><div><?= shop_customers_esc(shop_customers_money($customer['wallet_balance'])) ?></div><div class="text-secondary small"><?= shop_customers_esc($customer['wallet_status']) ?></div></td><td><?= shop_customers_esc($customer['last_login_at'] ?: '-') ?></td><td><a class="btn btn-sm btn-icon btn-outline-secondary" href="<?= shop_customers_esc(shop_customers_url(['id' => (int) $customer['msu_id']])) ?>" title="View customer detail" aria-label="View customer detail"><svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3 -7 10 -7s10 7 10 7s-3 7 -10 7s-10 -7 -10 -7"/><path d="M12 12m-3 0a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/></svg></a></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <div class="card-footer shop-table-footer"><span class="text-secondary">Showing <?= $totalCustomers ? (($pageNum - 1) * $perPage + 1) : 0 ?>–<?= min($pageNum * $perPage, $totalCustomers) ?> of <?= $totalCustomers ?></span><ul class="pagination m-0"><li class="page-item <?= $pageNum <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= shop_customers_esc(shop_customers_url(['page' => max(1, $pageNum - 1)])) ?>">Previous</a></li><li class="page-item disabled"><span class="page-link"><?= $pageNum ?> / <?= $totalPages ?></span></li><li class="page-item <?= $pageNum >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= shop_customers_esc(shop_customers_url(['page' => min($totalPages, $pageNum + 1)])) ?>">Next</a></li></ul></div>
            </div>
        </div></main>
    </div>
</div>
<script src="/assets/dist/js/tabler.js" defer></script><script src="/assets/js/idle-timeout.js" defer></script>
</body></html>
