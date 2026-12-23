<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';
require_once BASE_PATH . '/application/configs/database.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function shop_orders_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function shop_orders_fetch_grouped(PDO $pdo, string $sql, array $ids, string $keyField): array
{
    if (empty($ids)) {
        return [];
    }

    $placeholders = [];
    $params       = [];

    foreach (array_values($ids) as $index => $id) {
        $key              = ':id_' . $index;
        $placeholders[]   = $key;
        $params[$key]     = $id;
    }

    $stmt = $pdo->prepare(str_replace('__IDS__', implode(', ', $placeholders), $sql));
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->execute();

    $rows    = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $grouped = [];

    foreach ($rows as $row) {
        $grouped[(string) ($row[$keyField] ?? '')][] = $row;
    }

    return $grouped;
}

$statusOptions = ['PENDING', 'PAID', 'EXPIRED', 'FAILED', 'UNPAID', 'CANCELED', 'REFUNDED'];
$statusFilter  = trim((string) ($_GET['status'] ?? ''));
$query         = trim((string) ($_GET['q'] ?? ''));
$perPage = panel_page_size();
$pageNum       = max(1, (int) ($_GET['p'] ?? 1));

$dbError      = null;
$orders       = [];
$totalOrders  = 0;
$paidOrders   = 0;
$openOrders   = 0;
$totalPaid    = 0;
$totalPages   = 1;
$itemsByOrder     = [];
$paymentsByOrder  = [];

$statusBadgeClass = static function (string $status): string {
    return match (strtoupper($status)) {
        'PAID'           => 'bg-success-lt text-success',
        'PENDING', 'UNPAID' => 'bg-warning-lt text-warning',
        'EXPIRED', 'FAILED', 'CANCELED' => 'bg-danger-lt text-danger',
        'REFUNDED'       => 'bg-secondary-lt text-secondary',
        default          => 'bg-secondary-lt text-secondary',
    };
};

