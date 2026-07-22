<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access();
$pdo = get_billing_pdo();
$shop = get_shop_pdo();

function billing_invoice_customer(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM ms_customers WHERE msc_id=:id AND msc_is_active=1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Customer tidak ditemukan atau tidak aktif.');
    return $row;
}

function billing_invoice_items_from_post(PDO $shop): array
{
    $productIds = is_array($_POST['product_id'] ?? null) ? $_POST['product_id'] : [];
    $carIds = is_array($_POST['car_id'] ?? null) ? $_POST['car_id'] : [];
    $codes = is_array($_POST['product_code'] ?? null) ? $_POST['product_code'] : [];
    $legacyCodes = is_array($_POST['legacy_code'] ?? null) ? $_POST['legacy_code'] : [];
    $names = is_array($_POST['product_name'] ?? null) ? $_POST['product_name'] : [];
    $descriptions = is_array($_POST['description'] ?? null) ? $_POST['description'] : [];
    $quantities = is_array($_POST['quantity'] ?? null) ? $_POST['quantity'] : [];
    $unitPrices = is_array($_POST['unit_price'] ?? null) ? $_POST['unit_price'] : [];
    $items = [];
    foreach ($quantities as $index => $rawQty) {
        $productId = max(0, (int) ($productIds[$index] ?? 0));
        $carId = max(0, (int) ($carIds[$index] ?? 0));
        $qty = billing_parse_amount($rawQty);
        if ($qty <= 0) continue;
        $product = null;
        if ($productId > 0) {
            $stmt = $shop->prepare("SELECT p.mpr_id,p.mpr_sku,p.mpr_part_number,p.mpr_title,p.mpr_price,t.mpt_code FROM ms_products p JOIN ms_product_types t ON t.mpt_id=p.mpr_mpt_id WHERE p.mpr_id=:id AND p.mpr_is_active='Y' LIMIT 1");
            $stmt->execute([':id' => $productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$product) throw new RuntimeException('Salah satu produk Shop tidak ditemukan atau tidak aktif.');
        }
        $code = mb_substr(trim((string) ($codes[$index] ?? '')), 0, 64);
        $name = mb_substr(trim((string) ($names[$index] ?? '')), 0, 255);
        $type = 'MANUAL';
        if ($product) {
            $code = (string) ($product['mpr_sku'] ?: $product['mpr_part_number'] ?: $code);
            $name = (string) $product['mpr_title'];
            $type = (string) $product['mpt_code'];
        }
        if ($name === '') throw new RuntimeException('Nama item manual wajib diisi.');
        $rawPrice = trim((string) ($unitPrices[$index] ?? ''));
        $unitPrice = $rawPrice === '' && $product ? (float) $product['mpr_price'] : billing_parse_amount($rawPrice);
        $vehicle = null;
        if ($carId > 0) {
            $carStmt = $shop->prepare('SELECT c.mcr_id,c.mcr_name,b.mbr_name FROM ms_car c JOIN ms_brand b ON b.mbr_id=c.mcr_mbr_id WHERE c.mcr_id=:id AND c.mcr_is_active=1');
            $carStmt->execute([':id' => $carId]);
            $car = $carStmt->fetch(PDO::FETCH_ASSOC);
            if (!$car) throw new RuntimeException('Kendaraan tidak ditemukan atau tidak aktif.');
            $vehicle = trim((string) $car['mbr_name'] . ' ' . (string) $car['mcr_name']);
        }
        $items[] = [
            'product_id' => $productId ?: null, 'car_id' => $carId ?: null,
            'code' => $code ?: null, 'legacy_code' => mb_substr(trim((string)($legacyCodes[$index] ?? '')),0,64) ?: ($code ?: null), 'name' => $name,
            'description' => mb_substr(trim((string) ($descriptions[$index] ?? '')), 0, 1000) ?: null,
            'vehicle' => $vehicle, 'type' => $type, 'qty' => $qty,
            'unit_price' => round($unitPrice, 2), 'line_total' => round($qty * $unitPrice, 2),
        ];
    }
    if (!$items) throw new RuntimeException('Tambahkan minimal satu item.');
    return $items;
}

function billing_replace_invoice_items(PDO $pdo, int $invoiceId, array $items): void
{
    $pdo->prepare('DELETE FROM tr_invoice_items WHERE trii_tri_id=:id')->execute([':id' => $invoiceId]);
    $stmt = $pdo->prepare('INSERT INTO tr_invoice_items (trii_tri_id,trii_line_number,trii_shop_product_id,trii_shop_car_id,trii_legacy_product_code,trii_product_code_snapshot,trii_product_name_snapshot,trii_description_snapshot,trii_vehicle_snapshot,trii_product_type_snapshot,trii_quantity,trii_unit_price,trii_line_total) VALUES (:invoice,:line,:product,:car,:legacy,:code,:name,:description,:vehicle,:type,:qty,:price,:total)');
    foreach ($items as $index => $item) {
        $stmt->execute([':invoice'=>$invoiceId,':line'=>$index+1,':product'=>$item['product_id'],':car'=>$item['car_id'],':legacy'=>$item['legacy_code'],':code'=>$item['code'],':name'=>$item['name'],':description'=>$item['description'],':vehicle'=>$item['vehicle'],':type'=>$item['type'],':qty'=>$item['qty'],':price'=>$item['unit_price'],':total'=>$item['line_total']]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) billing_redirect('/billing/invoices', '', 'Invalid request token.');
    try {
        $action = (string) ($_POST['action'] ?? 'save_draft');
        $id = max(0, (int) ($_POST['id'] ?? 0));
        if ($action === 'cancel') {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status IN ('DRAFT','ISSUED') FOR UPDATE");
            $stmt->execute([':id'=>$id]); $before=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new RuntimeException('Hanya draft atau invoice issued tanpa pembayaran yang dapat dibatalkan.');
            $pay=$pdo->prepare("SELECT COUNT(*) FROM tr_payments WHERE trp_tri_id=:id AND trp_status='RECORDED'");$pay->execute([':id'=>$id]);
            if ((int)$pay->fetchColumn()>0) throw new RuntimeException('Void seluruh pembayaran sebelum membatalkan invoice.');
            $pdo->prepare("UPDATE tr_invoices SET tri_status='CANCELLED',tri_updated_by=:actor WHERE tri_id=:id")->execute([':actor'=>billing_actor_id(),':id'=>$id]);
            $pdo->prepare("INSERT INTO hist_invoice_status (his_tri_id,his_previous_status,his_new_status,his_notes,his_changed_by) VALUES (:id,:previous,'CANCELLED',:notes,:actor)")->execute([':id'=>$id,':previous'=>$before['tri_status'],':notes'=>mb_substr(trim((string)($_POST['notes']??'Cancelled by admin')),0,500),':actor'=>billing_actor_id()]);
            billing_audit($pdo,'CANCEL_INVOICE','invoice',$id,(string)$before['tri_number'],['status'=>$before['tri_status']],['status'=>'CANCELLED']);
            $pdo->commit(); billing_redirect('/billing/invoices','Invoice cancelled.');
        }
        if ($action === 'issue') {
            $pdo->beginTransaction();
            $stmt=$pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status='DRAFT' FOR UPDATE");$stmt->execute([':id'=>$id]);$invoice=$stmt->fetch(PDO::FETCH_ASSOC);
            if(!$invoice) throw new RuntimeException('Draft invoice tidak ditemukan.');
            $pdo->prepare("UPDATE tr_invoices SET tri_status='ISSUED',tri_version=tri_version+1,tri_updated_by=:actor WHERE tri_id=:id")->execute([':actor'=>billing_actor_id(),':id'=>$id]);
            $pdo->prepare("INSERT INTO hist_invoice_status (his_tri_id,his_previous_status,his_new_status,his_notes,his_changed_by) VALUES (:id,'DRAFT','ISSUED','Invoice issued',:actor)")->execute([':id'=>$id,':actor'=>billing_actor_id()]);
            billing_audit($pdo,'ISSUE_INVOICE','invoice',$id,(string)$invoice['tri_number'],['status'=>'DRAFT'],['status'=>'ISSUED']);$pdo->commit();
            billing_redirect('/billing/invoices/preview','Invoice issued.','',['id'=>$id]);
        }

        $number=mb_substr(trim((string)($_POST['number']??'')),0,64);$customerId=max(0,(int)($_POST['customer_id']??0));
        $invoiceDate=trim((string)($_POST['invoice_date']??''));$dueDate=trim((string)($_POST['due_date']??''));
        $discount=min(100,billing_parse_amount($_POST['discount']??0));$dpPercent=min(100,billing_parse_amount($_POST['down_payment_percent']??0));
        if($number===''||$customerId<=0||$invoiceDate==='') throw new RuntimeException('Nomor invoice, customer, dan tanggal wajib diisi.');
        if($dueDate!==''&&$dueDate<$invoiceDate) throw new RuntimeException('Due date tidak boleh sebelum invoice date.');
        $customer=billing_invoice_customer($pdo,$customerId);$items=billing_invoice_items_from_post($shop);
        $subtotal=round(array_sum(array_column($items,'line_total')),2);$discountAmount=round($subtotal*$discount/100,2);$grandTotal=max(0,round($subtotal-$discountAmount,2));
        $targetStatus=$action==='save_issue'?'ISSUED':'DRAFT';$notes=trim((string)($_POST['notes']??''))?:null;
        $pdo->beginTransaction();
        if($id>0){
            $lock=$pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status='DRAFT' FOR UPDATE");$lock->execute([':id'=>$id]);$before=$lock->fetch(PDO::FETCH_ASSOC);
            if(!$before) throw new RuntimeException('Hanya draft yang dapat diedit.');
            $stmt=$pdo->prepare('UPDATE tr_invoices SET tri_number=:number,tri_msc_id=:customer,tri_customer_code_snapshot=:code,tri_customer_name_snapshot=:name,tri_customer_address_snapshot=:address,tri_customer_phone_snapshot=:phone,tri_customer_tax_id_snapshot=:tax,tri_invoice_date=:invoice_date,tri_due_date=:due_date,tri_status=:status,tri_subtotal=:subtotal,tri_discount_percent=:discount,tri_discount_amount=:discount_amount,tri_grand_total=:grand_total,tri_balance_due=:grand_total,tri_legacy_down_payment_percent=:dp,tri_notes=:notes,tri_version=tri_version+1,tri_updated_by=:actor WHERE tri_id=:id');
            $stmt->execute([':number'=>$number,':customer'=>$customerId,':code'=>$customer['msc_legacy_id'],':name'=>$customer['msc_name'],':address'=>$customer['msc_address'],':phone'=>$customer['msc_phone'],':tax'=>$customer['msc_tax_id'],':invoice_date'=>$invoiceDate,':due_date'=>$dueDate?:null,':status'=>$targetStatus,':subtotal'=>$subtotal,':discount'=>$discount,':discount_amount'=>$discountAmount,':grand_total'=>$grandTotal,':dp'=>$dpPercent,':notes'=>$notes,':actor'=>billing_actor_id(),':id'=>$id]);
            billing_replace_invoice_items($pdo,$id,$items);$invoiceId=$id;$auditAction='UPDATE_DRAFT_INVOICE';
            if($targetStatus==='ISSUED') $pdo->prepare("INSERT INTO hist_invoice_status (his_tri_id,his_previous_status,his_new_status,his_notes,his_changed_by) VALUES (:id,'DRAFT','ISSUED','Draft updated and issued',:actor)")->execute([':id'=>$id,':actor'=>billing_actor_id()]);
        }else{
            $stmt=$pdo->prepare('INSERT INTO tr_invoices (tri_number,tri_msc_id,tri_customer_code_snapshot,tri_customer_name_snapshot,tri_customer_address_snapshot,tri_customer_phone_snapshot,tri_customer_tax_id_snapshot,tri_invoice_date,tri_due_date,tri_status,tri_subtotal,tri_discount_percent,tri_discount_amount,tri_grand_total,tri_paid_amount,tri_balance_due,tri_legacy_down_payment_percent,tri_notes,tri_created_by,tri_updated_by) VALUES (:number,:customer,:code,:name,:address,:phone,:tax,:invoice_date,:due_date,:status,:subtotal,:discount,:discount_amount,:grand_total,0,:grand_total,:dp,:notes,:actor,:actor)');
            $stmt->execute([':number'=>$number,':customer'=>$customerId,':code'=>$customer['msc_legacy_id'],':name'=>$customer['msc_name'],':address'=>$customer['msc_address'],':phone'=>$customer['msc_phone'],':tax'=>$customer['msc_tax_id'],':invoice_date'=>$invoiceDate,':due_date'=>$dueDate?:null,':status'=>$targetStatus,':subtotal'=>$subtotal,':discount'=>$discount,':discount_amount'=>$discountAmount,':grand_total'=>$grandTotal,':dp'=>$dpPercent,':notes'=>$notes,':actor'=>billing_actor_id()]);
            $invoiceId=(int)$pdo->lastInsertId();billing_replace_invoice_items($pdo,$invoiceId,$items);$auditAction='CREATE_INVOICE';
            $pdo->prepare('INSERT INTO hist_invoice_status (his_tri_id,his_previous_status,his_new_status,his_notes,his_changed_by) VALUES (:id,NULL,:status,:notes,:actor)')->execute([':id'=>$invoiceId,':status'=>$targetStatus,':notes'=>$targetStatus==='DRAFT'?'Draft created':'Invoice created and issued',':actor'=>billing_actor_id()]);
        }
        billing_audit($pdo,$auditAction,'invoice',$invoiceId,$number,null,['status'=>$targetStatus,'customer_id'=>$customerId,'total'=>$grandTotal,'items'=>count($items)]);$pdo->commit();
        billing_redirect($targetStatus==='ISSUED'?'/billing/invoices/preview':'/billing/invoices',$targetStatus==='ISSUED'?'Invoice issued.':'Draft saved.','',$targetStatus==='ISSUED'?['id'=>$invoiceId]:[]);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();billing_redirect('/billing/invoices','',billing_public_error($e),['modal'=>'create','edit'=>$id??0]);}
}

$query=mb_substr(trim((string)($_GET['q']??'')),0,100);$status=strtoupper(trim((string)($_GET['status']??'')));$dateFrom=trim((string)($_GET['date_from']??''));$dateTo=trim((string)($_GET['date_to']??''));
$allowedStatuses=['DRAFT','ISSUED','PARTIALLY_PAID','PAID','CANCELLED'];$where=[];$params=[];
if($query!==''){$where[]='(i.tri_number LIKE :q OR i.tri_customer_name_snapshot LIKE :q)';$params[':q']='%'.$query.'%';}
if(in_array($status,$allowedStatuses,true)){$where[]='i.tri_status=:status';$params[':status']=$status;}
if($dateFrom!==''){$where[]='i.tri_invoice_date>=:from';$params[':from']=$dateFrom;}if($dateTo!==''){$where[]='i.tri_invoice_date<=:to';$params[':to']=$dateTo;}
$whereSql=$where?'WHERE '.implode(' AND ',$where):'';
$page=max(1,(int)($_GET['page']??1));$perPage=50;$offset=($page-1)*$perPage;
$count=$pdo->prepare("SELECT COUNT(*) FROM tr_invoices i $whereSql");$count->execute($params);$totalRows=(int)$count->fetchColumn();
$stmt=$pdo->prepare("SELECT i.*,(SELECT COUNT(*) FROM tr_invoice_items x WHERE x.trii_tri_id=i.tri_id) item_count FROM tr_invoices i $whereSql ORDER BY i.tri_invoice_date DESC,i.tri_id DESC LIMIT $perPage OFFSET $offset");$stmt->execute($params);$invoices=$stmt->fetchAll(PDO::FETCH_ASSOC)?:[];
$customers=$pdo->query('SELECT msc_id,msc_legacy_id,msc_name,msc_default_discount_percent FROM ms_customers WHERE msc_is_active=1 ORDER BY msc_name')->fetchAll(PDO::FETCH_ASSOC)?:[];
$products=$shop->query("SELECT p.mpr_id,p.mpr_sku,p.mpr_part_number,p.mpr_title,p.mpr_price,t.mpt_code,GROUP_CONCAT(f.mpv_mcr_id ORDER BY f.mpv_mcr_id) fitment_ids FROM ms_products p JOIN ms_product_types t ON t.mpt_id=p.mpr_mpt_id LEFT JOIN ms_product_vehicle_fitments f ON f.mpv_mpr_id=p.mpr_id WHERE p.mpr_is_active='Y' GROUP BY p.mpr_id,p.mpr_sku,p.mpr_part_number,p.mpr_title,p.mpr_price,t.mpt_code ORDER BY p.mpr_title LIMIT 3000")->fetchAll(PDO::FETCH_ASSOC)?:[];
$mappingRows=$pdo->query("SELECT mlp_shop_product_id,GROUP_CONCAT(DISTINCT mlp_legacy_product_code ORDER BY mlp_legacy_product_code SEPARATOR ', ') legacy_codes FROM map_legacy_products WHERE mlp_is_selected=1 AND mlp_match_status='CONFIRMED' AND mlp_shop_product_id IS NOT NULL GROUP BY mlp_shop_product_id")->fetchAll(PDO::FETCH_KEY_PAIR)?:[];
foreach($products as &$mappedProduct){$mappedProduct['legacy_codes']=$mappingRows[(string)$mappedProduct['mpr_id']]??$mappingRows[(int)$mappedProduct['mpr_id']]??'';}unset($mappedProduct);
$cars=$shop->query('SELECT c.mcr_id,c.mcr_name,b.mbr_name FROM ms_car c JOIN ms_brand b ON b.mbr_id=c.mcr_mbr_id WHERE c.mcr_is_active=1 ORDER BY b.mbr_name,c.mcr_name')->fetchAll(PDO::FETCH_ASSOC)?:[];
$editId=max(0,(int)($_GET['edit']??0));$editing=null;$editItems=[];
if($editId>0){$es=$pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status='DRAFT'");$es->execute([':id'=>$editId]);$editing=$es->fetch(PDO::FETCH_ASSOC)?:null;if($editing){$is=$pdo->prepare('SELECT * FROM tr_invoice_items WHERE trii_tri_id=:id ORDER BY trii_line_number');$is->execute([':id'=>$editId]);$editItems=$is->fetchAll(PDO::FETCH_ASSOC)?:[];}}
$openCreate=($_GET['modal']??'')==='create'||$editing;
billing_page_start('Invoices');billing_flash(); ?>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary" type="button" id="open-invoice-modal"><?= $editing?'Edit Draft':'New Invoice' ?></button></div>
<div class="modal" id="invoice-modal" data-open-on-load="<?= $openCreate?'1':'0' ?>"><div class="modal-content modal-content-xl"><h3><?= $editing?'Edit Draft Invoice':'Create Offline Invoice' ?></h3><form method="post" id="invoice-form"><input type="hidden" name="csrf_token" value="<?=billing_esc(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)($editing['tri_id']??0)?>"><div class="row g-3"><div class="col-md-3"><label class="form-label required">Invoice Number</label><input class="form-control" name="number" value="<?=billing_esc($editing['tri_number']??'')?>" required maxlength="64"></div><div class="col-md-4"><label class="form-label required">Customer</label><select class="form-select" name="customer_id" id="billing-customer" required><option value="">Select customer</option><?php foreach($customers as $c):?><option value="<?=(int)$c['msc_id']?>" data-discount="<?=billing_esc($c['msc_default_discount_percent'])?>" <?= (int)($editing['tri_msc_id']??0)===(int)$c['msc_id']?'selected':'' ?>><?=billing_esc(($c['msc_legacy_id']?$c['msc_legacy_id'].' · ':'').$c['msc_name'])?></option><?php endforeach;?></select></div><div class="col-md-2"><label class="form-label required">Invoice Date</label><input class="form-control" type="date" name="invoice_date" value="<?=billing_esc($editing['tri_invoice_date']??date('Y-m-d'))?>" required></div><div class="col-md-2"><label class="form-label">Due Date</label><input class="form-control" type="date" name="due_date" value="<?=billing_esc($editing['tri_due_date']??date('Y-m-d'))?>"></div><div class="col-md-1"><label class="form-label">DP %</label><input class="form-control" type="number" name="down_payment_percent" min="0" max="100" step="0.01" value="<?=billing_esc($editing['tri_legacy_down_payment_percent']??0)?>"></div></div>
<div class="table-responsive mt-4"><table class="table table-vcenter" id="invoice-items"><thead><tr><th style="min-width:280px">Shop Product / Manual</th><th style="min-width:220px">Vehicle</th><th>Description</th><th>Qty</th><th>Unit Price</th><th></th></tr></thead><tbody></tbody></table></div><button type="button" class="btn btn-outline-primary btn-sm" id="add-item">Add Item</button>
<div class="row mt-4"><div class="col-md-6"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="3"><?=billing_esc($editing['tri_notes']??'')?></textarea></div><div class="col-md-3 ms-auto"><label class="form-label">Discount %</label><input class="form-control" id="invoice-discount" name="discount" type="number" min="0" max="100" step="0.01" value="<?=billing_esc($editing['tri_discount_percent']??0)?>"></div><div class="col-md-3"><div class="subheader">Estimated total</div><div class="h2 mt-2" id="invoice-total">Rp0</div></div></div><div class="form-actions"><button type="button" class="btn-cancel" id="close-invoice-modal">Cancel</button><button name="action" value="save_draft" class="btn btn-outline-primary">Save Draft</button><button name="action" value="save_issue" class="btn-save">Save & Issue</button></div></form></div></div>
<div class="card"><div class="card-body border-bottom"><form method="get" class="row g-2"><div class="col"><input class="form-control" name="q" value="<?=billing_esc($query)?>" placeholder="Invoice number or customer"></div><div class="col-auto"><select class="form-select" name="status"><option value="">All statuses</option><?php foreach($allowedStatuses as $s):?><option <?= $status===$s?'selected':'' ?>><?=$s?></option><?php endforeach;?></select></div><div class="col-auto"><input class="form-control" type="date" name="date_from" value="<?=billing_esc($dateFrom)?>"></div><div class="col-auto"><input class="form-control" type="date" name="date_to" value="<?=billing_esc($dateTo)?>"></div><div class="col-auto"><button class="btn btn-primary">Filter</button></div></form></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Date / Due</th><th>Items</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($invoices as $i):$overdue=in_array($i['tri_status'],['ISSUED','PARTIALLY_PAID'],true)&&$i['tri_due_date']&&$i['tri_due_date']<date('Y-m-d');?><tr><td class="fw-medium"><?=billing_esc($i['tri_number'])?></td><td><?=billing_esc($i['tri_customer_name_snapshot'])?></td><td><?=billing_esc($i['tri_invoice_date'])?><div class="small <?= $overdue?'text-danger':'text-secondary' ?>">Due <?=billing_esc($i['tri_due_date']?:'-')?><?= $overdue?' · OVERDUE':'' ?></div></td><td><?=number_format((int)$i['item_count'])?></td><td><?=billing_esc(billing_money($i['tri_grand_total']))?></td><td><?=billing_esc(billing_money($i['tri_paid_amount']))?></td><td><?=billing_esc(billing_money($i['tri_balance_due']))?></td><td><span class="badge <?=billing_status_badge((string)$i['tri_status'])?>"><?=billing_esc($i['tri_status'])?></span></td><td><div class="d-flex gap-1"><a class="btn btn-sm btn-outline-primary" href="/billing/invoices/preview?id=<?=(int)$i['tri_id']?>">View</a><?php if($i['tri_status']==='DRAFT'):?><a class="btn btn-sm btn-outline-secondary" href="?edit=<?=(int)$i['tri_id']?>">Edit</a><form method="post"><input type="hidden" name="csrf_token" value="<?=billing_esc(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$i['tri_id']?>"><button name="action" value="issue" class="btn btn-sm btn-success">Issue</button></form><?php endif;?></div></td></tr><?php endforeach;?><?php if(!$invoices):?><tr><td colspan="9" class="text-center text-secondary py-4">No invoices found.</td></tr><?php endif;?></tbody></table></div><div class="card-footer d-flex justify-content-between"><span><?=number_format($totalRows)?> records</span><div class="btn-list"><?php if($page>1):?><a class="btn btn-sm" href="?<?=http_build_query(array_merge($_GET,['page'=>$page-1]))?>">Previous</a><?php endif;?><?php if($offset+$perPage<$totalRows):?><a class="btn btn-sm" href="?<?=http_build_query(array_merge($_GET,['page'=>$page+1]))?>">Next</a><?php endif;?></div></div></div>
<?php
$productOptions='<option value="">Manual item</option>';foreach($products as $p){$code=$p['mpr_sku']?:$p['mpr_part_number'];$legacy=(string)$p['legacy_codes'];$label=($legacy!==''?'['.$legacy.'] ':'').$code.' · '.$p['mpr_title'];$productOptions.='<option value="'.(int)$p['mpr_id'].'" data-code="'.billing_esc($code).'" data-legacy="'.billing_esc(explode(', ',$legacy)[0]??'').'" data-name="'.billing_esc($p['mpr_title']).'" data-price="'.billing_esc($p['mpr_price']).'" data-fitments="'.billing_esc($p['fitment_ids']).'">'.billing_esc($label).'</option>';}
$carOptions='<option value="">No vehicle</option>';foreach($cars as $c){$carOptions.='<option value="'.(int)$c['mcr_id'].'">'.billing_esc($c['mbr_name'].' · '.$c['mcr_name']).'</option>';}
$initial=json_encode($editItems,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$scripts='<script>const productOptions='.json_encode($productOptions).',carOptions='.json_encode($carOptions).',initialItems='.$initial.';
function addItem(item={}){const tr=document.createElement("tr");tr.innerHTML=`<td><select class="form-select product-select" name="product_id[]">${productOptions}</select><div class="row g-1 mt-1"><div class="col-3"><input class="form-control item-legacy" name="legacy_code[]" placeholder="Legacy"></div><div class="col-3"><input class="form-control item-code" name="product_code[]" placeholder="Code"></div><div class="col"><input class="form-control item-name" name="product_name[]" placeholder="Manual item name"></div></div></td><td><select class="form-select car-select" name="car_id[]">${carOptions}</select></td><td><input class="form-control" name="description[]" maxlength="1000"></td><td><input class="form-control item-qty" name="quantity[]" type="number" min="0.001" step="0.001" value="1" required></td><td><input class="form-control item-price" name="unit_price[]" type="number" min="0" step="0.01" required></td><td><button class="btn btn-sm btn-outline-danger remove-item" type="button">×</button></td>`;document.querySelector("#invoice-items tbody").appendChild(tr);if(item.trii_shop_product_id)tr.querySelector(".product-select").value=item.trii_shop_product_id;if(item.trii_shop_car_id)tr.querySelector(".car-select").value=item.trii_shop_car_id;tr.querySelector(".item-legacy").value=item.trii_legacy_product_code||"";tr.querySelector(".item-code").value=item.trii_product_code_snapshot||"";tr.querySelector(".item-name").value=item.trii_product_name_snapshot||"";tr.querySelector("[name=\"description[]\"]").value=item.trii_description_snapshot||"";tr.querySelector(".item-qty").value=item.trii_quantity||1;tr.querySelector(".item-price").value=item.trii_unit_price??"";}
function total(){let s=0;document.querySelectorAll("#invoice-items tbody tr").forEach(r=>s+=(parseFloat(r.querySelector(".item-qty").value)||0)*(parseFloat(r.querySelector(".item-price").value)||0));const d=parseFloat(document.getElementById("invoice-discount").value)||0;document.getElementById("invoice-total").textContent="Rp"+Math.max(0,s-s*d/100).toLocaleString("id-ID");}
document.getElementById("add-item").onclick=()=>addItem();document.getElementById("invoice-items").addEventListener("change",e=>{if(e.target.classList.contains("product-select")){const o=e.target.selectedOptions[0],r=e.target.closest("tr");if(o.value){r.querySelector(".item-legacy").value=o.dataset.legacy||o.dataset.code||"";r.querySelector(".item-code").value=o.dataset.code||"";r.querySelector(".item-name").value=o.dataset.name||"";r.querySelector(".item-price").value=o.dataset.price??"";}const fit=(o.dataset.fitments||"").split(",").filter(Boolean),car=r.querySelector(".car-select");Array.from(car.options).forEach(x=>x.hidden=fit.length>0&&x.value!==""&&!fit.includes(x.value));if(car.selectedOptions[0]?.hidden)car.value="";}total();});document.getElementById("invoice-items").addEventListener("input",total);document.getElementById("invoice-items").addEventListener("click",e=>{if(e.target.classList.contains("remove-item")){e.target.closest("tr").remove();total();}});document.getElementById("invoice-discount").oninput=total;document.getElementById("billing-customer").addEventListener("change",e=>{document.getElementById("invoice-discount").value=e.target.selectedOptions[0]?.dataset.discount||0;total();});(initialItems.length?initialItems:[{}]).forEach(addItem);total();
const invoiceModal=document.getElementById("invoice-modal");const openInvoiceModal=()=>{invoiceModal.classList.add("visible");document.body.style.overflow="hidden";invoiceModal.querySelector("input[name=number]")?.focus();};const closeInvoiceModal=()=>{invoiceModal.classList.remove("visible");document.body.style.overflow="";};document.getElementById("open-invoice-modal").addEventListener("click",openInvoiceModal);document.getElementById("close-invoice-modal").addEventListener("click",closeInvoiceModal);invoiceModal.addEventListener("click",e=>{if(e.target===invoiceModal)closeInvoiceModal();});document.addEventListener("keydown",e=>{if(e.key==="Escape"&&invoiceModal.classList.contains("visible"))closeInvoiceModal();});if(invoiceModal.dataset.openOnLoad==="1")openInvoiceModal();</script>';
billing_page_end($scripts);
