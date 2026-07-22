<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access('accounting');
$pdo = get_billing_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) { billing_redirect('/billing/payments', '', 'Invalid request token.'); }
    try {
        $action = (string) ($_POST['action'] ?? 'record');
        if ($action === 'void') {
            $paymentId = max(0, (int) ($_POST['payment_id'] ?? 0));
            $reason = mb_substr(trim((string) ($_POST['void_reason'] ?? '')), 0, 500);
            if ($paymentId <= 0 || $reason === '') {
                throw new RuntimeException('Payment dan alasan void wajib diisi.');
            }
            $pdo->beginTransaction();
            $paymentStmt = $pdo->prepare("SELECT p.*,i.tri_number,i.tri_status FROM tr_payments p JOIN tr_invoices i ON i.tri_id=p.trp_tri_id WHERE p.trp_id=:id FOR UPDATE");
            $paymentStmt->execute([':id' => $paymentId]);
            $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);
            if (!$payment || $payment['trp_status'] !== 'RECORDED') {
                throw new RuntimeException('Payment tidak ditemukan atau sudah di-void.');
            }
            if ($payment['tri_status'] === 'CANCELLED') {
                throw new RuntimeException('Payment invoice yang dibatalkan tidak dapat diubah dari layar ini.');
            }
            $pdo->prepare("UPDATE tr_payments SET trp_status='VOIDED',trp_voided_by=:actor,trp_voided_at=NOW(),trp_notes=CONCAT_WS('\n',NULLIF(trp_notes,''),:reason) WHERE trp_id=:id")
                ->execute([':actor' => billing_actor_id(), ':reason' => 'VOID: ' . $reason, ':id' => $paymentId]);
            billing_invoice_recalculate($pdo, (int) $payment['trp_tri_id']);
            billing_audit($pdo, 'VOID_PAYMENT', 'payment', $paymentId, (string) $payment['tri_number'], ['status' => 'RECORDED', 'amount' => $payment['trp_amount']], ['status' => 'VOIDED', 'reason' => $reason]);
            $pdo->commit();
            billing_redirect('/billing/payments', 'Payment voided.');
        }

        $invoiceId = max(0, (int) ($_POST['invoice_id'] ?? 0));
        $type = (string) ($_POST['type'] ?? 'FULL_PAYMENT');
        $amount = billing_parse_amount($_POST['amount'] ?? 0);
        $paidAt = str_replace('T', ' ', trim((string) ($_POST['paid_at'] ?? '')));
        $idem = strtolower(trim((string) ($_POST['idempotency_key'] ?? '')));
        if (!in_array($type, ['DOWN_PAYMENT','FINAL_PAYMENT','FULL_PAYMENT','ADJUSTMENT'], true) || $invoiceId <= 0 || $amount <= 0 || $paidAt === '' || !preg_match('/^[a-f0-9]{32}$/', $idem)) { throw new RuntimeException('Invoice, payment type, amount, tanggal, dan form token wajib valid.'); }
        $paidDateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $paidAt);
        if (!$paidDateTime || $paidDateTime->format('Y-m-d H:i') !== $paidAt) {
            throw new RuntimeException('Tanggal pembayaran tidak valid.');
        }
        $paidAt = $paidDateTime->format('Y-m-d H:i:s');
        $pdo->beginTransaction();
        $duplicateStmt = $pdo->prepare('SELECT trp_id,trp_tri_id FROM tr_payments WHERE trp_idempotency_key=:idem LIMIT 1');
        $duplicateStmt->execute([':idem' => $idem]);
        $duplicate = $duplicateStmt->fetch(PDO::FETCH_ASSOC);
        if ($duplicate) {
            $pdo->rollBack();
            billing_redirect('/billing/invoices/preview', 'Payment was already recorded.', '', ['id' => (int) $duplicate['trp_tri_id']]);
        }
        $invoiceStmt = $pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status NOT IN ('CANCELLED','PAID') FOR UPDATE");
        $invoiceStmt->execute([':id' => $invoiceId]);
        $invoice = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) { throw new RuntimeException('Invoice tidak dapat menerima pembayaran.'); }
        if ($amount > (float) $invoice['tri_balance_due']) { throw new RuntimeException('Payment melebihi sisa tagihan.'); }
        $recordedStmt = $pdo->prepare("SELECT trp_type,trp_amount FROM tr_payments WHERE trp_tri_id=:id AND trp_status='RECORDED' ORDER BY trp_id FOR UPDATE");
        $recordedStmt->execute([':id' => $invoiceId]);
        $recorded = $recordedStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasDownPayment = (bool) array_filter($recorded, static fn (array $row): bool => $row['trp_type'] === 'DOWN_PAYMENT');
        $balance = (float) $invoice['tri_balance_due'];
        if ($type === 'DOWN_PAYMENT' && ($hasDownPayment || $recorded || $amount >= $balance)) {
            throw new RuntimeException('Down payment hanya boleh menjadi pembayaran pertama dan harus lebih kecil dari sisa tagihan.');
        }
        if ($type === 'FULL_PAYMENT' && ($recorded || abs($amount - $balance) > 0.009)) {
            throw new RuntimeException('Full payment harus menjadi pembayaran pertama dan sama dengan seluruh sisa tagihan.');
        }
        if ($type === 'FINAL_PAYMENT' && (!$hasDownPayment || abs($amount - $balance) > 0.009)) {
            throw new RuntimeException('Final payment membutuhkan down payment dan harus melunasi seluruh sisa tagihan.');
        }
        $stmt = $pdo->prepare("INSERT INTO tr_payments (trp_tri_id,trp_type,trp_amount,trp_paid_at,trp_method,trp_reference_number,trp_idempotency_key,trp_notes,trp_created_by) VALUES (:invoice,:type,:amount,:paid_at,:method,:reference,:idem,:notes,:actor)");
        $stmt->execute([':invoice' => $invoiceId, ':type' => $type, ':amount' => $amount, ':paid_at' => $paidAt, ':method' => mb_substr(trim((string) ($_POST['method'] ?? 'MANUAL')), 0, 64), ':reference' => mb_substr(trim((string) ($_POST['reference'] ?? '')), 0, 120) ?: null, ':idem' => $idem, ':notes' => trim((string) ($_POST['notes'] ?? '')) ?: null, ':actor' => billing_actor_id()]);
        $paymentId = (int) $pdo->lastInsertId();
        billing_invoice_recalculate($pdo, $invoiceId);
        billing_audit($pdo, 'RECORD_PAYMENT', 'payment', $paymentId, (string) $invoice['tri_number'], null, ['invoice_id' => $invoiceId, 'type' => $type, 'amount' => $amount]);
        $pdo->commit();
        billing_redirect('/billing/invoices/preview', 'Payment recorded.', '', ['id' => $invoiceId]);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); billing_redirect('/billing/payments', '', billing_public_error($e)); }
}