try {
    $pdo = get_shop_pdo();

    $where  = [];
    $params = [];

    if ($statusFilter !== '') {
        $where[]          = 'ord_status = :status';
        $params[':status'] = $statusFilter;
    }

    if ($query !== '') {
        $where[]            = '(ord_code LIKE :q_code OR ord_customer_name LIKE :q_name OR ord_customer_email LIKE :q_email)';
        $params[':q_code']  = '%' . $query . '%';
        $params[':q_name']  = '%' . $query . '%';
        $params[':q_email'] = '%' . $query . '%';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM tr_orders $whereSql");
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $totalOrders = (int) $countStmt->fetchColumn();
    $totalPages  = $totalOrders > 0 ? (int) ceil($totalOrders / $perPage) : 1;
    if ($pageNum > $totalPages) {
        $pageNum = $totalPages;
    }
    $offset = ($pageNum - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT
            ord_code AS order_id,
            COALESCE(ord_payable_amount, 0) AS payable_amount,
            COALESCE(ord_subtotal_amount, 0) AS subtotal_amount,
            COALESCE(ord_product_discount_total_amount, 0) AS product_discount_total_amount,
            COALESCE(ord_referral_discount_total_amount, 0) AS referral_discount_total_amount,
            COALESCE(ord_shipping_discount_total_amount, 0) AS shipping_discount_total_amount,
            COALESCE(ord_shipping_amount, 0) AS shipping_amount,
            ord_status AS status,
            ord_created_at AS created_at,
            ord_updated_at AS updated_at,
            COALESCE(ord_customer_name, '') AS customer_name,
            COALESCE(ord_customer_email, '') AS customer_email,
            COALESCE(ord_customer_phone, '') AS customer_phone,
            COALESCE(ord_shipping_address, '') AS shipping_address,
            COALESCE(ord_shipping_city, '') AS shipping_city,
            COALESCE(ord_shipping_postal, '') AS shipping_postal
        FROM tr_orders
        $whereSql
        ORDER BY ord_created_at DESC, ord_id DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $orderIds = array_values(array_filter(
        array_map(static fn (array $o): string => (string) ($o['order_id'] ?? ''), $orders),
        static fn (string $v): bool => $v !== ''
    ));

    $itemsByOrder = shop_orders_fetch_grouped(
        $pdo,
        "SELECT
            ori_ord_code AS order_id,
            ori_name AS name,
            COALESCE(ori_price, 0) AS price,
            COALESCE(ori_original_price, 0) AS original_price,
            COALESCE(ori_discount_amount, 0) AS discount_amount,
            COALESCE(ori_discount_label, '') AS discount_label,
            COALESCE(ori_final_price, 0) AS final_price,
            COALESCE(ori_quantity, 1) AS quantity,
            COALESCE(ori_line_total, 0) AS line_total
         FROM tr_order_items
         WHERE ori_ord_code IN (__IDS__)
         ORDER BY ori_id ASC",
        $orderIds,
        'order_id'
    );

    $paymentsByOrder = shop_orders_fetch_grouped(
        $pdo,
        "SELECT
            pay_ord_code AS order_id,
            COALESCE(pay_snap_token, '') AS snap_token,
            COALESCE(pay_transaction_status, '') AS transaction_status,
            COALESCE(pay_payment_type, '') AS payment_type,
            pay_created_at AS created_at
         FROM tr_payments
         WHERE pay_ord_code IN (__IDS__)
         ORDER BY pay_created_at DESC, pay_id DESC",
        $orderIds,
        'order_id'
    );

    $paidStmt = $pdo->prepare("SELECT COUNT(*) FROM tr_orders $whereSql" . ($whereSql ? ' AND' : ' WHERE') . " ord_status = 'PAID'");
    foreach ($params as $key => $value) {
        $paidStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $paidStmt->execute();
    $paidOrders = (int) $paidStmt->fetchColumn();

    $openStmt = $pdo->prepare("SELECT COUNT(*) FROM tr_orders $whereSql" . ($whereSql ? ' AND' : ' WHERE') . " ord_status IN ('PENDING', 'UNPAID')");
    foreach ($params as $key => $value) {
        $openStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $openStmt->execute();
    $openOrders = (int) $openStmt->fetchColumn();

    $revStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(ord_payable_amount), 0) FROM tr_orders $whereSql"
        . ($whereSql ? ' AND' : ' WHERE')
        . " ord_status = 'PAID'"
    );
    foreach ($params as $key => $value) {
        $revStmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $revStmt->execute();
    $totalPaid = (int) $revStmt->fetchColumn();
} catch (PDOException $e) {
    $dbError = 'Database tidak tersedia. Pastikan tabel shop sudah dibuat.';
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>Shop Orders - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>

    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">

<div class="page iu-layout">
        <?php include VIEW_PATH . '/layouts/sidebar.php'; ?>

        <div class="page-wrapper iu-page">
            <?php panel_topbar('BRIX Shop', 'Orders'); ?>
            <main class="page-body iu-page-body">
                <div class="container-xl">

                    <?php if ($dbError !== null): ?>
                        <div class="alert alert-warning mb-4" role="alert">
                            <?= shop_orders_esc($dbError) ?>

                        </div>
                    <?php endif; ?>

                    <div class="row row-deck row-cards mb-4">
                        <div class="col-sm-4">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Total Orders</div>
                                    <div class="h1 mb-0"><?= number_format($totalOrders, 0, ',', '.') ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Paid Orders</div>
                                    <div class="h1 mb-0 text-success"><?= number_format($paidOrders, 0, ',', '.') ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Total Paid</div>
                                    <div class="h1 mb-0 text-success">IDR<?= number_format($totalPaid, 0, ',', '.') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shop-table-card" id="orders-list">
                        <div class="card-header">
                            <div><h3 class="card-title mb-1">Orders List</h3><div class="text-secondary small">Search and review BRIX Shop transactions.</div></div>
                            <?php if ($openOrders > 0): ?><div class="card-actions"><span class="badge bg-warning-lt text-warning"><?= number_format($openOrders, 0, ',', '.') ?> open checkout</span></div><?php endif; ?>
                        </div>
                        <div class="card-body border-bottom py-3 shop-table-filters">
                            <form class="row g-2 align-items-end" method="get" action="/shop/orders">
                                <div class="col-sm">
                                    <label class="form-label">Search</label>
                                    <div class="input-group input-group-flat">
                                        <span class="input-group-text">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                                        </span>
                                        <input type="text" class="iu-input form-control" name="q" placeholder="Order ID, customer, email..." value="<?= shop_orders_esc($query) ?>">
                                    </div>
                                </div>
                                <div class="col-sm-auto">
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status">
                                        <option value="">All Status</option>
                                        <?php foreach ($statusOptions as $opt): ?>
                                            <option value="<?= shop_orders_esc($opt) ?>" <?= $statusFilter === $opt ? 'selected' : '' ?>>
                                                <?= shop_orders_esc($opt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <button class="iu-btn iu-primary btn btn-primary" type="submit">Filter</button>
                                    <?php if ($query !== '' || $statusFilter !== ''): ?>
                                        <a class="iu-btn btn btn-outline-secondary ms-1" href="/shop/orders">Reset</a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="iu-table table table-vcenter card-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Email</th>
                                        <th>Total</th>
                                        <th>Subtotal</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Updated</th>
                                        <th class="w-1">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($orders)): ?>
                                        <tr>
                                            <td colspan="9" class="text-secondary text-center py-3">No orders found.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($orders as $orderIndex => $order): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-medium"><?= shop_orders_esc($order['order_id']) ?></div>
                                                </td>
                                                <td>
                                                    <div class="fw-medium"><?= shop_orders_esc($order['customer_name'] ?: '-') ?></div></td>
                                                    <td><div><?= shop_orders_esc($order['customer_email'] ?: '-') ?></div>
                                                </td>
                                                <td>
                                                    <div class="fw-medium">IDR<?= number_format((int) $order['payable_amount'], 0, ',', '.') ?>,-</div></td>
                                                    <td><div>IDR<?= number_format((int) $order['subtotal_amount'], 0, ',', '.') ?>,-</div>
                                                </td>
                                                <td>
                                                    <span class="badge <?= $statusBadgeClass((string) $order['status']) ?>">
                                                        <?= shop_orders_esc($order['status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div><?= shop_orders_esc($order['created_at']) ?></div></td>
                                                    <td><div><?= shop_orders_esc($order['updated_at']) ?></div>
                                                </td>
                                                <td>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <button type="button"
                                                            class="iu-btn iu-primary iu-small btn btn-sm btn-icon btn-primary"
                                                            data-shop-order-preview
                                                            data-order-id="<?= shop_orders_esc($order['order_id']) ?>"
                                                            data-order-detail-template="shop-order-detail-<?= (int) $orderIndex ?>"
                                                            title="View order" aria-label="View order <?= shop_orders_esc($order['order_id']) ?>">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3 -7 10 -7s10 7 10 7s-3 7 -10 7s-10 -7 -10 -7"/><path d="M12 12m-3 0a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/></svg>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                            <div class="card-footer"><?= panel_pager($totalOrders, $pageNum, 'p') ?></div>
                    </div>

                </div>
            </main>
        </div>
    </div>

    <div class="modal modal-blur fade" id="modal-shop-order-preview" tabindex="-1" role="dialog"
        aria-labelledby="modal-shop-order-title" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen-lg-down modal-xl modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header d-block">
                    <div class="d-flex align-items-center justify-content-between">
                        <h5 class="modal-title mb-0" id="modal-shop-order-title">Shop Order</h5>
                        <button type="button" class="iu-btn iu-small" data-panel-close>Close</button>
                    </div>
                    <div class="text-muted mt-1" id="modal-shop-preview-subtitle" style="font-size:.85rem;"></div>
                    <div class="nav nav-tabs mt-3" role="tablist" aria-label="Order view">
                        <button type="button" class="nav-link active" id="shop-order-invoice-tab"
                            role="tab" aria-controls="shop-order-invoice-pane" aria-selected="true"
                            data-shop-order-tab="invoice">Invoice</button>
                        <button type="button" class="nav-link" id="shop-order-detail-tab"
                            role="tab" aria-controls="shop-order-detail-pane" aria-selected="false" tabindex="-1"
                            data-shop-order-tab="detail">Order Details</button>
                    </div>
                </div>
                <div class="modal-body">
                    <div class="tab-pane active show" id="shop-order-invoice-pane" role="tabpanel" aria-labelledby="shop-order-invoice-tab">
                        <div class="text-center text-secondary py-5" id="shop-order-preview-loading" role="status">
                            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                            Loading invoice&hellip;
                        </div>
                        <div class="alert alert-danger d-none" id="shop-order-preview-error" role="alert">
                            Invoice preview could not be loaded. Please close this dialog and try again.
                        </div>
                        <iframe id="shop-order-preview-frame" src="about:blank" title="Shop Invoice Preview" hidden></iframe>
                    </div>
                    <div class="tab-pane" id="shop-order-detail-pane" role="tabpanel"
                        aria-labelledby="shop-order-detail-tab" hidden>
                        <div id="shop-order-detail-content"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="iu-btn iu-primary btn btn-primary" id="btn-shop-order-download">
                        <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" />
                            <path d="M7 11l5 5l5 -5" />
                            <path d="M12 4l0 12" />
                        </svg>
                        Download PDF
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php foreach ($orders as $orderIndex => $order): ?>
        <?php
        $orderId    = (string) ($order['order_id'] ?? '');
        $payment    = $paymentsByOrder[$orderId][0] ?? null;
        $orderItems = $itemsByOrder[$orderId] ?? [];
        $totalDiscount = (int) ($order['product_discount_total_amount'] ?? 0)
            + (int) ($order['referral_discount_total_amount'] ?? 0)
            + (int) ($order['shipping_discount_total_amount'] ?? 0);
        ?>
        <template id="shop-order-detail-<?= (int) $orderIndex ?>">
                        <div class="row g-3 mb-3">
                            <div class="col-sm-4">
                                <div class="subheader mb-1">Customer</div>
                                <div class="fw-medium"><?= shop_orders_esc($order['customer_name'] ?: '-') ?></div>
                                <div class="text-secondary small"><?= shop_orders_esc($order['customer_email'] ?: '-') ?></div>
                                <div class="text-secondary small"><?= shop_orders_esc($order['customer_phone'] ?: '-') ?></div>
                            </div>
                            <div class="col-sm-4">
                                <div class="subheader mb-1">Shipping</div>
                                <div class="text-secondary small"><?= shop_orders_esc($order['shipping_address'] ?: '-') ?></div>
                                <div class="text-secondary small"><?= shop_orders_esc($order['shipping_city'] ?: '-') ?> <?= shop_orders_esc($order['shipping_postal'] ?: '') ?></div>
                            </div>
                            <div class="col-sm-4">
                                <div class="subheader mb-1">Payment</div>
                                <div class="text-secondary small">Status: <?= shop_orders_esc($payment['transaction_status'] ?? '-') ?></div>
                                <div class="text-secondary small">Type: <?= shop_orders_esc($payment['payment_type'] ?? '-') ?></div>
                                <div class="text-secondary small">At: <?= shop_orders_esc($payment['created_at'] ?? '-') ?></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <div class="card card-soft-dark border-0">
                                    <div class="card-body py-2 px-3 text-center">
                                        <div class="text-secondary small">Subtotal</div>
                                        <div class="fw-medium">IDR<?= number_format((int) ($order['subtotal_amount'] ?? 0), 0, ',', '.') ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card card-soft-dark border-0">
                                    <div class="card-body py-2 px-3 text-center">
                                        <div class="text-secondary small">Discount</div>
                                        <div class="fw-medium text-danger">-IDR<?= number_format($totalDiscount, 0, ',', '.') ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card card-soft-dark border-0">
                                    <div class="card-body py-2 px-3 text-center">
                                        <div class="text-secondary small">Grand Total</div>
                                        <div class="fw-medium text-primary">IDR<?= number_format((int) ($order['payable_amount'] ?? 0), 0, ',', '.') ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="iu-table table table-sm table-vcenter">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Offer</th>
                                        <th>Original Price</th>
                                        <th>Final Price</th>
                                        <th>Discount</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($orderItems)): ?>
                                        <tr><td colspan="7" class="text-secondary">No items found.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($orderItems as $item): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-medium"><?= shop_orders_esc($item['name'] ?: '-') ?></div>
                                                    </td>
                                                    <td><?php if (!empty($item['discount_label'])): ?>
                                                        <div class="text-secondary small"><?= shop_orders_esc($item['discount_label']) ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ((int) $item['original_price'] > (int) $item['final_price'] && (int) $item['original_price'] > 0): ?>
                                                        <del class="text-secondary small">IDR<?= number_format((int) $item['original_price'], 0, ',', '.') ?></del>
                                                    <?php endif; ?>
                                                    </td>
                                                    <td><span class="fw-medium">IDR<?= number_format((int) $item['final_price'], 0, ',', '.') ?></span>
                                                    </td>
                                                    <td><?php if ((int) $item['discount_amount'] > 0): ?>
                                                        <div class="text-secondary small">-IDR<?= number_format((int) $item['discount_amount'], 0, ',', '.') ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center"><?= shop_orders_esc((string) $item['quantity']) ?></td>
                                                <td class="text-end">IDR<?= number_format((int) $item['line_total'], 0, ',', '.') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
        </template>
    <?php endforeach; ?>

<script>
        (function () {
            const previewModalEl = document.getElementById('modal-shop-order-preview');
            const previewFrame = document.getElementById('shop-order-preview-frame');
            const previewButtons = document.querySelectorAll('[data-shop-order-preview]');
            const modalSubtitle = document.getElementById('modal-shop-preview-subtitle');
            const downloadButton = document.getElementById('btn-shop-order-download');
            const loadingState = document.getElementById('shop-order-preview-loading');
            const errorState = document.getElementById('shop-order-preview-error');
            const detailContent = document.getElementById('shop-order-detail-content');
            const tabButtons = previewModalEl?.querySelectorAll('[data-shop-order-tab]') || [];
            const invoicePane = document.getElementById('shop-order-invoice-pane');
            const detailPane = document.getElementById('shop-order-detail-pane');

            if (!previewModalEl || !previewFrame || !previewButtons.length
                || !invoicePane || !detailPane || !detailContent) {
                return;
            }

            let currentOrderId = '';
            let previewLoadTimer = null;

            function setPreviewState(state) {
                loadingState?.classList.toggle('d-none', state !== 'loading');
                errorState?.classList.toggle('d-none', state !== 'error');
                previewFrame.hidden = state !== 'ready';
            }

            function activateTab(tabName, focusTab) {
                const showInvoice = tabName !== 'detail';

                invoicePane.hidden = !showInvoice;
                detailPane.hidden = showInvoice;
                invoicePane.classList.toggle('active', showInvoice);
                invoicePane.classList.toggle('show', showInvoice);
                detailPane.classList.toggle('active', !showInvoice);
                detailPane.classList.toggle('show', !showInvoice);
                downloadButton?.classList.toggle('d-none', !showInvoice);

                tabButtons.forEach(function (tabButton) {
                    const selected = tabButton.getAttribute('data-shop-order-tab') === (showInvoice ? 'invoice' : 'detail');
                    tabButton.classList.toggle('active', selected);
                    tabButton.setAttribute('aria-selected', selected ? 'true' : 'false');
                    tabButton.tabIndex = selected ? 0 : -1;
                    if (selected && focusTab) {
                        tabButton.focus();
                    }
                });
            }

            function openPreviewModal(orderId, detailTemplateId) {
                currentOrderId = orderId;
                if (modalSubtitle) {
                    modalSubtitle.textContent = orderId ? '#' + orderId : '';
                }

                detailContent.replaceChildren();
                const detailTemplate = document.getElementById(detailTemplateId);
                if (detailTemplate instanceof HTMLTemplateElement) {
                    detailContent.appendChild(detailTemplate.content.cloneNode(true));
                } else {
                    const detailError = document.createElement('div');
                    detailError.className = 'alert alert-danger';
                    detailError.setAttribute('role', 'alert');
                    detailError.textContent = 'Order details could not be loaded.';
                    detailContent.appendChild(detailError);
                }

                activateTab('invoice', false);
                setPreviewState('loading');
                previewFrame.style.height = '0';
                previewFrame.src = '/shop/orders/preview?order_id=' + encodeURIComponent(orderId) + '&nobar=1';
                window.clearTimeout(previewLoadTimer);
                previewLoadTimer = window.setTimeout(function () {
                    if (!previewFrame.hidden) {
                        return;
                    }
                    setPreviewState('error');
                }, 15000);
                Panel.open(previewModalEl);
            }

            previewButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    openPreviewModal(
                        button.getAttribute('data-order-id') || '',
                        button.getAttribute('data-order-detail-template') || ''
                    );
                });
            });

            tabButtons.forEach(function (tabButton) {
                tabButton.addEventListener('click', function () {
                    activateTab(tabButton.getAttribute('data-shop-order-tab') || 'invoice', false);
                });

                tabButton.addEventListener('keydown', function (event) {
                    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                        return;
                    }
                    event.preventDefault();
                    activateTab(
                        tabButton.getAttribute('data-shop-order-tab') === 'invoice' ? 'detail' : 'invoice',
                        true
                    );
                });
            });

            previewFrame.addEventListener('load', function () {
                if (previewFrame.getAttribute('src') === 'about:blank') {
                    return;
                }
                window.clearTimeout(previewLoadTimer);
                setPreviewState('ready');
                try {
                    const doc = previewFrame.contentDocument || previewFrame.contentWindow.document;
                    if (doc && doc.documentElement) {
                        previewFrame.style.height = doc.documentElement.scrollHeight + 'px';
                    }
                } catch (error) {
                }
            });

            previewFrame.addEventListener('error', function () {
                window.clearTimeout(previewLoadTimer);
                setPreviewState('error');
            });

            previewModalEl.addEventListener('panel:closed', function () {
                window.clearTimeout(previewLoadTimer);
                previewFrame.src = 'about:blank';
                previewFrame.style.height = '0';
                setPreviewState('loading');
                activateTab('invoice', false);
                detailContent.replaceChildren();
                currentOrderId = '';
                if (modalSubtitle) {
                    modalSubtitle.textContent = '';
                }
            });

            downloadButton?.addEventListener('click', function () {
                if (!currentOrderId || !previewFrame.contentWindow) {
                    return;
                }

                previewFrame.contentWindow.postMessage({ type: 'downloadInvoicePdf' }, '*');
            });
        })();
    </script>

</body>
</html>
