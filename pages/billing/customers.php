<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';

bootstrap_page();
billing_require_access();
$pdo = get_billing_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
        billing_redirect('/billing/customers', '', 'Invalid request token.');
    }
    try {
        $action = (string) ($_POST['action'] ?? 'save');
        $id = max(0, (int) ($_POST['id'] ?? 0));
        if ($action === 'toggle' && $id > 0) {
            $beforeStmt = $pdo->prepare('SELECT msc_id, msc_legacy_id, msc_name, msc_is_active FROM ms_customers WHERE msc_id = :id');
            $beforeStmt->execute([':id' => $id]);
            $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
            if (!$before) {
                throw new RuntimeException('Customer tidak ditemukan.');
            }
            $newActive = (int) $before['msc_is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE ms_customers SET msc_is_active = :active, msc_updated_by = :actor WHERE msc_id = :id')->execute([':active' => $newActive, ':actor' => billing_actor_id(), ':id' => $id]);
            billing_audit($pdo, 'TOGGLE_CUSTOMER', 'customer', $id, (string) $before['msc_legacy_id'], $before, ['msc_is_active' => $newActive]);
            billing_redirect('/billing/customers', 'Customer status updated.');
        }

        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 160);
        if ($name === '') {
            throw new RuntimeException('Customer name wajib diisi.');
        }
        $data = [
            ':legacy' => mb_substr(trim((string) ($_POST['legacy_id'] ?? '')), 0, 64) ?: null,
            ':name' => $name,
            ':phone' => mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 40) ?: null,
            ':address' => trim((string) ($_POST['address'] ?? '')) ?: null,
            ':postal' => mb_substr(trim((string) ($_POST['postal_code'] ?? '')), 0, 20) ?: null,
            ':tax' => mb_substr(trim((string) ($_POST['tax_id'] ?? '')), 0, 64) ?: null,
            ':discount' => min(100, billing_parse_amount($_POST['discount'] ?? 0)),
            ':notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
            ':actor' => billing_actor_id(),
        ];
        $before = null;
        if ($id > 0) {
            $beforeStmt = $pdo->prepare('SELECT * FROM ms_customers WHERE msc_id = :id');
            $beforeStmt->execute([':id' => $id]);
            $before = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $stmt = $pdo->prepare('UPDATE ms_customers SET msc_legacy_id=:legacy, msc_name=:name, msc_phone=:phone, msc_address=:address, msc_postal_code=:postal, msc_tax_id=:tax, msc_default_discount_percent=:discount, msc_notes=:notes, msc_updated_by=:actor WHERE msc_id=:id');
            $stmt->execute($data + [':id' => $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO ms_customers (msc_legacy_id,msc_name,msc_phone,msc_address,msc_postal_code,msc_tax_id,msc_default_discount_percent,msc_notes,msc_created_by,msc_updated_by) VALUES (:legacy,:name,:phone,:address,:postal,:tax,:discount,:notes,:actor,:actor)');
            $stmt->execute($data);
            $id = (int) $pdo->lastInsertId();
        }
        billing_audit($pdo, $before ? 'UPDATE_CUSTOMER' : 'CREATE_CUSTOMER', 'customer', $id, $data[':legacy'], $before, ['name' => $name, 'phone' => $data[':phone'], 'discount' => $data[':discount']]);
        billing_redirect('/billing/customers', $before ? 'Customer updated.' : 'Customer created.');
    } catch (Throwable $e) {
        billing_redirect('/billing/customers', '', billing_public_error($e));
    }
}

