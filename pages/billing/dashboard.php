<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access();

$stats = ['customers' => 0, 'invoices' => 0, 'outstanding' => 0, 'paid' => 0, 'overdue' => 0, 'drafts' => 0, 'review_products' => 0, 'review_vehicles' => 0];
$recent = [];
$dbError = null;

try {
    $pdo = get_billing_pdo();
    $stats = $pdo->query("SELECT
        (SELECT COUNT(*) FROM ms_customers WHERE msc_is_active = 1) customers,
        (SELECT COUNT(*) FROM tr_invoices WHERE tri_status <> 'CANCELLED') invoices,
        (SELECT COALESCE(SUM(tri_balance_due),0) FROM tr_invoices WHERE tri_status IN ('ISSUED','PARTIALLY_PAID')) outstanding,
        (SELECT COALESCE(SUM(tri_paid_amount),0) FROM tr_invoices WHERE tri_status <> 'CANCELLED') paid,
        (SELECT COUNT(*) FROM tr_invoices WHERE tri_status IN ('ISSUED','PARTIALLY_PAID') AND tri_due_date < CURDATE()) overdue,
        (SELECT COUNT(*) FROM tr_invoices WHERE tri_status='DRAFT') drafts,
        (SELECT COUNT(DISTINCT mlp_legacy_product_code) FROM map_legacy_products WHERE mlp_match_status IN ('REVIEW_REQUIRED','NOT_FOUND')) review_products,
        (SELECT COUNT(DISTINCT mlv_legacy_msc_id) FROM map_legacy_vehicles WHERE mlv_match_status IN ('REVIEW_REQUIRED','NOT_FOUND')) review_vehicles")->fetch(PDO::FETCH_ASSOC) ?: $stats;
    $recent = $pdo->query('SELECT i.tri_id, i.tri_number, i.tri_customer_name_snapshot, i.tri_status, i.tri_grand_total, i.tri_balance_due, i.tri_invoice_date FROM tr_invoices i ORDER BY i.tri_created_at DESC, i.tri_id DESC LIMIT 8')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $dbError = 'Billing database belum dapat diakses. Periksa konfigurasi BILLING_DB_*.';
}

billing_page_start('Billing Dashboard');
billing_flash();
if ($dbError !== null): ?>
    <div class="alert alert-warning"><?= billing_esc($dbError) ?></div>
<?php endif; ?>
<div class="row row-cards mb-4">
    <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><div class="subheader">Active Customers</div><div class="h1 mb-0"><?= number_format((int) $stats['customers']) ?></div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><div class="subheader">Invoices</div><div class="h1 mb-0"><?= number_format((int) $stats['invoices']) ?></div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><div class="subheader">Outstanding</div><div class="h2 mb-0 text-warning"><?= billing_esc(billing_money($stats['outstanding'])) ?></div></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><div class="subheader">Payments Recorded</div><div class="h2 mb-0 text-success"><?= billing_esc(billing_money($stats['paid'])) ?></div></div></div></div>
</div>
<?php if((int)$stats['overdue']>0||(int)$stats['drafts']>0):?><div class="alert alert-warning d-flex justify-content-between align-items-center"><span><strong><?=number_format((int)$stats['overdue'])?></strong> overdue invoice · <strong><?=number_format((int)$stats['drafts'])?></strong> draft waiting to be issued.</span><a class="btn btn-sm btn-outline-warning" href="/billing/invoices">Review Invoices</a></div><?php endif;?>
<div class="row row-cards">
    <div class="col-lg-8"><div class="card"><div class="card-header"><h3 class="card-title">Recent Invoices</h3><div class="card-actions"><a href="/billing/invoices?modal=create" class="btn btn-primary btn-sm">New Invoice</a></div></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Total</th><th>Balance</th><th>Status</th></tr></thead><tbody>
        <?php if (!$recent): ?><tr><td colspan="6" class="text-center text-secondary py-4">No invoices found.</td></tr><?php endif; ?>
        <?php foreach ($recent as $invoice): ?><tr><td><a href="/billing/invoices/preview?id=<?= (int) $invoice['tri_id'] ?>" class="fw-medium"><?= billing_esc($invoice['tri_number']) ?></a></td><td><?= billing_esc($invoice['tri_customer_name_snapshot']) ?></td><td><?= billing_esc($invoice['tri_invoice_date']) ?></td><td><?= billing_esc(billing_money($invoice['tri_grand_total'])) ?></td><td><?= billing_esc(billing_money($invoice['tri_balance_due'])) ?></td><td><span class="badge <?= billing_status_badge((string) $invoice['tri_status']) ?>"><?= billing_esc($invoice['tri_status']) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div></div></div>
    <div class="col-lg-4"><div class="card"><div class="card-header"><h3 class="card-title">Migration Review</h3></div><div class="card-body"><div class="d-flex justify-content-between mb-3"><span>Product codes</span><strong><?= number_format((int) $stats['review_products']) ?></strong></div><div class="d-flex justify-content-between mb-4"><span>Vehicle mappings</span><strong><?= number_format((int) $stats['review_vehicles']) ?></strong></div><a href="/billing/migration" class="btn btn-outline-primary w-100">Open Migration Center</a></div></div></div>
</div>
<?php billing_page_end();
