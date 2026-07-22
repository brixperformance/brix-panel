<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access();
$id = max(0, (int) ($_GET['id'] ?? 0));
$pdo = get_billing_pdo();
$stmt = $pdo->prepare('SELECT * FROM ms_customers WHERE msc_id=:id');
$stmt->execute([':id' => $id]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$customer) {
    http_response_code(404);
    echo 'Customer not found';
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Customer Sticker - <?= billing_esc($customer['msc_name']) ?></title>
    <style>
        @page { size: 150mm 100mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2f6; font-family: Arial, sans-serif; color: #111827; }
        .toolbar { width: 150mm; margin: 12px auto; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar a,.toolbar button { border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 14px; background: #fff; cursor: pointer; text-decoration: none; color: #111827; }
        .toolbar button { background: #066fd1; color: #fff; border-color: #066fd1; }
        .sticker { width: 150mm; height: 100mm; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; display: flex; flex-direction: column; }
        .header { padding: 7mm 8mm 4mm; border-bottom: 2px solid #066fd1; display: flex; justify-content: space-between; align-items: center; }
        .header img { width: 38mm; max-height: 13mm; object-fit: contain; object-position: left center; }
        .code { font-size: 11pt; font-weight: 700; }
        .content { flex: 1; padding: 8mm; }
        .label { font-size: 10pt; text-transform: uppercase; letter-spacing: 1.5px; color: #64748b; margin-bottom: 3mm; }
        .name { font-size: 20pt; font-weight: 700; margin-bottom: 4mm; }
        .address { font-size: 13pt; line-height: 1.45; white-space: pre-line; }
        .phone { margin-top: 4mm; font-size: 11pt; }
        .footer { padding: 3mm 8mm; border-top: 1px solid #e5e7eb; color: #64748b; font-size: 8pt; }
        @media print { body { background:#fff; } .toolbar { display:none; } .sticker { border:0; margin:0; } }
    </style>
</head>
<body>
<div class="toolbar"><a href="/billing/customers">Back</a><button type="button" onclick="window.print()">Print / Save PDF</button></div>
<main class="sticker">
    <header class="header"><img src="/assets/images/logos/logo-brix.svg" alt="BRIX"><div class="code"><?= billing_esc($customer['msc_legacy_id'] ?: 'CUSTOMER') ?></div></header>
    <section class="content"><div class="label">Kepada Yth.</div><div class="name"><?= billing_esc($customer['msc_name']) ?></div><div class="address"><?= billing_esc($customer['msc_address'] ?: '-') ?><?= $customer['msc_postal_code'] ? "\n" . billing_esc($customer['msc_postal_code']) : '' ?></div><?php if ($customer['msc_phone']): ?><div class="phone">Tel: <?= billing_esc($customer['msc_phone']) ?></div><?php endif; ?></section>
    <footer class="footer">BRIX Performance · Customer delivery label</footer>
</main>
</body>
</html>
