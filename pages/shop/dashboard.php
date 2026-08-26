<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/shop_pdo.php';
require_once dirname(__DIR__, 2) . '/application/models/ProductPricing.php';

bootstrap_page(null, false);

if (empty($_SESSION['logged_in'])) {
    header('Location: /login', true, 302);
    exit;
}

function shop_esc($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$dbError = null;
$orderSummary    = [];
$referralSummary = [];
$productSummary  = [];
$pricingSummary  = ['active_rules' => 0, 'scheduled_rules' => 0];
$recentOrders    = [];

try {
    $pdo = get_shop_pdo();

    $orderSummary = $pdo->query("
        SELECT
            COUNT(*) AS total_orders,
            SUM(CASE WHEN ord_status IN ('PENDING', 'UNPAID') THEN 1 ELSE 0 END) AS pending_orders,
            SUM(CASE WHEN ord_status = 'PAID' THEN 1 ELSE 0 END) AS paid_orders
        FROM tr_orders
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    $referralSummary = $pdo->query("
        SELECT
            COUNT(*) AS total_referrals,
            SUM(CASE
                WHEN ref_is_enabled = 1
                 AND (ref_starts_at IS NULL OR ref_starts_at <= NOW())
                 AND (ref_ends_at IS NULL OR ref_ends_at >= NOW())
                THEN 1 ELSE 0
            END) AS active_referrals
        FROM tr_referrals
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    $productSummary = $pdo->query("
        SELECT COUNT(*) AS total_products
        FROM ms_products
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    if (product_pricing_table_exists($pdo)) {
        $pricingSummary = $pdo->query("
            SELECT
                SUM(CASE WHEN mprr_status = 'active' THEN 1 ELSE 0 END) AS active_rules,
                SUM(CASE WHEN mprr_status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_rules
            FROM ms_product_pricing_rules
        ")->fetch(PDO::FETCH_ASSOC) ?: $pricingSummary;
    }

    $recentOrders = $pdo->query("
        SELECT
            ord_code AS order_id,
            ord_customer_name AS customer_name,
            ord_status AS status,
            COALESCE(ord_payable_amount, 0) AS payable_amount,
            ord_created_at AS created_at
        FROM tr_orders
        ORDER BY ord_created_at DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $dbError = 'Database tidak tersedia. Pastikan tabel shop sudah dibuat.';
}

$statusBadgeClass = static function (string $status): string {
    return match (strtoupper($status)) {
        'PAID'           => 'bg-success-lt text-success',
        'PENDING', 'UNPAID' => 'bg-warning-lt text-warning',
        'EXPIRED', 'FAILED', 'CANCELED' => 'bg-danger-lt text-danger',
        'REFUNDED'       => 'bg-secondary-lt text-secondary',
        default          => 'bg-secondary-lt text-secondary',
    };
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>Dashboard - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-flags.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-socials.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-payments.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-vendors.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-marketing.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"/>
    <link href="/preview/css/demo.css" rel="stylesheet"/>
    <link href="/assets/css/dashboard.css" rel="stylesheet"/>
</head>
<body>
    <script src="/assets/dist/js/tabler-theme.js"></script>

    <div class="page">
        <?php include dirname(__DIR__, 2) . '/templates/sidebar.php'; ?>

        <div class="page-wrapper">
            <div class="page-header d-print-none">
                <div class="container-xl">
                    <div class="row g-2 align-items-center">
                        <div class="col">
                            <div class="page-pretitle">BRIX Shop</div>
                            <h1 class="page-title">Dashboard</h1>
                        </div>
                    </div>
                </div>
            </div>

            <main class="page-body">
                <div class="container-xl">

                    <?php if ($dbError !== null): ?>
                        <div class="alert alert-warning mb-4" role="alert">
                            <div class="d-flex">
                                <div>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="icon alert-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4" /><path d="M10.363 3.591l-8.106 13.534a1.914 1.914 0 0 0 1.636 2.871h16.214a1.914 1.914 0 0 0 1.636 -2.871l-8.106 -13.534a1.914 1.914 0 0 0 -3.274 0z" /><path d="M12 16h.01" /></svg>
                                    <?= shop_esc($dbError) ?>
                                    &mdash; Lihat <code>.dev/shop-tables.sql</code> untuk membuat tabel yang dibutuhkan.
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row row-deck row-cards mb-4">
                        <div class="col-sm-6 col-lg-3">
                            <div class="card">
                                <div class="card-body">
                                    <div class="d-flex align-items-center">
                                        <div class="subheader">Total Products</div>
                                    </div>
                                    <div class="h1 mb-3"><?= number_format((int) ($productSummary['total_products'] ?? 0)) ?></div>
                                    <div class="text-secondary small">Produk aktif di katalog store.</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Pending Orders</div>
                                    <div class="h1 mb-3 text-warning"><?= number_format((int) ($orderSummary['pending_orders'] ?? 0)) ?></div>
                                    <div class="text-secondary small">Dari total <?= number_format((int) ($orderSummary['total_orders'] ?? 0)) ?> order tercatat.</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Active Referrals</div>
                                    <div class="h1 mb-3 text-success"><?= number_format((int) ($referralSummary['active_referrals'] ?? 0)) ?></div>
                                    <div class="text-secondary small">Dari <?= number_format((int) ($referralSummary['total_referrals'] ?? 0)) ?> referral aktif & nonaktif.</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card">
                                <div class="card-body">
                                    <div class="subheader">Live Pricing Rules</div>
                                    <div class="h1 mb-3 text-primary"><?= number_format((int) ($pricingSummary['active_rules'] ?? 0)) ?></div>
                                    <div class="text-secondary small"><?= number_format((int) ($pricingSummary['scheduled_rules'] ?? 0)) ?> rule lain masih terjadwal.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row row-cards">
                        <div class="col-12">
                            <div class="card shop-table-card">
                                <div class="card-header">
                                    <div><h3 class="card-title mb-1">Recent Orders</h3><div class="text-secondary small">Latest BRIX Shop transactions.</div></div>
                                    <div class="card-options">
                                        <a href="/shop/orders" class="btn btn-sm btn-outline-secondary">View All</a>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-vcenter card-table">
                                        <thead>
                                            <tr>
                                                <th>Order</th>
                                                <th>Customer</th>
                                                <th>Status</th>
                                                <th class="text-end">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($recentOrders)): ?>
                                                <tr>
                                                    <td colspan="4" class="text-secondary text-center py-3">Belum ada order.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($recentOrders as $order): ?>
                                                    <tr>
                                                        <td>
                                                            <div class="fw-medium"><?= shop_esc($order['order_id']) ?></div>
                                                            <div class="text-secondary small"><?= shop_esc($order['created_at']) ?></div>
                                                        </td>
                                                        <td><?= shop_esc($order['customer_name'] ?: '-') ?></td>
                                                        <td>
                                                            <span class="badge <?= $statusBadgeClass((string) $order['status']) ?>">
                                                                <?= shop_esc($order['status']) ?>
                                                            </span>
                                                        </td>
                                                        <td class="text-end">IDR<?= number_format((int) $order['payable_amount'], 0, ',', '.') ?>,-</td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>
            </main>
        </div>
    </div>

    <script src="/assets/dist/js/tabler.js"></script>
    <script src="/assets/js/idle-timeout.js" defer></script>
</body>
</html>
