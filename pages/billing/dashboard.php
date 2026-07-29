<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/application/configs/page_bootstrap.php';
require_once dirname(__DIR__,2).'/application/configs/csrf.php';
require_once dirname(__DIR__,2).'/application/models/CanonicalBilling.php';
bootstrap_page();billing_require_access();canonical_billing_pdo();
billing_page_start('Transaction Dashboard','BRIX Billing');
?>
<div id="cb-app" data-csrf="<?=billing_esc(csrf_token())?>">
 <div class="d-flex justify-content-between align-items-center mb-4"><div><p class="text-secondary mb-0">Riwayat & status semua invoice</p></div><a class="btn btn-primary" href="/billing/invoice">+ Buat Invoice</a></div>
 <div class="row row-cards mb-4" id="stats">
  <?php foreach([['all','Total Invoice'],['paid','Paid'],['not_paid','Not Paid'],['overdue','Overdue'],['value','Total Nilai']] as [$key,$label]):?>
  <div class="col-6 col-md"><button type="button" class="card card-sm w-100 text-start stat-card" data-filter="<?=$key?>"><div class="card-body"><div class="subheader"><?=$label?></div><div class="h2 mb-0" data-stat="<?=$key?>">0</div></div></button></div>
  <?php endforeach;?>
 </div>
 <div class="card">
  <div class="card-header"><h3 class="card-title">Daftar Transaksi</h3><div class="card-actions"><button class="btn btn-sm" id="refresh">Refresh</button></div></div>
  <div class="card-body border-bottom"><div class="row g-2 align-items-end">
   <div class="col-md"><label class="form-label">Cari</label><input id="search" class="form-control" placeholder="Invoice, customer, kode..."></div>
   <div class="col-md-2"><label class="form-label">Bulan</label><select id="month" class="form-select"><option value="all">Semua Bulan</option></select></div>
   <div class="col-md-3"><label class="form-label">Status</label><div class="btn-list"><?php foreach(['all'=>'Semua','paid'=>'Paid','not_paid'=>'Not Paid','overdue'=>'Overdue'] as $k=>$v):?><button class="btn btn-sm filter-btn" data-filter="<?=$k?>"><?=$v?></button><?php endforeach;?></div></div>
   <div class="col-auto"><button class="btn" id="reset">Reset</button></div>
  </div></div>
  <div class="alert alert-info m-3 d-none" id="bulk"><span id="bulk-count">0</span> item dipilih <button class="btn btn-sm btn-success ms-2" id="bulk-paid">Tandai Paid</button><button class="btn btn-sm ms-1" id="bulk-clear">Batal Pilih</button></div>
  <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th><input type="checkbox" id="check-all"></th><th>#</th><th>Invoice</th><th><button class="btn btn-link p-0" id="sort-date">Tgl Invoice ↕</button></th><th>Due</th><th>Customer</th><th class="text-end">Total</th><th>Disc</th><th>DP</th><th><button class="btn btn-link p-0" id="sort-status">Payment ↕</button></th><th>Due Status</th><th>Tgl Bayar</th><th>Aksi</th></tr></thead><tbody id="rows"></tbody></table></div>
  <div class="card-footer d-flex justify-content-between"><span id="page-info"></span><div class="btn-list"><button class="btn btn-sm" id="prev">Previous</button><button class="btn btn-sm" id="next">Next</button></div></div>
 </div>
</div>
<div class="modal" id="detail-modal"><div class="modal-content modal-content-xl"><div class="d-flex justify-content-between"><h3>Detail — <span id="detail-no"></span></h3><button class="btn-close" data-close></button></div><div id="detail-body"></div><div class="form-actions"><div id="detail-actions"></div><button class="btn btn-secondary" data-close>Tutup</button></div></div></div>
<div id="toast-container" class="position-fixed top-0 end-0 p-3" style="z-index:2000"></div>
<?php billing_page_end('<script src="/assets/js/billing/canonical-dashboard.js" defer></script>');?>
