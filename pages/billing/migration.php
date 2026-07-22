<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/application/configs/page_bootstrap.php';
require_once dirname(__DIR__, 2) . '/application/configs/csrf.php';
require_once dirname(__DIR__, 2) . '/application/models/Billing.php';
require_once dirname(__DIR__, 2) . '/application/models/BillingLookup.php';

bootstrap_page();
billing_require_access();
$pdo = get_billing_pdo();
$shop = get_shop_pdo();

// This authenticated JSON mode deliberately shares the existing migration route,
// so invoice/migration UIs can reuse the same lookup strategy without a new route.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['lookup'])) {
    $lookup = (string) $_GET['lookup'];
    $query = (string) ($_GET['q'] ?? '');
    $results = match ($lookup) {
        'products' => billing_lookup_products($shop, $query),
        'vehicles' => billing_lookup_vehicles($shop, $query),
        default => null,
    };
    if ($results === null) {
        http_response_code(400);
        $results = [];
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
        billing_redirect('/billing/migration', '', 'Invalid request token.');
    }
    $entity = (string) ($_POST['entity'] ?? '');
    $tab = $entity === 'vehicle' ? 'vehicles' : 'products';
    try {
        $candidateId = max(0, (int) ($_POST['candidate_id'] ?? 0));
        $action = (string) ($_POST['action'] ?? 'confirm');
        if (!in_array($action, ['confirm', 'ignore', 'manual'], true) || $candidateId <= 0) {
            throw new RuntimeException('Mapping action tidak valid.');
        }
        $pdo->beginTransaction();
        if ($entity === 'product') {
            $stmt = $pdo->prepare('SELECT * FROM map_legacy_products WHERE mlp_id=:id FOR UPDATE');
            $stmt->execute([':id' => $candidateId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Product mapping tidak ditemukan.');

            if ($action === 'manual') {
                $product = billing_lookup_product_by_id($shop, max(0, (int) ($_POST['shop_id'] ?? 0)));
                if (!$product) throw new RuntimeException('Produk Shop tidak ditemukan atau tidak aktif.');
                $upsert = $pdo->prepare("INSERT INTO map_legacy_products
                    (mlp_legacy_source,mlp_legacy_product_code,mlp_shop_product_id,mlp_shop_product_code_snapshot,mlp_shop_product_name_snapshot,mlp_match_method,mlp_match_status,mlp_is_selected,mlp_review_notes,mlp_reviewed_by,mlp_reviewed_at)
                    VALUES (:source,:legacy,:shop_id,:code,:name,'MANUAL','CONFIRMED',1,:notes,:actor,NOW()) AS new
                    ON DUPLICATE KEY UPDATE mlp_shop_product_code_snapshot=new.mlp_shop_product_code_snapshot,mlp_shop_product_name_snapshot=new.mlp_shop_product_name_snapshot,mlp_match_method='MANUAL',mlp_match_status='CONFIRMED',mlp_is_selected=1,mlp_review_notes=new.mlp_review_notes,mlp_reviewed_by=new.mlp_reviewed_by,mlp_reviewed_at=NOW(),mlp_id=LAST_INSERT_ID(mlp_id)");
                $notes = mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500) ?: 'Manual Shop product selection';
                $upsert->execute([':source' => $row['mlp_legacy_source'], ':legacy' => $row['mlp_legacy_product_code'], ':shop_id' => $product['id'], ':code' => $product['code'], ':name' => $product['name'], ':notes' => $notes, ':actor' => billing_actor_id()]);
                $selectedId = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE map_legacy_products SET mlp_is_selected=0,mlp_match_status=CASE WHEN mlp_shop_product_id IS NULL THEN \'NOT_FOUND\' ELSE \'REVIEW_REQUIRED\' END WHERE mlp_legacy_source=:source AND mlp_legacy_product_code=:legacy AND mlp_id<>:id')->execute([':source' => $row['mlp_legacy_source'], ':legacy' => $row['mlp_legacy_product_code'], ':id' => $selectedId]);
                billing_audit($pdo, 'MANUAL_PRODUCT_MAPPING', 'product_mapping', $selectedId, (string) $row['mlp_legacy_product_code'], null, ['shop_product_id' => $product['id'], 'shop_product_code' => $product['code'], 'status' => 'CONFIRMED']);
            } else {
                if ($action === 'confirm' && !$row['mlp_shop_product_id']) throw new RuntimeException('Pilih manual candidate Shop terlebih dahulu.');
                $pdo->prepare("UPDATE map_legacy_products SET mlp_is_selected=0,mlp_match_status=CASE WHEN mlp_shop_product_id IS NULL THEN 'NOT_FOUND' ELSE 'REVIEW_REQUIRED' END WHERE mlp_legacy_source=:source AND mlp_legacy_product_code=:code")->execute([':source' => $row['mlp_legacy_source'], ':code' => $row['mlp_legacy_product_code']]);
                $pdo->prepare('UPDATE map_legacy_products SET mlp_is_selected=:selected,mlp_match_status=:status,mlp_review_notes=:notes,mlp_reviewed_by=:actor,mlp_reviewed_at=NOW() WHERE mlp_id=:id')->execute([':selected' => $action === 'confirm' ? 1 : 0, ':status' => $action === 'confirm' ? 'CONFIRMED' : 'IGNORED', ':notes' => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500) ?: null, ':actor' => billing_actor_id(), ':id' => $candidateId]);
                billing_audit($pdo, strtoupper($action) . '_PRODUCT_MAPPING', 'product_mapping', $candidateId, (string) $row['mlp_legacy_product_code'], null, ['shop_product_id' => $row['mlp_shop_product_id'], 'status' => $action === 'confirm' ? 'CONFIRMED' : 'IGNORED']);
            }
        } elseif ($entity === 'vehicle') {
            $stmt = $pdo->prepare('SELECT * FROM map_legacy_vehicles WHERE mlv_id=:id FOR UPDATE');
            $stmt->execute([':id' => $candidateId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Vehicle mapping tidak ditemukan.');

            if ($action === 'manual') {
                $vehicle = billing_lookup_vehicle_by_id($shop, max(0, (int) ($_POST['shop_id'] ?? 0)));
                if (!$vehicle) throw new RuntimeException('Kendaraan Shop tidak ditemukan atau tidak aktif.');
                $notes = mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500) ?: 'Manual Shop vehicle selection';
                $upsert = $pdo->prepare("INSERT INTO map_legacy_vehicles
                    (mlv_legacy_msc_id,mlv_legacy_brand_code,mlv_legacy_brand_name,mlv_legacy_model,mlv_legacy_type,mlv_shop_brand_id,mlv_shop_car_id,mlv_shop_car_name_snapshot,mlv_match_method,mlv_match_status,mlv_is_selected,mlv_review_notes,mlv_reviewed_by,mlv_reviewed_at)
                    VALUES (:legacy,:legacy_brand_code,:legacy_brand_name,:legacy_model,:legacy_type,:brand_id,:car_id,:car_name,'MANUAL','CONFIRMED',1,:notes,:actor,NOW()) AS new
                    ON DUPLICATE KEY UPDATE mlv_shop_brand_id=new.mlv_shop_brand_id,mlv_shop_car_name_snapshot=new.mlv_shop_car_name_snapshot,mlv_match_method='MANUAL',mlv_match_status='CONFIRMED',mlv_is_selected=1,mlv_review_notes=new.mlv_review_notes,mlv_reviewed_by=new.mlv_reviewed_by,mlv_reviewed_at=NOW(),mlv_id=LAST_INSERT_ID(mlv_id)");
                $upsert->execute([':legacy' => $row['mlv_legacy_msc_id'], ':legacy_brand_code' => $row['mlv_legacy_brand_code'], ':legacy_brand_name' => $row['mlv_legacy_brand_name'], ':legacy_model' => $row['mlv_legacy_model'], ':legacy_type' => $row['mlv_legacy_type'], ':brand_id' => $vehicle['brand_id'], ':car_id' => $vehicle['id'], ':car_name' => $vehicle['brand_name'] . ' · ' . $vehicle['name'], ':notes' => $notes, ':actor' => billing_actor_id()]);
                $selectedId = (int) $pdo->lastInsertId();
                $pdo->prepare("UPDATE map_legacy_vehicles SET mlv_is_selected=0,mlv_match_status=CASE WHEN mlv_shop_car_id IS NULL THEN 'NOT_FOUND' ELSE 'REVIEW_REQUIRED' END WHERE mlv_legacy_msc_id=:legacy AND mlv_id<>:id")->execute([':legacy' => $row['mlv_legacy_msc_id'], ':id' => $selectedId]);
                billing_audit($pdo, 'MANUAL_VEHICLE_MAPPING', 'vehicle_mapping', $selectedId, (string) $row['mlv_legacy_msc_id'], null, ['shop_car_id' => $vehicle['id'], 'shop_brand_id' => $vehicle['brand_id'], 'status' => 'CONFIRMED']);
            } else {
                if ($action === 'confirm' && !$row['mlv_shop_car_id']) throw new RuntimeException('Pilih manual candidate Shop terlebih dahulu.');
                $pdo->prepare("UPDATE map_legacy_vehicles SET mlv_is_selected=0,mlv_match_status=CASE WHEN mlv_shop_car_id IS NULL THEN 'NOT_FOUND' ELSE 'REVIEW_REQUIRED' END WHERE mlv_legacy_msc_id=:legacy")->execute([':legacy' => $row['mlv_legacy_msc_id']]);
                $pdo->prepare('UPDATE map_legacy_vehicles SET mlv_is_selected=:selected,mlv_match_status=:status,mlv_review_notes=:notes,mlv_reviewed_by=:actor,mlv_reviewed_at=NOW() WHERE mlv_id=:id')->execute([':selected' => $action === 'confirm' ? 1 : 0, ':status' => $action === 'confirm' ? 'CONFIRMED' : 'IGNORED', ':notes' => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 500) ?: null, ':actor' => billing_actor_id(), ':id' => $candidateId]);
                billing_audit($pdo, strtoupper($action) . '_VEHICLE_MAPPING', 'vehicle_mapping', $candidateId, (string) $row['mlv_legacy_msc_id'], null, ['shop_car_id' => $row['mlv_shop_car_id'], 'status' => $action === 'confirm' ? 'CONFIRMED' : 'IGNORED']);
            }
        } else {
            throw new RuntimeException('Mapping type tidak valid.');
        }
        $pdo->commit();
        billing_redirect('/billing/migration', 'Mapping updated.', '', ['tab' => $tab]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        billing_redirect('/billing/migration', '', billing_public_error($e), ['tab' => $tab]);
    }
}

$tab = in_array($_GET['tab'] ?? 'overview', ['overview', 'products', 'vehicles', 'history'], true) ? (string) ($_GET['tab'] ?? 'overview') : 'overview';
$status = mb_substr(strtoupper(trim((string) ($_GET['status'] ?? ''))), 0, 32);
$summary = $pdo->query("SELECT
 (SELECT COUNT(DISTINCT mlp_legacy_product_code) FROM map_legacy_products) products_total,
 (SELECT COUNT(DISTINCT mlp_legacy_product_code) FROM map_legacy_products WHERE mlp_match_status='CONFIRMED' AND mlp_is_selected=1) products_confirmed,
 (SELECT COUNT(DISTINCT mlp_legacy_product_code) FROM map_legacy_products WHERE mlp_match_status='REVIEW_REQUIRED') products_review,
 (SELECT COUNT(DISTINCT mlp_legacy_product_code) FROM map_legacy_products WHERE mlp_match_status='NOT_FOUND') products_missing,
 (SELECT COUNT(DISTINCT mlv_legacy_msc_id) FROM map_legacy_vehicles) vehicles_total,
 (SELECT COUNT(DISTINCT mlv_legacy_msc_id) FROM map_legacy_vehicles WHERE mlv_match_status='CONFIRMED' AND mlv_is_selected=1) vehicles_confirmed,
 (SELECT COUNT(DISTINCT mlv_legacy_msc_id) FROM map_legacy_vehicles WHERE mlv_match_status='REVIEW_REQUIRED') vehicles_review,
 (SELECT COUNT(*) FROM log_migration) migration_runs")->fetch(PDO::FETCH_ASSOC) ?: [];
$products = $vehicles = $history = [];
if ($tab === 'products') { $where = $status !== '' ? 'WHERE mlp_match_status=:status' : ''; $stmt = $pdo->prepare("SELECT * FROM map_legacy_products $where ORDER BY mlp_legacy_product_code,mlp_is_selected DESC,mlp_shop_product_name_snapshot LIMIT 500"); $stmt->execute($status !== '' ? [':status' => $status] : []); $products = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []; }
if ($tab === 'vehicles') { $where = $status !== '' ? 'WHERE mlv_match_status=:status' : ''; $stmt = $pdo->prepare("SELECT * FROM map_legacy_vehicles $where ORDER BY mlv_legacy_msc_id,mlv_is_selected DESC,mlv_shop_car_name_snapshot LIMIT 500"); $stmt->execute($status !== '' ? [':status' => $status] : []); $vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []; }
if ($tab === 'history') $history = $pdo->query('SELECT * FROM log_migration ORDER BY lm_created_at DESC,lm_id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

function mapping_filter(string $tab, string $status): void { ?>
    <div class="card-body border-bottom"><form class="row g-2"><input type="hidden" name="tab" value="<?= billing_esc($tab) ?>"><div class="col-auto"><select class="form-select" name="status"><option value="">All statuses</option><?php foreach (['AUTO_MATCHED','REVIEW_REQUIRED','CONFIRMED','NOT_FOUND','IGNORED'] as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div><div class="col-auto"><button class="btn btn-primary">Filter</button></div></form></div><?php
}

billing_page_start('Migration Center'); billing_flash(); ?>
<div class="card mb-4"><div class="card-header"><ul class="nav nav-tabs card-header-tabs"><?php foreach (['overview'=>'Overview','products'=>'Product Mapping','vehicles'=>'Vehicle Mapping','history'=>'Migration History'] as $key=>$label): ?><li class="nav-item"><a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="?tab=<?= $key ?>"><?= $label ?></a></li><?php endforeach; ?></ul></div>
<?php if ($tab === 'overview'): ?><div class="card-body"><div class="alert alert-info">Migration data is isolated in <strong>brix_billing</strong>. Manual selection snapshots an active Shop candidate without changing brix_shop.</div><div class="row row-cards"><?php foreach ([['Product Codes','products_total'],['Products Confirmed','products_confirmed'],['Products Review','products_review'],['Products Missing','products_missing'],['Vehicle Records','vehicles_total'],['Vehicles Confirmed','vehicles_confirmed'],['Vehicles Review','vehicles_review'],['Migration Runs','migration_runs']] as [$label,$key]): ?><div class="col-md-3"><div class="card card-sm"><div class="card-body"><div class="subheader"><?= billing_esc($label) ?></div><div class="h1"><?= number_format((int)($summary[$key] ?? 0)) ?></div></div></div></div><?php endforeach; ?></div></div>
<?php elseif ($tab === 'products'): mapping_filter('products', $status); ?><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Legacy</th><th>Shop Candidate</th><th>Method</th><th>Status</th><th>Review / Manual Match</th></tr></thead><tbody><?php foreach ($products as $row): ?><tr><td><strong><?= billing_esc($row['mlp_legacy_product_code']) ?></strong><div class="text-secondary small"><?= billing_esc($row['mlp_legacy_source']) ?></div></td><td><?= billing_esc($row['mlp_shop_product_name_snapshot'] ?: 'No candidate') ?><div class="text-secondary small">ID <?= billing_esc($row['mlp_shop_product_id'] ?: '-') ?> · <?= billing_esc($row['mlp_shop_product_code_snapshot'] ?: '-') ?></div></td><td><?= billing_esc($row['mlp_match_method']) ?></td><td><span class="badge <?= billing_status_badge((string)$row['mlp_match_status']) ?>"><?= billing_esc($row['mlp_match_status']) ?></span><?php if ((int)$row['mlp_is_selected'] === 1): ?> <span class="badge bg-primary-lt text-primary">SELECTED</span><?php endif; ?></td><td><form method="post" class="mapping-form" data-lookup="products"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="entity" value="product"><input type="hidden" name="candidate_id" value="<?= (int)$row['mlp_id'] ?>"><input type="hidden" name="shop_id" class="mapping-shop-id"><div class="d-flex gap-1 mb-1"><?php if ($row['mlp_shop_product_id']): ?><button name="action" value="confirm" class="btn btn-sm btn-success">Confirm</button><?php endif; ?><button name="action" value="ignore" class="btn btn-sm btn-outline-secondary">Ignore</button><button type="button" class="btn btn-sm btn-outline-primary mapping-manual-toggle">Manual</button></div><div class="mapping-manual d-none"><input class="form-control form-control-sm mapping-search" placeholder="Search SKU, part number, product..." autocomplete="off"><div class="list-group mapping-results"></div><input class="form-control form-control-sm mt-1" name="notes" maxlength="500" placeholder="Review notes"><button name="action" value="manual" class="btn btn-sm btn-primary mt-1 mapping-save" disabled>Save manual match</button></div></form></td></tr><?php endforeach; ?></tbody></table></div>
<?php elseif ($tab === 'vehicles'): mapping_filter('vehicles', $status); ?><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Legacy Vehicle</th><th>Shop Candidate</th><th>Status</th><th>Review / Manual Match</th></tr></thead><tbody><?php foreach ($vehicles as $row): ?><tr><td><strong><?= billing_esc($row['mlv_legacy_msc_id']) ?></strong><div class="text-secondary small"><?= billing_esc($row['mlv_legacy_brand_name'].' · '.$row['mlv_legacy_model'].' · '.$row['mlv_legacy_type']) ?></div></td><td><?= billing_esc($row['mlv_shop_car_name_snapshot'] ?: 'No candidate') ?><div class="text-secondary small">Car ID <?= billing_esc($row['mlv_shop_car_id'] ?: '-') ?></div></td><td><span class="badge <?= billing_status_badge((string)$row['mlv_match_status']) ?>"><?= billing_esc($row['mlv_match_status']) ?></span><?php if ((int)$row['mlv_is_selected'] === 1): ?> <span class="badge bg-primary-lt text-primary">SELECTED</span><?php endif; ?></td><td><form method="post" class="mapping-form" data-lookup="vehicles"><input type="hidden" name="csrf_token" value="<?= billing_esc(csrf_token()) ?>"><input type="hidden" name="entity" value="vehicle"><input type="hidden" name="candidate_id" value="<?= (int)$row['mlv_id'] ?>"><input type="hidden" name="shop_id" class="mapping-shop-id"><div class="d-flex gap-1 mb-1"><?php if ($row['mlv_shop_car_id']): ?><button name="action" value="confirm" class="btn btn-sm btn-success">Confirm</button><?php endif; ?><button name="action" value="ignore" class="btn btn-sm btn-outline-secondary">Ignore</button><button type="button" class="btn btn-sm btn-outline-primary mapping-manual-toggle">Manual</button></div><div class="mapping-manual d-none"><input class="form-control form-control-sm mapping-search" placeholder="Search brand, model, car code..." autocomplete="off"><div class="list-group mapping-results"></div><input class="form-control form-control-sm mt-1" name="notes" maxlength="500" placeholder="Review notes"><button name="action" value="manual" class="btn btn-sm btn-primary mt-1 mapping-save" disabled>Save manual match</button></div></form></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Batch</th><th>Source</th><th>Entity</th><th>Result</th><th>Status</th><th>Finished</th></tr></thead><tbody><?php foreach ($history as $row): ?><tr><td><?= billing_esc($row['lm_batch_key']) ?></td><td><?= billing_esc($row['lm_source_file']) ?></td><td><?= billing_esc($row['lm_entity_type']) ?></td><td><?= number_format((int)$row['lm_success_records']) ?> / <?= number_format((int)$row['lm_total_records']) ?></td><td><span class="badge <?= billing_status_badge((string)$row['lm_status']) ?>"><?= billing_esc($row['lm_status']) ?></span></td><td><?= billing_esc($row['lm_finished_at'] ?: '-') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php billing_page_end('<script src="/assets/js/billing/migration.js" defer></script>');
