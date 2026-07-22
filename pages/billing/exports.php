<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access('accounting');
$pdo = get_billing_pdo();

function billing_accounting_discounted_lines(array $items, float $grandTotal): array
{
    if (!$items) {
        throw new RuntimeException('Invoice tidak memiliki item.');
    }
    $targetCents = (int) round($grandTotal * 100);
    $subtotal = array_sum(array_map(static fn (array $item): float => (float) $item['trii_line_total'], $items));
    if ($subtotal <= 0) {
        if ($targetCents > 0) {
            throw new RuntimeException('Subtotal invoice tidak valid untuk accounting export.');
        }
        foreach ($items as &$item) {
            $item['accounting_line_total'] = '0.00';
        }
        unset($item);
        return $items;
    }
    $remaining = $targetCents;
    $lastIndex = array_key_last($items);
    foreach ($items as $index => &$item) {
        $cents = $index === $lastIndex
            ? $remaining
            : (int) round($targetCents * ((float) $item['trii_line_total'] / $subtotal));
        $cents = max(0, min($remaining, $cents));
        $item['accounting_line_total'] = number_format($cents / 100, 2, '.', '');
        $remaining -= $cents;
    }
    unset($item);
    return $items;
}

function billing_accounting_csv(array $headers, array $rows): string
{
    $stream = fopen('php://temp', 'w+b');
    if ($stream === false) {
        throw new RuntimeException('Tidak dapat membuat accounting artifact.');
    }
    fwrite($stream, "\xEF\xBB\xBF");
    fputcsv($stream, $headers);
    foreach ($rows as $row) {
        fputcsv($stream, $row);
    }
    rewind($stream);
    $content = stream_get_contents($stream);
    fclose($stream);
    if (!is_string($content)) {
        throw new RuntimeException('Tidak dapat membaca accounting artifact.');
    }
    return $content;
}

