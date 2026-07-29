<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/application/configs/page_bootstrap.php';
require_once dirname(__DIR__,2).'/application/configs/csrf.php';
require_once dirname(__DIR__,2).'/application/models/CanonicalBilling.php';
bootstrap_page();billing_require_access();canonical_billing_pdo();
billing_page_start('Invoice Generator','BRIX Billing');
?>
<div id="invoice-app" data-csrf="<?=billing_esc(csrf_token())?>">
 <div class="d-flex justify-content-between align-items-center mb-4"><p class="text-secondary mb-0">Create and print professional invoices</p><div class="btn-list"><button class="btn" data-master-open="discs">Disc Master</button><button class="btn" data-master-open="customers">Customer Master</button><button class="btn" data-master-open="pads">Pad Master</button><a class="btn" href="/billing/dashboard">Dashboard</a><button class="btn" id="settings-open">Settings</button></div></div>
 <div class="card mb-4"><div class="card-header"><h3 class="card-title">Customer Details</h3></div><div class="card-body"><div class="row g-3">
  <div class="col-md-3"><label class="form-label">Customer Code</label><div class="input-group"><input class="form-control" id="customer-code"><button class="btn btn-primary" id="customer-lov">Search</button></div></div>
  <div class="col-md-5"><label class="form-label required">Customer Name</label><input class="form-control" id="customer-name" required></div>
  <div class="col-md-4"><label class="form-label required">Invoice Number</label><input class="form-control" id="invoice-number" required></div>
  <div class="col-md-6"><label class="form-label">Address</label><textarea class="form-control" id="customer-address" rows="3"></textarea></div>
  <div class="col-md-2"><label class="form-label">Postal Code</label><input class="form-control" id="customer-postal"></div>
  <div class="col-md-2"><label class="form-label">Invoice Date</label><input class="form-control" id="invoice-date" placeholder="dd/mm/yyyy"></div>
  <div class="col-md-2"><label class="form-label">Due Date</label><input class="form-control" id="due-date" placeholder="dd/mm/yyyy"></div>
  <div class="col-md-4"><label class="form-label">Phone Number</label><input class="form-control" id="customer-phone"></div>
  <div class="col-md-2"><label class="form-label">Discount %</label><input class="form-control" id="discount" type="number" value="0"></div>
  <div class="col-md-2"><label class="form-label">Down Payment %</label><input class="form-control" id="down-payment" type="number" min="0" max="100" value="0"></div>
 </div></div></div>
 <div class="card"><div class="card-header"><h3 class="card-title">Invoice Items</h3></div><div class="table-responsive"><table class="table" id="item-table"><thead><tr><th>Description</th><th>Rotor ID</th><th>MSC ID</th><th>Rate</th><th>Qty</th><th>Price</th><th></th></tr></thead><tbody></tbody></table></div><div class="card-footer d-flex justify-content-between"><button class="btn" id="add-row">+ Add Row</button><div class="h3">Total: <span id="total">Rp. 0</span></div></div></div>
 <div class="d-flex justify-content-end gap-2 mt-4"><button class="btn btn-success" id="excel-direct">Export Regular Excel</button><button class="btn btn-primary" id="generate-pdf">Print Invoice</button></div>
</div>
<div class="modal" id="lov-modal"><div class="modal-content modal-content-xl"><div class="d-flex justify-content-between"><h3 id="lov-title">LOV</h3><button class="btn-close" data-close></button></div><input class="form-control mb-3" id="lov-search" placeholder="Search..."><div class="table-responsive"><table class="table"><tbody id="lov-results"></tbody></table></div><button class="btn mt-2" id="lov-more">Load More</button></div></div>
<div class="modal" id="master-modal"><div class="modal-content modal-content-xl"><div class="d-flex justify-content-between"><h3 id="master-title">Master</h3><button class="btn-close" data-close></button></div><button class="btn btn-primary mb-3" id="master-add">Add</button><input class="form-control mb-3" id="master-search" placeholder="Search..."><div class="table-responsive"><table class="table"><tbody id="master-results"></tbody></table></div><button class="btn" id="master-more">Load More</button></div></div>
<div class="modal" id="master-form-modal"><div class="modal-content"><h3 id="master-form-title">Master</h3><form id="master-form"><input type="hidden" name="id"><div id="master-fields"></div><div class="form-actions"><button class="btn btn-primary">Save</button><button type="button" class="btn" data-close>Cancel</button></div></form></div></div>
<div class="modal" id="delete-modal"><div class="modal-content"><h3>Konfirmasi Hapus</h3><p>Data akan dihapus permanen.</p><div class="form-actions"><button class="btn btn-danger" id="delete-confirm">Hapus</button><button class="btn" data-close>Batal</button></div></div></div>
<div class="modal" id="save-modal"><div class="modal-content"><h3>Simpan Transaksi?</h3><p>PDF berhasil dibuat. Simpan transaksi ini ke dashboard?</p><div class="form-actions"><button class="btn btn-primary" id="save-yes">Simpan</button><button class="btn" id="save-skip">Lewati</button></div></div></div>
<div class="modal" id="settings-modal"><div class="modal-content"><h3>Settings</h3><label class="form-label">PDF Save Directory</label><input class="form-control mb-3" id="pdf-dir"><label class="form-label">Excel Save Directory</label><input class="form-control" id="excel-dir"><div class="form-actions"><button class="btn btn-primary" id="settings-save">Save</button><button class="btn" data-close>Cancel</button></div></div></div>
<div class="modal" id="sticker-modal"><div class="modal-content modal-content-lg"><iframe id="sticker-frame" style="width:100%;height:420px;border:0"></iframe><div class="form-actions"><button class="btn" id="sticker-print">Print</button><button class="btn btn-primary" id="sticker-save">Save PDF</button><button class="btn" data-close>Close</button></div></div></div>
<div id="loading" class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center" style="z-index:3000;background:#ffffffcc"><div class="spinner-border text-primary"></div></div><div id="toast-container" class="position-fixed top-0 end-0 p-3" style="z-index:3100"></div>
<?php billing_page_end('<script src="/assets/js/billing/canonical-invoice.js" defer></script>');?>
