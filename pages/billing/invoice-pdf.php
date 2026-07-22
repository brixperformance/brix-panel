<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2).'/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2).'/application/models/Billing.php';
require_once dirname(__DIR__, 2).'/application/models/BillingPdf.php';

bootstrap_page();
billing_require_access();
$id=max(0,(int)($_GET['id']??0));$pdo=get_billing_pdo();
$stmt=$pdo->prepare("SELECT * FROM tr_invoices WHERE tri_id=:id AND tri_status<>'DRAFT'");$stmt->execute([':id'=>$id]);$invoice=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$invoice){http_response_code(404);echo 'Invoice not found or still draft';exit;}
$stmt=$pdo->prepare('SELECT * FROM tr_invoice_items WHERE trii_tri_id=:id ORDER BY trii_line_number');$stmt->execute([':id'=>$id]);$items=$stmt->fetchAll(PDO::FETCH_ASSOC)?:[];
$stmt=$pdo->prepare("SELECT * FROM tr_payments WHERE trp_tri_id=:id AND trp_status='RECORDED' ORDER BY trp_paid_at,trp_id");$stmt->execute([':id'=>$id]);$payments=$stmt->fetchAll(PDO::FETCH_ASSOC)?:[];
$pdf=billing_pdf_document($invoice,$items,$payments);$checksum=hash('sha256',$pdf);$file=preg_replace('/[^A-Za-z0-9_.-]/','-',(string)$invoice['tri_number']).'.pdf';
$insert=$pdo->prepare("INSERT INTO tr_exports (tre_tri_id,tre_type,tre_status,tre_file_name,tre_checksum_sha256,tre_generated_by,tre_generated_at) VALUES (:id,'INVOICE_PDF','GENERATED',:file,:checksum,:actor,NOW())");
$insert->execute([':id'=>$id,':file'=>$file,':checksum'=>$checksum,':actor'=>billing_actor_id()]);
billing_audit($pdo,'GENERATE_INVOICE_PDF','invoice',$id,(string)$invoice['tri_number'],null,['file'=>$file,'checksum'=>$checksum]);
header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$file.'"');header('Content-Length: '.strlen($pdf));header('X-Content-Type-Options: nosniff');echo $pdf;exit;