function billing_accounting_xlsx(array $headers, array $rows): string
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('PHP Zip extension diperlukan untuk XLSX export.');
    $xml = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $column = static function(int $number): string { $result=''; while($number>0){$number--; $result=chr(65+($number%26)).$result;$number=intdiv($number,26);} return $result; };
    $sheetRows = '<row r="1" ht="24" customHeight="1"><c r="A1" s="1" t="inlineStr"><is><t>SALES INVOICE</t></is></c></row><row r="3">';
    foreach($headers as $index=>$header){$sheetRows.='<c r="'.$column($index+1).'3" s="2" t="inlineStr"><is><t>'.$xml($header).'</t></is></c>';}$sheetRows.='</row>';
    foreach($rows as $rowIndex=>$row){$excelRow=$rowIndex+4;$sheetRows.='<row r="'.$excelRow.'">';foreach(array_values($row) as $index=>$value){$sheetRows.='<c r="'.$column($index+1).$excelRow.'" s="3" t="inlineStr"><is><t>'.$xml($value).'</t></is></c>';}$sheetRows.='</row>';}
    $worksheet='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="11" width="18" customWidth="1"/><col min="6" max="7" width="28" customWidth="1"/><col min="10" max="11" width="32" customWidth="1"/></cols><sheetData>'.$sheetRows.'</sheetData><mergeCells count="1"><mergeCell ref="A1:K1"/></mergeCells></worksheet>';
    $styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="2"><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border></borders><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" applyFont="1"/><xf numFmtId="0" fontId="1" fillId="0" borderId="1" applyFont="1" applyBorder="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"/></cellXfs></styleSheet>';
    $tmp=tempnam(sys_get_temp_dir(),'brix-xlsx-');if($tmp===false)throw new RuntimeException('Tidak dapat membuat temporary XLSX.');
    $zip=new ZipArchive();if($zip->open($tmp,ZipArchive::OVERWRITE)!==true){@unlink($tmp);throw new RuntimeException('Tidak dapat membuat XLSX archive.');}
    $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Invoice" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml',$worksheet);$zip->addFromString('xl/styles.xml',$styles);$zip->close();$content=file_get_contents($tmp);@unlink($tmp);if(!is_string($content))throw new RuntimeException('Tidak dapat membaca XLSX artifact.');return $content;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) { billing_redirect('/billing/exports', '', 'Invalid request token.'); }
    try {
        $invoiceId = max(0, (int) ($_POST['invoice_id'] ?? 0));
        $type = (string) ($_POST['type'] ?? 'ACCOUNTING_INVOICE');
        $format = (string) ($_POST['format'] ?? 'xlsx');
        if (!in_array($format, ['xlsx','csv'], true)) throw new RuntimeException('Format export tidak valid.');
        if (!in_array($type, ['ACCOUNTING_INVOICE','ACCOUNTING_DOWN_PAYMENT','ACCOUNTING_FINAL_PAYMENT'], true)) { throw new RuntimeException('Export type tidak valid.'); }
        $stmt = $pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status <> 'CANCELLED'"); $stmt->execute([':id' => $invoiceId]); $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) { throw new RuntimeException('Invoice tidak ditemukan.'); }
        $itemStmt = $pdo->prepare('SELECT * FROM tr_invoice_items WHERE trii_tri_id=:id ORDER BY trii_line_number'); $itemStmt->execute([':id' => $invoiceId]); $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $paymentStmt = $pdo->prepare("SELECT * FROM tr_payments WHERE trp_tri_id=:id AND trp_status='RECORDED' ORDER BY trp_paid_at,trp_id"); $paymentStmt->execute([':id' => $invoiceId]); $payments = $paymentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = billing_accounting_discounted_lines($items, (float) $invoice['tri_grand_total']);
        $rows = [];
        $exportPaymentId = null;
        $headers = ['Date','Ref','Account','Debit','Credit','Item No.','Item Description','Quantity','Desc Code','Description','Additional Information'];
        if ($type === 'ACCOUNTING_DOWN_PAYMENT') {
            $downPayments = array_values(array_filter($payments, static fn(array $p): bool => $p['trp_type'] === 'DOWN_PAYMENT'));
            $dp = $downPayments ? $downPayments[array_key_last($downPayments)] : null;
            if (!$dp) throw new RuntimeException('Down payment belum tercatat.');
            $exportPaymentId = (int) $dp['trp_id'];
            $rows[] = [substr((string) $dp['trp_paid_at'],0,10),'101','Cash',$dp['trp_amount'],'','','','',$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],'Down payment'];
            $rows[] = [substr((string) $dp['trp_paid_at'],0,10),'652','Unearned Revenues','',$dp['trp_amount'],'','','',$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],'Down payment'];
        } elseif ($type === 'ACCOUNTING_FINAL_PAYMENT') {
            if ($invoice['tri_status'] !== 'PAID') throw new RuntimeException('Invoice belum lunas.');
            $settlements = array_values(array_filter($payments, static fn(array $p): bool => in_array($p['trp_type'], ['FINAL_PAYMENT','FULL_PAYMENT'], true)));
            $settlement = $settlements ? $settlements[array_key_last($settlements)] : null;
            if (!$settlement) throw new RuntimeException('Final atau full payment aktual belum tercatat.');
            $exportPaymentId = (int) $settlement['trp_id'];
            $journalDate = substr((string) $settlement['trp_paid_at'], 0, 10);
            $downPaymentTotal = array_sum(array_map(static fn(array $p): float => $p['trp_type'] === 'DOWN_PAYMENT' ? (float) $p['trp_amount'] : 0.0, $payments));
            $cashTotal = array_sum(array_map(static fn(array $p): float => $p['trp_type'] === 'DOWN_PAYMENT' ? 0.0 : (float) $p['trp_amount'], $payments));
            $recordedTotal = $downPaymentTotal + $cashTotal;
            if (abs($recordedTotal - (float) $invoice['tri_grand_total']) > 0.009) throw new RuntimeException('Recorded payments tidak sama dengan grand total invoice.');
            foreach ($items as $item) { $ref = str_contains(strtoupper((string) $item['trii_product_code_snapshot']),'PF') ? '302' : '301'; $account = 'Sales' . ($item['trii_product_type_snapshot'] ? ' - ' . $item['trii_product_type_snapshot'] : ''); $rows[] = [$journalDate,$ref,$account,'',$item['accounting_line_total'],$item['trii_product_code_snapshot'],$item['trii_product_name_snapshot'],$item['trii_quantity'],$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],$item['trii_description_snapshot']]; }
            if ($downPaymentTotal > 0) $rows[] = [$journalDate,'652','Unearned Revenues',number_format($downPaymentTotal,2,'.',''),'','','','',$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],'Reverse down payment'];
            if ($cashTotal > 0) $rows[] = [$journalDate,'101','Cash',number_format($cashTotal,2,'.',''),'','','','',$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],'Final settlement'];
        } else {
            foreach ($items as $item) { $ref = str_contains(strtoupper((string) $item['trii_product_code_snapshot']),'PF') ? '302' : '301'; $account = 'Sales' . ($item['trii_product_type_snapshot'] ? ' - ' . $item['trii_product_type_snapshot'] : ''); $rows[] = [$invoice['tri_invoice_date'],$ref,$account,'',$item['accounting_line_total'],$item['trii_product_code_snapshot'],$item['trii_product_name_snapshot'],$item['trii_quantity'],$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],$item['trii_description_snapshot']]; }
            $rows[] = [$invoice['tri_invoice_date'],'104','Accounts Receivable',$invoice['tri_grand_total'],'','','','',$invoice['tri_customer_code_snapshot'],$invoice['tri_customer_name_snapshot'],''];
        }
        $fileName = preg_replace('/[^A-Za-z0-9_.-]/','-',strtolower($type) . '-' . $invoice['tri_number']) . '.' . $format;
        $content = $format === 'xlsx' ? billing_accounting_xlsx($headers, $rows) : billing_accounting_csv($headers, $rows);
        $checksum = hash('sha256', $content);
        $pdo->beginTransaction();
        $exportStmt = $pdo->prepare("INSERT INTO tr_exports (tre_tri_id,tre_trp_id,tre_type,tre_status,tre_file_name,tre_checksum_sha256,tre_generated_by,tre_generated_at) VALUES (:id,:payment_id,:type,'GENERATED',:file,:checksum,:actor,NOW())");
        $exportStmt->execute([':id' => $invoiceId, ':payment_id' => $exportPaymentId, ':type' => $type, ':file' => $fileName, ':checksum' => $checksum, ':actor' => billing_actor_id()]);
        billing_audit($pdo, 'ACCOUNTING_EXPORT', 'invoice', $invoiceId, (string) $invoice['tri_number'], null, ['type' => $type, 'file' => $fileName, 'payment_id' => $exportPaymentId, 'checksum_sha256' => $checksum]);
        $pdo->commit();
        header('Content-Type: ' . ($format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8')); header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . strlen($content));
        echo $content; exit;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); billing_redirect('/billing/exports', '', billing_public_error($e)); }
}

