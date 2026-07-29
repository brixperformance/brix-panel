<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/application/models/CanonicalBilling.php';

$source = rtrim((string) ($argv[1] ?? ''), DIRECTORY_SEPARATOR);
if ($source === '' || !is_dir($source)) {
    fwrite(STDERR, "Usage: php tools/import-canonical-json.php /path/to/aplikasi-2\n");
    exit(1);
}

function import_json(string $path): array
{
    $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new RuntimeException("Invalid JSON array: {$path}");
    }
    return $decoded;
}

$pdo = canonical_billing_pdo();
$customers = import_json($source . '/ms_account.json');
$discs = import_json($source . '/msc_data_merged.json');
$pads = import_json($source . '/pad_data.json');
$transactions = import_json($source . '/transactions.json');

$counts = ['customers' => 0, 'discs' => 0, 'pads' => 0, 'transactions' => 0];
$pdo->beginTransaction();
try {
    $customer = $pdo->prepare(
        'INSERT INTO cb_customers (code,name,address,postal_code,phone,discount)
         VALUES (:code,:name,:address,:postal,:phone,:discount)
         ON DUPLICATE KEY UPDATE name=VALUES(name),address=VALUES(address),
         postal_code=VALUES(postal_code),phone=VALUES(phone),discount=VALUES(discount)'
    );
    foreach ($customers as $row) {
        $customer->execute([
            ':code' => (string) ($row['macc_id'] ?? ''),
            ':name' => (string) ($row['macc_name'] ?? ''),
            ':address' => $row['macc_address'] ?? null,
            ':postal' => $row['macc_postal_code'] ?? null,
            ':phone' => $row['macc_phone_number'] ?? null,
            ':discount' => (float) ($row['macc_discount'] ?? 0),
        ]);
        $counts['customers']++;
    }

    $disc = $pdo->prepare(
        'INSERT INTO cb_discs (msc_id,msc_mrot_id,brand,model,type)
         VALUES (:msc,:mrot,:brand,:model,:type)
         ON DUPLICATE KEY UPDATE brand=VALUES(brand),model=VALUES(model),type=VALUES(type)'
    );
    foreach ($discs as $row) {
        foreach ((array) ($row['msc_mrot_id'] ?? []) as $mrot) {
            $disc->execute([
                ':msc' => (string) ($row['msc_id'] ?? ''),
                ':mrot' => (string) $mrot,
                ':brand' => $row['msc_brand'] ?? null,
                ':model' => $row['msc_model'] ?? null,
                ':type' => $row['msc_type'] ?? null,
            ]);
            $counts['discs']++;
        }
    }

    $pad = $pdo->prepare(
        'INSERT INTO cb_pads (pad_id,car_type,full_type,rate)
         VALUES (:id,:car_type,:full_type,:rate)
         ON DUPLICATE KEY UPDATE car_type=VALUES(car_type),full_type=VALUES(full_type),rate=VALUES(rate)'
    );
    foreach ($pads as $row) {
        $pad->execute([
            ':id' => (string) ($row['pad_id'] ?? ''),
            ':car_type' => $row['pad_car_type'] ?? null,
            ':full_type' => $row['pad_full_type'] ?? null,
            ':rate' => (float) ($row['pad_price'] ?? 0),
        ]);
        $counts['pads']++;
    }

    $find = $pdo->prepare('SELECT id FROM cb_transactions WHERE invoice_number=:number FOR UPDATE');
    $upsert = $pdo->prepare(
        "INSERT INTO cb_transactions
         (invoice_number,invoice_date,due_date,status,customer_code,customer_name,discount,
          down_payment,recorded_at,dp_paid_date,paid_date,excel_exported,dp_excel_exported,
          full_excel_exported,created_by,updated_by)
         VALUES (:number,:invoice_date,:due_date,:status,:customer_code,:customer_name,:discount,
          :down_payment,:recorded_at,:dp_paid_date,:paid_date,:excel_exported,:dp_excel_exported,
          :full_excel_exported,'json-import','json-import')
         ON DUPLICATE KEY UPDATE invoice_date=VALUES(invoice_date),due_date=VALUES(due_date),
          status=VALUES(status),customer_code=VALUES(customer_code),customer_name=VALUES(customer_name),
          discount=VALUES(discount),down_payment=VALUES(down_payment),recorded_at=VALUES(recorded_at),
          dp_paid_date=VALUES(dp_paid_date),paid_date=VALUES(paid_date),
          excel_exported=VALUES(excel_exported),dp_excel_exported=VALUES(dp_excel_exported),
          full_excel_exported=VALUES(full_excel_exported),updated_by='json-import'"
    );
    $item = $pdo->prepare(
        'INSERT INTO cb_transaction_items
         (transaction_id,line_no,desc_top,desc_bottom,rotor_id,msc_id,rate,qty,price)
         VALUES (:transaction,:line,:top,:bottom,:rotor,:msc,:rate,:qty,:price)'
    );
    foreach ($transactions as $row) {
        $number = (string) ($row['invoice_number'] ?? '');
        $upsert->execute([
            ':number' => $number,
            ':invoice_date' => $row['invoice_date'] ?? null,
            ':due_date' => $row['due_date'] ?? null,
            ':status' => $row['status'] ?? 'not_paid',
            ':customer_code' => $row['customer_code'] ?? null,
            ':customer_name' => (string) ($row['customer_name'] ?? ''),
            ':discount' => (float) ($row['discount'] ?? 0),
            ':down_payment' => (float) ($row['down_payment'] ?? 0),
            ':recorded_at' => $row['recorded_at'] ?? date('Y-m-d H:i:s'),
            ':dp_paid_date' => $row['dp_paid_date'] ?? null,
            ':paid_date' => $row['paid_date'] ?? null,
            ':excel_exported' => !empty($row['excel_exported']) ? 1 : 0,
            ':dp_excel_exported' => !empty($row['dp_excel_exported']) ? 1 : 0,
            ':full_excel_exported' => !empty($row['full_excel_exported']) ? 1 : 0,
        ]);
        $find->execute([':number' => $number]);
        $transactionId = (int) $find->fetchColumn();
        $pdo->prepare('DELETE FROM cb_transaction_items WHERE transaction_id=:id')
            ->execute([':id' => $transactionId]);
        foreach ((array) ($row['items'] ?? []) as $line => $detail) {
            $item->execute([
                ':transaction' => $transactionId,
                ':line' => $line + 1,
                ':top' => $detail['desc_top'] ?? null,
                ':bottom' => $detail['desc_bottom'] ?? null,
                ':rotor' => $detail['rotor_id'] ?? null,
                ':msc' => $detail['msc_id'] ?? null,
                ':rate' => (float) ($detail['rate'] ?? 0),
                ':qty' => (float) ($detail['qty'] ?? 0),
                ':price' => (float) ($detail['price'] ?? 0),
            ]);
        }
        $counts['transactions']++;
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

echo json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
