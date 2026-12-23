<?php

declare(strict_types=1);

$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/dashboard', PHP_URL_PATH);
$currentPath = is_string($currentPath) && $currentPath !== '' ? rtrim($currentPath, '/') : '/dashboard';
$currentPath = $currentPath === '' ? '/dashboard' : $currentPath;

$masterRoutes = [
	'/master-brand',
	'/master-car',
	'/master-distributor',
	'/master-product',
];

$writerRoutes = [
	'/master-article',
	'/master-article/create',
	'/master-article/update',
	'/article-assets',
];

$shopRoutes = [
	'/shop/dashboard',
	'/shop/orders',
	'/shop/customers',
	'/shop/pricing',
	'/shop/referrals',
];

$analyticsRoutes = [
	'/user-activity',
	'/page-events',
];

$isMasterOpen    = in_array($currentPath, $masterRoutes, true);
$isWriterOpen    = in_array($currentPath, $writerRoutes, true);
$isShopOpen      = in_array($currentPath, $shopRoutes, true);
$isAnalyticsOpen = in_array($currentPath, $analyticsRoutes, true) || str_starts_with($currentPath, '/page-events/');

$menuGroups = [
	[
		'id' => 'sidebar-data-hub',
		'title' => 'BRIX Data Hub',
		'icon' => 'database',
		'open' => $isMasterOpen,
		'items' => [
			['href' => '/master-brand', 'label' => 'Master Brand'],
			['href' => '/master-car', 'label' => 'Master Car'],
			['href' => '/master-distributor', 'label' => 'Master Distributor'],
			['href' => '/master-product', 'label' => 'Master Product'],
		],
	],
	[
		'id' => 'sidebar-writer',
		'title' => 'BRIX Writer',
		'icon' => 'receipt',
		'open' => $isWriterOpen,
		'items' => [
			['href' => '/master-article', 'label' => 'Master Article'],
			['href' => '/article-assets', 'label' => 'Article Assets'],
		],
	],
	[
		'id' => 'sidebar-shop',
		'title' => 'BRIX Shop',
		'icon' => 'shop',
		'open' => $isShopOpen,
		'items' => [
			['href' => '/shop/dashboard', 'label' => 'Dashboard'],
			['href' => '/shop/orders', 'label' => 'Orders'],
			['href' => '/shop/customers', 'label' => 'Customers'],
			['href' => '/shop/pricing', 'label' => 'Product Pricing'],
			['href' => '/shop/referrals', 'label' => 'Referrals'],
		],
	],
	[
		'id' => 'sidebar-analytics',
		'title' => 'BRIX Analytics',
		'icon' => 'activity',
		'open' => $isAnalyticsOpen,
		'items' => [
			['href' => '/user-activity', 'label' => 'Dashboard'],
			['href' => '/page-events', 'label' => 'Page Events'],
		],
	],
];

function sidebar_icon(string $name): string
{
	return match ($name) {
		'home' => '<path d="M5 12l-2 0l9 -9l9 9l-2 0" /><path d="M5 12v7a2 2 0 0 0 2 2h3v-6h4v6h3a2 2 0 0 0 2 -2v-7" />',
		'database' => '<path d="M4 6a8 3 0 0 0 16 0a8 3 0 0 0 -16 0" /><path d="M4 6v6a8 3 0 0 0 16 0v-6" /><path d="M4 12v6a8 3 0 0 0 16 0v-6" />',
		'receipt' => '<path d="M5 3m0 2a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v14l-3 -2l-2 2l-2 -2l-2 2l-2 -2l-3 2z" /><path d="M9 7l6 0" /><path d="M9 11l6 0" />',
		'shop' => '<path d="M3 9l1 -6h16l1 6" /><path d="M3 9a2 2 0 0 0 4 0a2 2 0 0 0 4 0a2 2 0 0 0 4 0a2 2 0 0 0 4 0" /><path d="M5 9v10a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1 -1v-10" />',
		'activity' => '<path d="M3 12h4l3 8l4 -16l3 8h4" />',
		'cash' => '<path d="M7 9m0 2a2 2 0 1 0 0 -4a2 2 0 0 0 0 4" /><path d="M17 9m0 2a2 2 0 1 0 0 -4a2 2 0 0 0 0 4" /><path d="M7 15m0 2a2 2 0 1 0 0 -4a2 2 0 0 0 0 4" /><path d="M17 15m0 2a2 2 0 1 0 0 -4a2 2 0 0 0 0 4" /><path d="M12 3v18" />',
		default => '',
	};
}

