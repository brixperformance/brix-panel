<?php

declare(strict_types=1);

require_once __DIR__ . '/../../configs/csrf.php';
require_once __DIR__ . '/../../models/CanonicalBilling.php';

billing_require_access();
$pdo=canonical_billing_pdo();
$action=(string)($_GET['action']??'');

try {
    if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
        if($action==='sticker_preview'){
            $id=max(0,(int)($_GET['id']??0));$stmt=$pdo->prepare('SELECT * FROM cb_customers WHERE id=:id');$stmt->execute([':id'=>$id]);$c=$stmt->fetch(PDO::FETCH_ASSOC);
            if(!$c){http_response_code(404);echo 'Customer not found';exit;}
            header('Content-Type:text/html; charset=UTF-8');echo '<!doctype html><style>@page{size:150mm 100mm;margin:0}body{font-family:Arial;margin:0}.s{width:150mm;height:100mm;padding:8mm;box-sizing:border-box;border:1px solid #ddd}.head{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #066fd1;padding-bottom:5mm}.head img{width:38mm}.label{margin-top:7mm;color:#64748b;letter-spacing:1px}.name{font-size:20pt;font-weight:700;margin:3mm 0}.address{font-size:13pt;line-height:1.45}.phone{margin-top:4mm}</style><main class=s><div class=head><img src="/assets/images/logos/logo-brix.svg"><b>'.billing_esc($c['code']).'</b></div><div class=label>KEPADA YTH.</div><div class=name>'.billing_esc($c['name']).'</div><div class=address>'.nl2br(billing_esc($c['address']?:'-')).'<br>'.billing_esc($c['postal_code']??'').'</div><div class=phone>'.billing_esc($c['phone']??'').'</div></main>';exit;
        }
        if($action==='transactions')canonical_json(['success'=>true,'results'=>canonical_transactions($pdo)]);
        if($action==='config')canonical_json(['success'=>true,'pdf_save_dir'=>(string)(getenv('PDF_SAVE_DIR')?:''),'excel_save_dir'=>(string)(getenv('EXCEL_SAVE_DIR')?:''),'wkhtmltopdf_path'=>(string)(getenv('WKHTMLTOPDF_PATH')?:'')]);
        if(in_array($action,['customers','discs','pads'],true))canonical_json(['success'=>true,'results'=>canonical_master($pdo,$action)]);
        canonical_json(['success'=>false,'message'=>'Action tidak ditemukan.'],404);
    }
    $body=canonical_body();
    if(!csrf_verify((string)($body['csrf_token']??'')))canonical_json(['success'=>false,'message'=>'Invalid request token.'],419);
    if($action==='save_transaction')canonical_json(canonical_save_transaction($pdo,$body));
    if($action==='master_save')canonical_json(canonical_master_save($pdo,(string)($body['type']??''),$body));
    if($action==='master_delete'){
        $type=(string)($body['type']??'');$id=max(0,(int)($body['id']??0));$table=match($type){'customers'=>'cb_customers','discs'=>'cb_discs','pads'=>'cb_pads',default=>throw new RuntimeException('Master tidak valid.')};
        $pdo->prepare("DELETE FROM {$table} WHERE id=:id")->execute([':id'=>$id]);billing_audit($pdo,'CANONICAL_DELETE_MASTER',$type,$id);canonical_json(['success'=>true]);
    }
    if($action==='status'){
        $numbers=is_array($body['invoice_numbers']??null)?$body['invoice_numbers']:[(string)($body['invoice_numbers']??'')];$status=(string)($body['status']??'');
        if(!in_array($status,['not_paid','dp_paid','paid'],true))throw new RuntimeException('Status tidak valid.');
        $pdo->beginTransaction();$stmt=$pdo->prepare("UPDATE cb_transactions SET status=:status,dp_paid_date=CASE WHEN :dp_status='dp_paid' THEN NOW() WHEN :reset_status='not_paid' THEN NULL ELSE dp_paid_date END,paid_date=CASE WHEN :paid_status='paid' THEN NOW() ELSE NULL END,updated_by=:actor WHERE invoice_number=:number");$updated=0;
        foreach($numbers as $number){$stmt->execute([':status'=>$status,':dp_status'=>$status,':reset_status'=>$status,':paid_status'=>$status,':actor'=>billing_actor_id(),':number'=>(string)$number]);$updated+=$stmt->rowCount();}
        if($updated===0)throw new RuntimeException('Transaction not found.');
        billing_audit($pdo,'CANONICAL_STATUS','canonical_transaction',null,implode(',',$numbers),null,['status'=>$status]);$pdo->commit();canonical_json(['success'=>true,'updated'=>$updated,'paid_date'=>date('Y-m-d H:i:s')]);
    }
    if($action==='mark_exported'){
        $column=match((string)($body['payment_type']??'regular')){'dp'=>'dp_excel_exported','full'=>'full_excel_exported',default=>'excel_exported'};
        $pdo->prepare("UPDATE cb_transactions SET {$column}=1 WHERE invoice_number=:number")->execute([':number'=>(string)($body['invoice_number']??'')]);canonical_json(['success'=>true]);
    }
    if(in_array($action,['generate_pdf','direct_excel'],true)){
        $form=is_array($body['form_data']??null)?$body['form_data']:[];$items=is_array($body['items']??null)?$body['items']:[];
        if(trim((string)($form['customer_name']??''))===''||trim((string)($form['invoice_number']??''))==='')throw new RuntimeException('Customer Name dan Invoice Number wajib diisi.');
        $isPdf=$action==='generate_pdf';$dir=canonical_output_directory((string)($body['save_directory']??''),$isPdf?'PDF_SAVE_DIR':'EXCEL_SAVE_DIR',$isPdf?'brix-pdf':'brix-excel');
        $base=canonical_safe_filename((string)($form['invoice_date']??'').'_'.$form['customer_name'].'_'.$form['invoice_number']);$file=$dir.DIRECTORY_SEPARATOR.$base.($isPdf?'.pdf':'.xlsx');
        $content=$isPdf?canonical_pdf($form,$items):canonical_excel_content($form,$items,'regular');if(file_put_contents($file,$content)===false)throw new RuntimeException('Artifact gagal disimpan.');
        canonical_json(['success'=>true,'path'=>$file]);
    }
    if($action==='export'){
        $number=(string)($body['invoice_number']??'');$type=(string)($body['payment_type']??'regular');$trx=canonical_transaction_by_number($pdo,$number);if(!$trx)throw new RuntimeException('Transaction not found.');
        $allowed=($type==='dp'&&$trx['status']==='dp_paid')||($type==='full'&&$trx['status']==='paid'&&(float)$trx['down_payment']>0)||($type==='regular'&&$trx['status']==='paid'&&(float)$trx['down_payment']<=0);
        if(!$allowed)throw new RuntimeException('Export belum tersedia untuk status ini.');
        $dir=canonical_output_directory((string)($body['save_directory']??''),'EXCEL_SAVE_DIR','brix-excel');$suffix=$type==='dp'?'_DP':($type==='full'?'_FULLPAY':'');$date=str_replace('/','-',(string)$trx['invoice_date']);$file=$dir.DIRECTORY_SEPARATOR.canonical_safe_filename($date.'_'.$trx['customer_name'].'_'.$number.$suffix).'.xlsx';
        $form=['invoice_number'=>$number,'invoice_date'=>$trx['invoice_date'],'customer_code'=>$trx['customer_code'],'customer_name'=>$trx['customer_name'],'discount'=>$trx['discount'],'down_payment'=>$trx['down_payment'],'dp_paid_date'=>$trx['dp_paid_date'],'paid_date'=>$trx['paid_date']];if(file_put_contents($file,canonical_excel_content($form,$trx['items'],$type))===false)throw new RuntimeException('Excel gagal disimpan.');
        canonical_json(['success'=>true,'path'=>$file]);
    }
    if($action==='sticker_save'){
        $id=max(0,(int)($body['id']??0));$stmt=$pdo->prepare('SELECT * FROM cb_customers WHERE id=:id');$stmt->execute([':id'=>$id]);$c=$stmt->fetch(PDO::FETCH_ASSOC);if(!$c)throw new RuntimeException('Customer not found.');
        $dir=canonical_output_directory((string)($body['save_directory']??''),'PDF_SAVE_DIR','brix-pdf');$file=$dir.DIRECTORY_SEPARATOR.'sticker_'.canonical_safe_filename((string)$c['code'].'_'.(string)$c['name']).'.pdf';if(file_put_contents($file,canonical_sticker_pdf($c))===false)throw new RuntimeException('Sticker gagal disimpan.');canonical_json(['success'=>true,'path'=>$file]);
    }
    canonical_json(['success'=>false,'message'=>'Action tidak ditemukan.'],404);
} catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    canonical_json(['success'=>false,'message'=>billing_public_error($e)],500);
}
