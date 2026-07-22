<?php

declare(strict_types=1);

/**
 * Read-only Shop lookups shared by migration review and invoice composition.
 * Billing stores Shop IDs as external references; callers must snapshot labels.
 */
function billing_lookup_products(PDO $shop, string $query, int $limit = 20): array
{
    $query = mb_substr(trim($query), 0, 100);
    if (mb_strlen($query) < 2) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    $like = '%' . $query . '%';
    $stmt = $shop->prepare("SELECT p.mpr_id AS id,
            COALESCE(NULLIF(p.mpr_sku,''), NULLIF(p.mpr_part_number,''), CONCAT('PRODUCT-',p.mpr_id)) AS code,
            p.mpr_sku AS sku, p.mpr_part_number AS part_number, p.mpr_title AS name,
            p.mpr_price AS price, t.mpt_code AS product_type
        FROM ms_products p
        JOIN ms_product_types t ON t.mpt_id=p.mpr_mpt_id
        WHERE p.mpr_is_active='Y'
          AND (p.mpr_sku LIKE :sku OR p.mpr_part_number LIKE :part OR p.mpr_title LIKE :title)
        ORDER BY CASE WHEN p.mpr_sku=:exact_sku OR p.mpr_part_number=:exact_part THEN 0 ELSE 1 END,
                 p.mpr_title, p.mpr_id
        LIMIT {$limit}");
    $stmt->execute([':sku' => $like, ':part' => $like, ':title' => $like, ':exact_sku' => $query, ':exact_part' => $query]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function billing_lookup_vehicles(PDO $shop, string $query, int $limit = 20): array
{
    $query = mb_substr(trim($query), 0, 100);
    if (mb_strlen($query) < 2) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    $like = '%' . $query . '%';
    $stmt = $shop->prepare("SELECT c.mcr_id AS id, c.mcr_code AS code, c.mcr_name AS name,
            b.mbr_id AS brand_id, b.mbr_code AS brand_code, b.mbr_name AS brand_name
        FROM ms_car c
        JOIN ms_brand b ON b.mbr_id=c.mcr_mbr_id
        WHERE c.mcr_is_active=1 AND b.mbr_is_active=1
          AND (c.mcr_code LIKE :code OR c.mcr_name LIKE :car OR b.mbr_name LIKE :brand
               OR CONCAT(b.mbr_name,' ',c.mcr_name) LIKE :combined)
        ORDER BY CASE WHEN c.mcr_code=:exact THEN 0 ELSE 1 END, b.mbr_name, c.mcr_name, c.mcr_id
        LIMIT {$limit}");
    $stmt->execute([':code' => $like, ':car' => $like, ':brand' => $like, ':combined' => $like, ':exact' => $query]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function billing_lookup_product_by_id(PDO $shop, int $id): ?array
{
    $stmt = $shop->prepare("SELECT p.mpr_id AS id,
            COALESCE(NULLIF(p.mpr_sku,''), NULLIF(p.mpr_part_number,''), CONCAT('PRODUCT-',p.mpr_id)) AS code,
            p.mpr_title AS name, p.mpr_price AS price, t.mpt_code AS product_type
        FROM ms_products p JOIN ms_product_types t ON t.mpt_id=p.mpr_mpt_id
        WHERE p.mpr_id=:id AND p.mpr_is_active='Y' LIMIT 1");
    $stmt->execute([':id' => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function billing_lookup_vehicle_by_id(PDO $shop, int $id): ?array
{
    $stmt = $shop->prepare('SELECT c.mcr_id AS id,c.mcr_code AS code,c.mcr_name AS name,b.mbr_id AS brand_id,b.mbr_code AS brand_code,b.mbr_name AS brand_name FROM ms_car c JOIN ms_brand b ON b.mbr_id=c.mcr_mbr_id WHERE c.mcr_id=:id AND c.mcr_is_active=1 AND b.mbr_is_active=1 LIMIT 1');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