$panelUser = (string) ($_SESSION['username'] ?? 'Admin');
$panelPaths = [
    'menu' => 'M3 6h18M3 12h18M3 18h18',
    'panel' => 'M3 4h18v16H3zM9 4v16M16 9l-3 3 3 3',
    'moon' => 'M20 15A9 9 0 0 1 9 3a9 9 0 1 0 11 12Z',
    'search' => 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6',
    'exit' => 'M10 4H4v16h6M10 12h11m-4-4 4 4-4 4',
    '/master-brand' => 'M3 3h9l9 9-9 9-9-9zM7 7h.1',
    '/master-car' => 'M4 10l2-5h12l2 5M3 10h18v8H3zM6 14h1m10 0h1M5 18v2m14-2v2',
    '/master-product' => 'M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10',
    '/master-distributor' => 'M3 5h12v12H3zM15 9h4l3 5v3h-7M7 19h1m10 0h1',
    '/master-article' => 'M5 3h10l4 4v14H5zM9 11h6M9 15h6',
    '/article-assets' => 'M3 4h18v16H3zM3 16l6-6 7 7 3-3 2 2M15 8h.1',
    '/shop/customers' => 'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0',
    '/shop/orders' => 'M3 5h18v15H3zM7 9h10m-10 5h6',
    '/shop/referrals' => 'M5 19L19 5M9 7a2 2 0 1 1-4 0 2 2 0 0 1 4 0M19 17a2 2 0 1 1-4 0 2 2 0 0 1 4 0',
    '/shop/dashboard' => 'M3 4h7v7H3zM14 4h7v7h-7zM3 15h7v5H3zM14 15h7v5h-7z',
    '/page-events' => 'M3 4h18v16H3zM3 9h18M8 9v11',
];
$panelIcon = static function (string $key) use ($panelPaths): string {
    $path = isset($panelPaths[$key]) ? '<path d="' . $panelPaths[$key] . '"/>' : sidebar_icon(match ($key) {
        '/shop/pricing' => 'cash', '/user-activity' => 'activity', default => $key
    });
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
};
?>
<aside class="iu-sidebar" data-iu-sidebar>
    <div class="iu-side-head">
        <a href="/dashboard" class="panel-brand" aria-label="BRIX home"><img src="/assets/images/logos/logo-brix.svg" alt="BRIX"></a>
        <strong>Panel</strong>
        <button type="button" data-iu-collapse aria-label="Collapse sidebar" aria-expanded="true"><?= $panelIcon('panel') ?></button>
        <button type="button" data-iu-toggle aria-label="Toggle menu" aria-expanded="false"><?= $panelIcon('menu') ?></button>
    </div>
    <label class="iu-side-search"><?= $panelIcon('search') ?><input type="search" aria-label="Search menu" placeholder="Search menu"></label>
    <button type="button" data-iu-find aria-label="Search menu"><?= $panelIcon('search') ?></button>
    <nav class="iu-nav" aria-label="BRIX Panel">
        <a href="/dashboard" <?= $currentPath === '/dashboard' ? 'aria-current="page"' : '' ?>><?= $panelIcon('home') ?><span>Dashboard</span></a>
        <?php foreach ($menuGroups as $group): ?>
            <details <?= $group['open'] ? 'open' : '' ?>>
                <summary><?= $panelIcon($group['icon']) ?><span><?= $group['title'] ?></span></summary>
                <?php foreach ($group['items'] as $item): ?>
                    <?php $active = $currentPath === $item['href'] || str_starts_with($currentPath, $item['href'] . '/'); ?>
                    <a href="<?= $item['href'] ?><?= isset($traffic) && in_array($traffic, ['bot', 'all'], true) && in_array($item['href'], ['/user-activity', '/page-events'], true) ? '?traffic=' . $traffic : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>><?= $panelIcon($item['href']) ?><span><?= $item['label'] ?></span></a>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </nav>
    <div class="iu-side-empty" role="status" hidden>No matching menus</div>
    <button type="button" role="switch" aria-checked="false" data-iu-theme-switch><?= $panelIcon('moon') ?><span>Dark mode</span><i aria-hidden="true"></i></button>
    <div class="iu-inline panel-user">
        <span class="iu-avatar"><?= htmlspecialchars(strtoupper(mb_substr($panelUser, 0, 1))) ?></span>
        <div><strong><?= htmlspecialchars($panelUser, ENT_QUOTES) ?></strong><br><small>BRIX Admin</small></div>
        <button type="button" aria-label="Log out" data-panel-logout><?= $panelIcon('exit') ?></button>
    </div>
    <small class="iu-side-version"></small>
</aside>
