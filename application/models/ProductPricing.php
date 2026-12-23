<?php

declare(strict_types=1);

function product_pricing_table_exists(PDO $pdo): bool
{
    static $checked = false;
    static $exists  = false;

    if ($checked) {
        return $exists;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = 'ms_product_pricing_rules'
    ");
    $stmt->execute();

    $checked = true;
    $exists  = (int) $stmt->fetchColumn() === 1;

    return $exists;
}

function product_pricing_fetch_rules(PDO $pdo, array $productIds): array
{
    if (empty($productIds) || !product_pricing_table_exists($pdo)) {
        return [];
    }

    $productIds   = array_values(array_unique(array_map('intval', $productIds)));
    $placeholders = [];
    $params       = [];

    foreach ($productIds as $index => $productId) {
        $key              = ':product_' . $index;
        $placeholders[]   = $key;
        $params[$key]     = $productId;
    }

    $stmt = $pdo->prepare('
        SELECT *
        FROM ms_product_pricing_rules
        WHERE mprr_mpr_id IN (' . implode(', ', $placeholders) . ")
          AND mprr_status IN ('active', 'scheduled')
        ORDER BY
            mprr_mpr_id ASC,
            CASE WHEN mprr_status = 'active' THEN 0 ELSE 1 END ASC,
            mprr_priority ASC,
            mprr_id DESC
    ");

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    }
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