$selectedInvoice = max(0, (int) ($_GET['invoice_id'] ?? 0));
$formIdempotencyKey = bin2hex(random_bytes(16));
$openInvoices = $pdo->query("SELECT tri_id,tri_number,tri_customer_name_snapshot,tri_balance_due FROM tr_invoices WHERE tri_status IN ('ISSUED','PARTIALLY_PAID') ORDER BY tri_invoice_date DESC,tri_id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
$payments = $pdo->query('SELECT p.*,i.tri_number,i.tri_customer_name_snapshot,i.tri_status FROM tr_payments p JOIN tr_invoices i ON i.tri_id=p.trp_tri_id ORDER BY p.trp_paid_at DESC,p.trp_id DESC LIMIT 250')->fetchAll(PDO::FETCH_ASSOC) ?: [];
billing_page_start('Payments'); billing_flash(); ?>
<div class="card"><div class="card-header"><h3 class="card-title">Payment History</h3><div class="card-actions"><button class="btn btn-primary" type="button" id="record-billing-payment-btn">Record Payment</button></div></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th>Type</th><th>Method</th><th>Amount</th><th>Status</th><th>Correction</th></tr></thead><tbody><?php foreach ($payments as $payment): ?><tr><td><?= billing_esc($payment['trp_paid_at']) ?></td><td><a href="/billing/invoices/preview?id=<?= (int) $payment['trp_tri_id'] ?>"><?= billing_esc($payment['tri_number']) ?></a></td><td><?= billing_esc($payment['tri_customer_name_snapshot']) ?></td><td><?= billing_esc($payment['trp_type']) ?></td><td><?= billing_esc($payment['trp_method'] ?: '-') ?></td><td><?= billing_esc(billing_money($payment['trp_amount'])) ?></td><td><span class="badge <?= billing_status_badge((string) $payment['trp_status']) ?>"><?= billing_esc($payment['trp_status']) ?></span></td><td><?php if ($payment['trp_status'] === 'RECORDED' && $payment['tri_status'] !== 'CANCELLED'): ?><form method="post" class="d-flex gap-1" onsubmit="return confirm('Void this payment and recalculate the invoice?')"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="action" value="void"><input type="hidden" name="payment_id" value="<?= (int) $payment['trp_id'] ?>"><input class="form-control form-control-sm" name="void_reason" maxlength="500" placeholder="Void reason" required><button class="btn btn-sm btn-outline-danger">Void</button></form><?php elseif ($payment['trp_status'] === 'VOIDED'): ?><span class="text-secondary small"><?= billing_esc($payment['trp_voided_at'] ?: '-') ?></span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<div id="billing-payment-modal" class="modal" data-open-on-load="<?= $selectedInvoice > 0 ? '1' : '0' ?>"><div class="modal-content"><h3>Record Payment</h3><form method="post"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="action" value="record"><input type="hidden" name="idempotency_key" value="<?= billing_esc($formIdempotencyKey) ?>"><div class="form-row"><label for="payment-invoice">Invoice</label><select name="invoice_id" id="payment-invoice" required><option value="">Select invoice</option><?php foreach ($openInvoices as $invoice): ?><option value="<?= (int) $invoice['tri_id'] ?>" data-balance="<?= billing_esc($invoice['tri_balance_due']) ?>" <?= $selectedInvoice === (int) $invoice['tri_id'] ? 'selected' : '' ?>><?= billing_esc($invoice['tri_number'] . ' · ' . $invoice['tri_customer_name_snapshot'] . ' · ' . billing_money($invoice['tri_balance_due'])) ?></option><?php endforeach; ?></select></div><div class="row"><div class="col-md-6"><div class="form-row"><label for="payment-type">Type</label><select id="payment-type" name="type"><option value="DOWN_PAYMENT">Down Payment</option><option value="FINAL_PAYMENT">Final Payment</option><option value="FULL_PAYMENT">Full Payment</option><option value="ADJUSTMENT">Adjustment</option></select></div></div><div class="col-md-6"><div class="form-row"><label for="payment-amount">Amount</label><input id="payment-amount" name="amount" type="number" min="1" step="0.01" required></div></div></div><div class="row"><div class="col-md-6"><div class="form-row"><label for="payment-paid-at">Paid At</label><input id="payment-paid-at" name="paid_at" type="datetime-local" value="<?= date('Y-m-d\TH:i') ?>" required></div></div><div class="col-md-6"><div class="form-row"><label for="payment-method">Method</label><input id="payment-method" name="method" type="text" value="BANK_TRANSFER" maxlength="64"></div></div></div><div class="form-row"><label for="payment-reference">Reference</label><input id="payment-reference" name="reference" type="text" maxlength="120"></div><div class="form-row"><label for="payment-notes">Notes</label><textarea id="payment-notes" name="notes" rows="2"></textarea></div><div class="form-actions"><button type="submit" class="btn-save">Record Payment</button><button type="button" class="btn-cancel" id="cancel-billing-payment-btn">Cancel</button></div></form></div></div>
<?php billing_page_end('<script src="/assets/js/billing/modals.js" defer></script>');
