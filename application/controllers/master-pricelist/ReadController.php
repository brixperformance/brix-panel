<?php

require_once __DIR__ . '/../../helpers/Pagination.php';
require_once __DIR__ . '/../../models/Execute.php';
require_once __DIR__ . '/../../models/master-pricelist/View.php';

require_once __DIR__ . '/../../configs/database.php';
$config = get_database_config('shop');
$view = new MasterPricelistView($config);

$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$dataResult = $view->getCatalogData($search, $offset, $limit);
$brands = $view->getAllBrands();
$countResult = $view->countCatalogData($search);

$results = $dataResult['data'] ?? [];
$totalRows = (int) ($countResult['data'] ?? 0);
$totalPages = max(1, (int) ceil($totalRows / $limit));
$paginationLinks = build_pagination_links($page, $totalPages);
