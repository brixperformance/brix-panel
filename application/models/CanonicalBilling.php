<?php

declare(strict_types=1);

require_once __DIR__ . '/Billing.php';
require_once __DIR__ . '/BillingPdf.php';

function canonical_billing_pdo(): PDO
{
    $pdo = get_billing_pdo();
    canonical_billing_schema($pdo);
    return $pdo;
}

function canonical_billing_schema(PDO $pdo): void
{
    static $ready = false;
    if ($ready) return;

    $pdo->exec("CREATE TABLE IF NOT EXISTS cb_customers (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(64) NOT NULL UNIQUE,
        name VARCHAR(160) NOT NULL,
        address TEXT NULL,
        postal_code VARCHAR(20) NULL,
        phone VARCHAR(40) NULL,
        discount DECIMAL(8,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cb_discs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        msc_id VARCHAR(64) NOT NULL,
        msc_mrot_id VARCHAR(64) NOT NULL,
        brand VARCHAR(120) NULL,
        model VARCHAR(160) NULL,
        type VARCHAR(160) NULL,
        description VARCHAR(500) NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        UNIQUE KEY uq_cb_disc (msc_id, msc_mrot_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cb_pads (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        pad_id VARCHAR(64) NOT NULL UNIQUE,
        car_type VARCHAR(160) NULL,
        brand VARCHAR(120) NULL,
        model VARCHAR(160) NULL,
        type VARCHAR(160) NULL,
        full_type VARCHAR(255) NULL,
        description VARCHAR(500) NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cb_transactions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        invoice_number VARCHAR(64) NOT NULL UNIQUE,
        invoice_date VARCHAR(10) NULL,
        due_date VARCHAR(10) NULL,
        status ENUM('not_paid','dp_paid','paid') NOT NULL DEFAULT 'not_paid',
        customer_code VARCHAR(64) NULL,
        customer_name VARCHAR(160) NOT NULL,
        customer_address TEXT NULL,
        customer_postal VARCHAR(20) NULL,
        customer_phone VARCHAR(40) NULL,
        discount DECIMAL(8,2) NOT NULL DEFAULT 0,
        down_payment DECIMAL(18,2) NOT NULL DEFAULT 0,
        recorded_at DATETIME NOT NULL,
        dp_paid_date DATETIME NULL,
        paid_date DATETIME NULL,
        excel_exported TINYINT(1) NOT NULL DEFAULT 0,
        dp_excel_exported TINYINT(1) NOT NULL DEFAULT 0,
        full_excel_exported TINYINT(1) NOT NULL DEFAULT 0,
        created_by VARCHAR(120) NULL,
        updated_by VARCHAR(120) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cb_transaction_items (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        transaction_id BIGINT UNSIGNED NOT NULL,
        line_no INT UNSIGNED NOT NULL,
        desc_top TEXT NULL,
        desc_bottom TEXT NULL,
        rotor_id VARCHAR(64) NULL,
        msc_id VARCHAR(64) NULL,
        rate DECIMAL(18,2) NOT NULL DEFAULT 0,
        qty DECIMAL(12,3) NOT NULL DEFAULT 0,
        price DECIMAL(18,2) NOT NULL DEFAULT 0,
        KEY idx_cb_items_transaction (transaction_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columns=$pdo->query("SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, IS_NULLABLE AS is_nullable FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cb_customers','cb_discs','cb_pads','cb_transactions')")->fetchAll(PDO::FETCH_ASSOC)?:[];
    $columns=array_map(static fn(array $row):array=>array_change_key_case($row,CASE_LOWER),$columns);
    $has=static fn(string $table,string $column):bool=>(bool)array_filter($columns,static fn(array $r):bool=>$r['table_name']===$table&&$r['column_name']===$column);
    $nullable=static function(string $table,string $column)use($columns):bool{foreach($columns as$r)if($r['table_name']===$table&&$r['column_name']===$column)return$r['is_nullable']==='YES';return false;};
    if(!$has('cb_customers','discount'))$pdo->exec('ALTER TABLE cb_customers ADD discount DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER phone');
    if($has('cb_discs','rotor_id')&&!$has('cb_discs','msc_mrot_id'))$pdo->exec('ALTER TABLE cb_discs CHANGE rotor_id msc_mrot_id VARCHAR(64) NOT NULL');
    if($has('cb_pads','msc_id')&&!$has('cb_pads','pad_id'))$pdo->exec('ALTER TABLE cb_pads CHANGE msc_id pad_id VARCHAR(64) NOT NULL');
    if(!$nullable('cb_pads','description'))$pdo->exec('ALTER TABLE cb_pads MODIFY description VARCHAR(500) NULL');
    foreach(['brand VARCHAR(120) NULL','model VARCHAR(160) NULL','type VARCHAR(160) NULL'] as $definition){[$column]=explode(' ',$definition,2);if(!$has('cb_pads',$column))$pdo->exec("ALTER TABLE cb_pads ADD {$definition}");}
    if(!$nullable('cb_transactions','invoice_date'))$pdo->exec('ALTER TABLE cb_transactions MODIFY invoice_date VARCHAR(10) NULL');
    $ready = true;
}

function canonical_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function canonical_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode(is_string($raw) ? $raw : '', true);
    return is_array($data) ? $data : $_POST;
}

function canonical_date(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') return '';
    foreach (['d/m/Y', 'Y-m-d'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($date && $date->format($format) === $value) return $date->format('d/m/Y');
    }
    throw new RuntimeException('Format tanggal harus dd/mm/yyyy.');
}

function canonical_transactions(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM cb_transactions ORDER BY recorded_at DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $item = $pdo->prepare('SELECT desc_top,desc_bottom,rotor_id,msc_id,rate,qty,price FROM cb_transaction_items WHERE transaction_id=:id ORDER BY line_no');
    foreach ($rows as &$row) {
        $item->execute([':id' => $row['id']]);
        $row['items'] = $item->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach (['excel_exported','dp_excel_exported','full_excel_exported'] as $flag) $row[$flag] = (bool) $row[$flag];
    }
    unset($row);
    return $rows;
}

function canonical_save_transaction(PDO $pdo, array $data): array
{
    $form = is_array($data['form_data'] ?? null) ? $data['form_data'] : [];
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $number = mb_substr(trim((string) ($form['invoice_number'] ?? '')), 0, 64);
    $name = mb_substr(trim((string) ($form['customer_name'] ?? '')), 0, 160);
    if ($number === '' || $name === '') throw new RuntimeException('Nomor invoice dan customer wajib diisi.');
    $invoiceDate = canonical_date((string) ($form['invoice_date'] ?? ''));
    $dueDate = canonical_date((string) ($form['due_date'] ?? ''));

    $pdo->beginTransaction();
    try {
        $old = $pdo->prepare('SELECT * FROM cb_transactions WHERE invoice_number=:number FOR UPDATE');
        $old->execute([':number' => $number]);
        $before = $old->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($before) {
            $pdo->prepare('DELETE FROM cb_transaction_items WHERE transaction_id=:id')->execute([':id' => $before['id']]);
            $pdo->prepare("UPDATE cb_transactions SET invoice_date=:invoice_date,due_date=:due_date,status='not_paid',customer_code=:code,customer_name=:name,customer_address=:address,customer_postal=:postal,customer_phone=:phone,discount=:discount,down_payment=:dp,recorded_at=NOW(),dp_paid_date=NULL,paid_date=NULL,excel_exported=0,dp_excel_exported=0,full_excel_exported=0,updated_by=:actor WHERE id=:id")
                ->execute([':invoice_date'=>$invoiceDate,':due_date'=>$dueDate?:null,':code'=>mb_substr(trim((string)($form['customer_code']??'')),0,64)?:null,':name'=>$name,':address'=>trim((string)($form['customer_address']??''))?:null,':postal'=>mb_substr(trim((string)($form['customer_postal']??'')),0,20)?:null,':phone'=>mb_substr(trim((string)($form['customer_phone']??'')),0,40)?:null,':discount'=>min(100,billing_parse_amount($form['discount']??0)),':dp'=>billing_parse_amount($form['down_payment']??0),':actor'=>billing_actor_id(),':id'=>$before['id']]);
            $id = (int) $before['id'];
        } else {
            $stmt=$pdo->prepare("INSERT INTO cb_transactions (invoice_number,invoice_date,due_date,status,customer_code,customer_name,customer_address,customer_postal,customer_phone,discount,down_payment,recorded_at,created_by,updated_by) VALUES (:number,:invoice_date,:due_date,'not_paid',:code,:name,:address,:postal,:phone,:discount,:dp,NOW(),:actor,:actor)");
            $stmt->execute([':number'=>$number,':invoice_date'=>$invoiceDate,':due_date'=>$dueDate?:null,':code'=>mb_substr(trim((string)($form['customer_code']??'')),0,64)?:null,':name'=>$name,':address'=>trim((string)($form['customer_address']??''))?:null,':postal'=>mb_substr(trim((string)($form['customer_postal']??'')),0,20)?:null,':phone'=>mb_substr(trim((string)($form['customer_phone']??'')),0,40)?:null,':discount'=>min(100,billing_parse_amount($form['discount']??0)),':dp'=>billing_parse_amount($form['down_payment']??0),':actor'=>billing_actor_id()]);
            $id=(int)$pdo->lastInsertId();
        }
        $insert=$pdo->prepare('INSERT INTO cb_transaction_items (transaction_id,line_no,desc_top,desc_bottom,rotor_id,msc_id,rate,qty,price) VALUES (:id,:line,:top,:bottom,:rotor,:msc,:rate,:qty,:price)');
        foreach ($items as $index=>$row) {
            if (!is_array($row)) continue;
            $insert->execute([':id'=>$id,':line'=>$index+1,':top'=>trim((string)($row['desc_top']??''))?:null,':bottom'=>trim((string)($row['desc_bottom']??''))?:null,':rotor'=>mb_substr(trim((string)($row['rotor_id']??'')),0,64)?:null,':msc'=>mb_substr(trim((string)($row['msc_id']??'')),0,64)?:null,':rate'=>billing_parse_amount($row['rate']??0),':qty'=>billing_parse_amount($row['qty']??0),':price'=>billing_parse_amount($row['price']??0)]);
        }
        billing_audit($pdo,'CANONICAL_SAVE_TRANSACTION','canonical_transaction',$id,$number,$before,['status'=>'not_paid','items'=>count($items)]);
        $pdo->commit();
        return ['success'=>true,'status'=>'not_paid'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function canonical_master(PDO $pdo, string $type): array
{
    $table = match($type){'customers'=>'cb_customers','discs'=>'cb_discs','pads'=>'cb_pads',default=>throw new RuntimeException('Master tidak valid.')};
    return $pdo->query("SELECT * FROM {$table} ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function canonical_master_save(PDO $pdo, string $type, array $data): array
{
    $id=max(0,(int)($data['id']??0));
    if($type==='customers'){
        $fields=['code'=>mb_substr(trim((string)($data['code']??'')),0,64),'name'=>mb_substr(trim((string)($data['name']??'')),0,160),'address'=>trim((string)($data['address']??'')),'postal_code'=>mb_substr(trim((string)($data['postal_code']??'')),0,20),'phone'=>mb_substr(trim((string)($data['phone']??'')),0,40),'discount'=>min(100,billing_parse_amount($data['discount']??0))];
        if($fields['code']===''||$fields['name']==='')throw new RuntimeException('Customer code dan name wajib diisi.');
    }elseif($type==='discs'){
        $fields=['msc_id'=>mb_substr(trim((string)($data['msc_id']??'')),0,64),'msc_mrot_id'=>mb_substr(trim((string)($data['msc_mrot_id']??$data['rotor_id']??'')),0,64),'brand'=>mb_substr(trim((string)($data['brand']??'')),0,120),'model'=>mb_substr(trim((string)($data['model']??'')),0,160),'type'=>mb_substr(trim((string)($data['type']??'')),0,160),'description'=>mb_substr(trim((string)($data['description']??'')),0,500),'rate'=>billing_parse_amount($data['rate']??0)];
        if($fields['msc_id']===''||$fields['msc_mrot_id']==='')throw new RuntimeException('MSC ID dan MROT ID wajib diisi.');
    }elseif($type==='pads'){
        $fields=['pad_id'=>mb_substr(trim((string)($data['pad_id']??'')),0,64),'car_type'=>mb_substr(trim((string)($data['car_type']??'')),0,160),'brand'=>mb_substr(trim((string)($data['brand']??'')),0,120),'model'=>mb_substr(trim((string)($data['model']??'')),0,160),'type'=>mb_substr(trim((string)($data['type']??'')),0,160),'full_type'=>mb_substr(trim((string)($data['full_type']??'')),0,255),'description'=>mb_substr(trim((string)($data['description']??'')),0,500),'rate'=>billing_parse_amount($data['rate']??0)];
        if($fields['pad_id']==='')throw new RuntimeException('Pad ID wajib diisi.');
    }else throw new RuntimeException('Master tidak valid.');
    $table='cb_'.$type;$columns=array_keys($fields);
    if($id>0){$sets=implode(',',array_map(fn($c)=>"{$c}=:{$c}",$columns));$stmt=$pdo->prepare("UPDATE {$table} SET {$sets} WHERE id=:id");$stmt->execute(array_combine(array_map(fn($c)=>":{$c}",$columns),array_values($fields))+[':id'=>$id]);}
    else{$cols=implode(',',$columns);$vals=implode(',',array_map(fn($c)=>":{$c}",$columns));$stmt=$pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$vals})");$stmt->execute(array_combine(array_map(fn($c)=>":{$c}",$columns),array_values($fields)));$id=(int)$pdo->lastInsertId();}
    billing_audit($pdo,'CANONICAL_SAVE_MASTER',$type,$id,null,null,$fields);
    return ['success'=>true,'id'=>$id];
}

function canonical_output_directory(string $requested, string $envName, string $fallback): string
{
    $directory = trim($requested);
    if ($directory === '') $directory = trim((string) (getenv($envName) ?: ''));
    if ($directory === '') $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fallback;
    $directory = rtrim($directory, "\\/");
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Output directory tidak dapat dibuat.');
    }
    if (!is_writable($directory)) throw new RuntimeException('Output directory tidak dapat ditulis.');
    return $directory;
}

function canonical_safe_filename(string $value): string
{
    return trim((string) preg_replace('/[^A-Za-z0-9_.-]+/', '_', $value), '_') ?: 'artifact';
}

function canonical_pdf(array $form, array $items): string
{
    $subtotal = array_sum(array_map(static fn(array $row): float => (float)($row['price'] ?? 0), $items));
    $discount = min(100, billing_parse_amount($form['discount'] ?? 0));
    $invoice = [
        'tri_number'=>(string)($form['invoice_number']??''),'tri_invoice_date'=>(string)($form['invoice_date']??''),
        'tri_due_date'=>(string)($form['due_date']??''),'tri_customer_name_snapshot'=>(string)($form['customer_name']??''),
        'tri_customer_code_snapshot'=>(string)($form['customer_code']??''),'tri_customer_address_snapshot'=>(string)($form['customer_address']??''),
        'tri_customer_phone_snapshot'=>(string)($form['customer_phone']??''),'tri_subtotal'=>$subtotal,
        'tri_discount_percent'=>$discount,'tri_discount_amount'=>$subtotal*$discount/100,'tri_grand_total'=>$subtotal-($subtotal*$discount/100),
        'tri_paid_amount'=>0,'tri_balance_due'=>$subtotal-($subtotal*$discount/100),'tri_status'=>'not_paid',
    ];
    $mapped=[];foreach($items as $i=>$row)$mapped[]=['trii_product_code_snapshot'=>(string)($row['rotor_id']??''),'trii_product_name_snapshot'=>(string)($row['desc_top']??''),'trii_quantity'=>(string)($row['qty']??''),'trii_unit_price'=>(string)($row['rate']??0),'trii_line_total'=>(string)($row['price']??0),'trii_vehicle_snapshot'=>(string)($row['msc_id']??''),'trii_description_snapshot'=>(string)($row['desc_bottom']??'')];
    $html=canonical_invoice_html($form,$items,$invoice);
    $rendered=canonical_wkhtml_pdf($html,['--page-size','A4','--margin-top','8mm','--margin-right','8mm','--margin-bottom','8mm','--margin-left','8mm']);
    return $rendered??billing_pdf_document($invoice,$mapped,[]);
}

function canonical_invoice_html(array $form,array $items,array $invoice): string
{
    $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$money=static fn(mixed $v):string=>'Rp. '.number_format((float)$v,0,',','.');
    $logo=dirname(__DIR__,2).'/assets/images/logos/logo-brix.svg';$logoUri=is_file($logo)?'file://'.$logo:'';
    $rows='';foreach($items as$i=>$item)$rows.='<tr><td>'.($i+1).'</td><td><b>'.$e($item['desc_top']??'').'</b><small>'.$e($item['desc_bottom']??'').'</small></td><td>'.$e($item['rotor_id']??'').'</td><td>'.$e($item['msc_id']??'').'</td><td class=r>'.$e($item['qty']??'').'</td><td class=r>'.$money($item['rate']??0).'</td><td class=r>'.$money($item['price']??0).'</td></tr>';
    $bank=$e((string)(getenv('BILLING_BANK_NAME')?:'BCA'));$account=$e((string)(getenv('BILLING_BANK_ACCOUNT')?:''));$holder=$e((string)(getenv('BILLING_BANK_HOLDER')?:''));
    return '<!doctype html><meta charset=utf-8><style>@page{size:A4;margin:8mm}*{box-sizing:border-box}body{font-family:Arial;color:#172033;font-size:12px}.head{display:flex;justify-content:space-between;border-bottom:3px solid #066fd1;padding-bottom:18px}.logo{width:155px}.title{text-align:right}h1{font-size:30px;margin:0;color:#066fd1}.bill{margin:24px 0;display:flex;justify-content:space-between}.muted{color:#667085}table{width:100%;border-collapse:collapse}th{background:#066fd1;color:white;padding:9px;text-align:left}td{padding:9px;border-bottom:1px solid #dde3ea;vertical-align:top}small{display:block;color:#667085;margin-top:3px}.r{text-align:right}.totals{width:42%;margin:20px 0 0 auto}.totals td{border:0}.grand{font-size:16px;font-weight:bold;border-top:2px solid #066fd1!important}.payment{margin-top:30px;padding:14px;background:#f1f6fb}</style><div class=head><img class=logo src="'.$e($logoUri).'"><div class=title><h1>INVOICE</h1><b>#'.$e($form['invoice_number']??'').'</b><div>Date: '.$e($form['invoice_date']??'').'<br>Due: '.$e($form['due_date']??'-').'</div></div></div><div class=bill><div><span class=muted>BILL TO</span><h2>'.$e($form['customer_name']??'').'</h2><div>'.$e($form['customer_code']??'').'</div><div>'.nl2br($e($form['customer_address']??'')).'</div><div>'.$e($form['customer_postal']??'').' '.$e($form['customer_phone']??'').'</div></div></div><table><thead><tr><th>#</th><th>Description</th><th>Rotor/Pad</th><th>MSC</th><th class=r>Qty</th><th class=r>Rate</th><th class=r>Price</th></tr></thead><tbody>'.$rows.'</tbody></table><table class=totals><tr><td>Subtotal</td><td class=r>'.$money($invoice['tri_subtotal']).'</td></tr><tr><td>Discount ('.$e($invoice['tri_discount_percent']).'%)</td><td class=r>-'.$money($invoice['tri_discount_amount']).'</td></tr><tr class=grand><td>Total</td><td class=r>'.$money($invoice['tri_grand_total']).'</td></tr><tr><td>Down Payment</td><td class=r>'.$e($form['down_payment']??0).'%</td></tr><tr><td>Balance</td><td class=r>'.$money((float)$invoice['tri_grand_total']*(1-min(100,billing_parse_amount($form['down_payment']??0))/100)).'</td></tr></table><div class=payment><b>PAYMENT VIA '.$bank.'</b><br>'.$account.' '.$holder.'</div>';
}

function canonical_wkhtml_pdf(string $html,array $options=[]): ?string
{
    $binary=trim((string)(getenv('WKHTMLTOPDF_PATH')?:''));if($binary===''||!is_file($binary)||!is_executable($binary))return null;
    $htmlFile=tempnam(sys_get_temp_dir(),'cb-html-');$pdfFile=tempnam(sys_get_temp_dir(),'cb-pdf-');if($htmlFile===false||$pdfFile===false)return null;file_put_contents($htmlFile,$html);
    $parts=[escapeshellarg($binary),'--enable-local-file-access'];foreach($options as$option)$parts[]=escapeshellarg((string)$option);$parts[]=escapeshellarg($htmlFile);$parts[]=escapeshellarg($pdfFile);$command=implode(' ',$parts).' 2>&1';$output=[];$code=1;exec($command,$output,$code);$pdf=$code===0?file_get_contents($pdfFile):false;@unlink($htmlFile);@unlink($pdfFile);return is_string($pdf)&&str_starts_with($pdf,'%PDF-')?$pdf:null;
}

function canonical_excel_content(array $form, array $items, string $type): string
{
    $headers=['Date','Ref','Account','Debit','Credit','Item No.','Item Description','Quantity','Desc Code','Description','Additional Information'];
    $discount=min(100,billing_parse_amount($form['discount']??0));$dp=min(100,billing_parse_amount($form['down_payment']??0));$date=(string)($form[$type==='dp'?'dp_paid_date':($type==='full'?'paid_date':'invoice_date')]??$form['invoice_date']??'');$date=substr($date,0,10);$code=(string)($form['customer_code']??'');$name=(string)($form['customer_name']??'');$rupiah=static fn(float $v):string=>'Rp. '.number_format($v,0,',','.');
    $discounted=[];$total=0.0;foreach($items as $item){$amount=max(0,(float)($item['price']??0)*(1-$discount/100));$discounted[]=$item+['amount'=>$amount];$total+=$amount;}
    $rows=[];
    if($type==='dp'){
        $dpTotal=$total*$dp/100;foreach($discounted as $item){$rows[]=[$date,'652','Unearned Revenues','',$rupiah((float)$item['amount']),$item['rotor_id']??'',$item['msc_id']??'',$item['qty']??'',$code,$name,$item['desc_bottom']??''];}$rows[]=[$date,'101','Cash',$rupiah($dpTotal),'','','','',$code,$name,'Down payment'];
    }elseif($type==='full'){
        foreach($discounted as $item){$ref=str_contains(strtoupper((string)($item['rotor_id']??'')),'PF')?'302':'301';$rows[]=[$date,$ref,'Sales - '.(string)($item['desc_top']??''),'',$rupiah((float)$item['amount']),$item['rotor_id']??'',$item['msc_id']??'',$item['qty']??'',$code,$name,$item['desc_bottom']??''];}$dpTotal=$total*$dp/100;if($dpTotal>0)$rows[]=[$date,'652','Unearned Revenues',$rupiah($dpTotal),'','','','',$code,$name,'Reverse down payment'];$rows[]=[$date,'101','Cash',$rupiah(max(0,$total-$dpTotal)),'','','','',$code,$name,'Final settlement'];
    }else{
        foreach($discounted as $item){$ref=str_contains(strtoupper((string)($item['rotor_id']??'')),'PF')?'302':'301';$rows[]=[$date,$ref,'Sales - '.(string)($item['desc_top']??''),'',$rupiah((float)$item['amount']),$item['rotor_id']??'',$item['msc_id']??'',$item['qty']??'',$code,$name,$item['desc_bottom']??''];}$rows[]=[$date,'104','Accounts Receivable',$rupiah($total),'','','','',$code,$name,''];
    }
    return canonical_xlsx($headers,$rows);
}

function canonical_xlsx(array $headers,array $rows): string
{
    if(!class_exists('ZipArchive'))throw new RuntimeException('PHP Zip extension diperlukan untuk XLSX export.');
    $xml=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');$col=static function(int $n):string{$r='';while($n>0){$n--;$r=chr(65+$n%26).$r;$n=intdiv($n,26);}return$r;};
    $sheet='<row r="1"><c r="A1" t="inlineStr"><is><t>SALES INVOICE</t></is></c></row><row r="3">';foreach($headers as $i=>$h)$sheet.='<c r="'.$col($i+1).'3" t="inlineStr"><is><t>'.$xml($h).'</t></is></c>';$sheet.='</row>';foreach($rows as $ri=>$row){$r=$ri+4;$sheet.='<row r="'.$r.'">';foreach(array_values($row)as$i=>$v)$sheet.='<c r="'.$col($i+1).$r.'" t="inlineStr"><is><t>'.$xml($v).'</t></is></c>';$sheet.='</row>';}
    $tmp=tempnam(sys_get_temp_dir(),'cb-xlsx-');if($tmp===false)throw new RuntimeException('Temporary XLSX gagal.');$z=new ZipArchive();if($z->open($tmp,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('XLSX archive gagal.');
    $z->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $z->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml','<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Invoice" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $z->addFromString('xl/worksheets/sheet1.xml','<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="11" width="18" customWidth="1"/><col min="6" max="7" width="28" customWidth="1"/><col min="10" max="11" width="32" customWidth="1"/></cols><sheetData>'.$sheet.'</sheetData><mergeCells count="1"><mergeCell ref="A1:K1"/></mergeCells></worksheet>');$z->close();$content=file_get_contents($tmp);@unlink($tmp);if(!is_string($content))throw new RuntimeException('XLSX read gagal.');return$content;
}

function canonical_transaction_by_number(PDO $pdo, string $number): ?array
{
    foreach(canonical_transactions($pdo) as $row)if((string)$row['invoice_number']===$number)return $row;
    return null;
}

function canonical_sticker_pdf(array $customer): string
{
    $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$logo=dirname(__DIR__,2).'/assets/images/logos/logo-brix.svg';$html='<!doctype html><meta charset=utf-8><style>@page{size:150mm 100mm;margin:0}*{box-sizing:border-box}body{margin:0;font-family:Arial;color:#172033}.s{width:150mm;height:100mm;padding:8mm;border:1px solid #ddd}.head{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #066fd1;padding-bottom:5mm}.head img{width:38mm}.label{margin-top:7mm;color:#667085;letter-spacing:1px}.name{font-size:20pt;font-weight:bold;margin:3mm 0}.address{font-size:13pt;line-height:1.45}.phone{margin-top:4mm}</style><main class=s><div class=head><img src="'.$e('file://'.$logo).'"><b>'.$e($customer['code']).'</b></div><div class=label>KEPADA YTH.</div><div class=name>'.$e($customer['name']).'</div><div class=address>'.nl2br($e($customer['address']?:'-')).'<br>'.$e($customer['postal_code']??'').'</div><div class=phone>'.$e($customer['phone']??'').'</div></main>';
    $rendered=canonical_wkhtml_pdf($html,['--page-width','150mm','--page-height','100mm','--margin-top','0','--margin-right','0','--margin-bottom','0','--margin-left','0','--orientation','Landscape']);if($rendered!==null)return$rendered;
    $escape=static fn(string $v):string=>str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$v)?:'');
    $text="BT /F1 20 Tf 30 230 Td (BRIX PERFORMANCE) Tj ET\nBT /F1 9 Tf 310 230 Td (".$escape((string)$customer['code']).") Tj ET\nBT /F1 10 Tf 30 185 Td (KEPADA YTH.) Tj ET\nBT /F1 18 Tf 30 155 Td (".$escape((string)$customer['name']).") Tj ET\nBT /F1 11 Tf 30 125 Td (".$escape((string)($customer['address']?:'-')).") Tj ET\nBT /F1 10 Tf 30 82 Td (".$escape(trim((string)($customer['postal_code']??'').'  '.(string)($customer['phone']??''))).") Tj ET";
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 425 283] /Rotate 90 /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>','<< /Length '.strlen($text).">>\nstream\n{$text}\nendstream",'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $pdf="%PDF-1.4\n";$offsets=[0];foreach($objects as $i=>$o){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n{$o}\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";for($i=1;$i<=count($objects);$i++)$pdf.=sprintf('%010d 00000 n ',$offsets[$i])."\n";return $pdf."trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
}