$query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$params = [];
$where = '';
if ($query !== '') {
    $where = 'WHERE msc_name LIKE :q OR msc_legacy_id LIKE :q OR msc_phone LIKE :q';
    $params[':q'] = '%' . $query . '%';
}
$stmt = $pdo->prepare("SELECT c.*, (SELECT COUNT(*) FROM tr_invoices i WHERE i.tri_msc_id=c.msc_id) invoice_count FROM ms_customers c $where ORDER BY c.msc_is_active DESC,c.msc_name ASC LIMIT 250");
$stmt->execute($params);
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
billing_page_start('Customers'); billing_flash(); ?>
<div class="card"><div class="card-header"><h3 class="card-title">Offline Customers</h3><div class="card-actions"><button type="button" class="btn btn-primary" id="add-billing-customer-btn">Add Customer</button></div></div><div class="card-body border-bottom"><form method="get" class="row g-2"><div class="col"><input class="form-control" name="q" value="<?= billing_esc($query) ?>" placeholder="Search code, name, or phone"></div><div class="col-auto"><button class="btn btn-primary">Search</button></div></form></div><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Customer</th><th>Contact</th><th>Discount</th><th>Invoices</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($customers as $customer): ?><tr><td><div class="fw-medium"><?= billing_esc($customer['msc_name']) ?></div><div class="text-secondary small"><?= billing_esc($customer['msc_legacy_id'] ?: '-') ?></div></td><td><?= billing_esc($customer['msc_phone'] ?: '-') ?><div class="text-secondary small text-truncate" style="max-width:420px"><?= billing_esc($customer['msc_address'] ?: '-') ?></div></td><td><?= billing_esc((string) $customer['msc_default_discount_percent']) ?>%</td><td><?= number_format((int) $customer['invoice_count']) ?></td><td><span class="badge <?= (int) $customer['msc_is_active'] === 1 ? 'bg-success-lt text-success' : 'bg-secondary-lt text-secondary' ?>"><?= (int) $customer['msc_is_active'] === 1 ? 'ACTIVE' : 'INACTIVE' ?></span></td><td><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-primary edit-billing-customer-btn" data-id="<?= (int) $customer['msc_id'] ?>" data-legacy-id="<?= billing_esc($customer['msc_legacy_id']) ?>" data-name="<?= billing_esc($customer['msc_name']) ?>" data-phone="<?= billing_esc($customer['msc_phone']) ?>" data-address="<?= billing_esc($customer['msc_address']) ?>" data-postal-code="<?= billing_esc($customer['msc_postal_code']) ?>" data-tax-id="<?= billing_esc($customer['msc_tax_id']) ?>" data-discount="<?= billing_esc($customer['msc_default_discount_percent']) ?>" data-notes="<?= billing_esc($customer['msc_notes']) ?>">Edit</button><form method="post" action="/billing/customers"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $customer['msc_id'] ?>"><button type="submit" class="btn btn-sm btn-outline-secondary"><?= (int) $customer['msc_is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button></form></div></td></tr><?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="6" class="text-center text-secondary py-4">No customers found.</td></tr><?php endif; ?>
</tbody></table></div></div>

<?php foreach (['create' => 'Create Customer', 'edit' => 'Edit Customer'] as $mode => $modalTitle): $prefix = $mode . '-billing-customer'; ?>
<div id="<?= $prefix ?>-modal" class="modal"><div class="modal-content modal-content-lg"><h3><?= $modalTitle ?></h3><form method="post" action="/billing/customers" id="<?= $prefix ?>-form"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="id" id="<?= $prefix ?>-id" value="0"><div class="row"><div class="col-md-4"><div class="form-row"><label for="<?= $prefix ?>-legacy">Legacy Code</label><input id="<?= $prefix ?>-legacy" name="legacy_id" maxlength="64"></div></div><div class="col-md-8"><div class="form-row"><label for="<?= $prefix ?>-name">Name</label><input id="<?= $prefix ?>-name" name="name" maxlength="160" required></div></div></div><div class="row"><div class="col-md-6"><div class="form-row"><label for="<?= $prefix ?>-phone">Phone</label><input id="<?= $prefix ?>-phone" name="phone" maxlength="40"></div></div><div class="col-md-3"><div class="form-row"><label for="<?= $prefix ?>-postal">Postal Code</label><input id="<?= $prefix ?>-postal" name="postal_code" maxlength="20"></div></div><div class="col-md-3"><div class="form-row"><label for="<?= $prefix ?>-tax">Tax ID</label><input id="<?= $prefix ?>-tax" name="tax_id" maxlength="64"></div></div></div><div class="form-row"><label for="<?= $prefix ?>-address">Address</label><textarea id="<?= $prefix ?>-address" name="address" rows="3"></textarea></div><div class="row"><div class="col-md-4"><div class="form-row"><label for="<?= $prefix ?>-discount">Default Discount %</label><input id="<?= $prefix ?>-discount" name="discount" type="number" min="0" max="100" step="0.01" value="0"></div></div><div class="col-md-8"><div class="form-row"><label for="<?= $prefix ?>-notes">Notes</label><textarea id="<?= $prefix ?>-notes" name="notes" rows="2"></textarea></div></div></div><div class="form-actions"><button type="submit" class="btn-save"><?= $mode === 'create' ? 'Create Customer' : 'Save Changes' ?></button><button type="button" class="btn-cancel close-billing-customer-modal" data-modal="<?= $prefix ?>-modal">Cancel</button></div></form></div></div>
<?php endforeach; ?>
<?php billing_page_end('<script src="/assets/js/billing/modals.js" defer></script>');