$selectedInvoice = max(0,(int)($_GET['invoice_id'] ?? 0));
$invoices = $pdo->query("SELECT tri_id,tri_number,tri_customer_name_snapshot,tri_status,tri_grand_total FROM tr_invoices WHERE tri_status <> 'CANCELLED' ORDER BY tri_invoice_date DESC,tri_id DESC LIMIT 250")->fetchAll(PDO::FETCH_ASSOC) ?: [];
$exports = $pdo->query('SELECT e.*,i.tri_number,i.tri_customer_name_snapshot FROM tr_exports e JOIN tr_invoices i ON i.tri_id=e.tre_tri_id ORDER BY e.tre_created_at DESC,e.tre_id DESC LIMIT 250')->fetchAll(PDO::FETCH_ASSOC) ?: [];
billing_page_start('Accounting Exports'); billing_flash(); ?>
<div class="card"><div class="card-header"><h3 class="card-title">Export History</h3><div class="card-actions"><button class="btn btn-primary" type="button" id="generate-billing-export-btn">Generate CSV</button></div></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Generated</th><th>Invoice</th><th>Customer</th><th>Type</th><th>File</th><th>By</th><th>Status</th></tr></thead><tbody><?php foreach($exports as $export): ?><tr><td><?= billing_esc($export['tre_generated_at'] ?: $export['tre_created_at']) ?></td><td><?= billing_esc($export['tri_number']) ?></td><td><?= billing_esc($export['tri_customer_name_snapshot']) ?></td><td><?= billing_esc($export['tre_type']) ?></td><td><?= billing_esc($export['tre_file_name'] ?: '-') ?></td><td><?= billing_esc($export['tre_generated_by'] ?: '-') ?></td><td><span class="badge <?= billing_status_badge((string)$export['tre_status']) ?>"><?= billing_esc($export['tre_status']) ?></span></td></tr><?php endforeach; ?><?php if(!$exports): ?><tr><td colspan="7" class="text-center text-secondary py-4">No export history.</td></tr><?php endif; ?></tbody></table></div></div>
<div id="billing-export-modal" class="modal" data-open-on-load="<?= $selectedInvoice > 0 ? '1' : '0' ?>"><div class="modal-content"><h3>Generate Accounting CSV</h3><form method="post"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><div class="form-row"><label for="billing-export-invoice">Invoice</label><select id="billing-export-invoice" name="invoice_id" required><option value="">Select invoice</option><?php foreach ($invoices as $invoice): ?><option value="<?= (int)$invoice['tri_id'] ?>" <?= $selectedInvoice===(int)$invoice['tri_id']?'selected':'' ?>><?= billing_esc($invoice['tri_number'].' · '.$invoice['tri_customer_name_snapshot'].' · '.$invoice['tri_status']) ?></option><?php endforeach; ?></select></div><div class="form-row"><label for="billing-export-type">Export Type</label><select id="billing-export-type" name="type"><option value="ACCOUNTING_INVOICE">Invoice / Accounts Receivable</option><option value="ACCOUNTING_DOWN_PAYMENT">Down Payment</option><option value="ACCOUNTING_FINAL_PAYMENT">Final Payment</option></select></div><div class="alert alert-info">CSV menggunakan struktur jurnal lama dan dapat dibuka di Excel. Periksa hasil sebelum diimpor ke accounting.</div><div class="form-actions"><button type="submit" class="btn-save">Generate & Download</button><button type="button" class="btn-cancel" id="cancel-billing-export-btn">Cancel</button></div></form></div></div>
<?php billing_page_end('<script src="/assets/js/billing/modals.js" defer></script>');
