<?php

declare(strict_types=1);

require_once BASE_PATH . '/application/helpers/Session.php';

bootstrap_page();

?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8"/>
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
	<meta http-equiv="X-UA-Compatible" content="ie=edge"/>
	<title>Dashboard - BRIX</title>
	<link rel="icon" href="/favicon.ico" type="image/x-icon"/>
	<link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>

<?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">
	<a href="#content" class="visually-hidden skip-link">Skip to main content</a>

<div class="page iu-layout">
		<?php include VIEW_PATH . '/layouts/sidebar.php'; ?>

		<div class="page-wrapper iu-page">

<?php panel_topbar('BRIX Panel', 'Dashboard', '<a href="/dashboard" class="iu-btn">Refresh</a>'); ?>
<main id="content" class="page-body iu-page-body">
    <div class="container-xl iu-stack">
        <div class="panel-home">
            <?php foreach ($menuGroups as $section): ?>
                <div class="iu-section">
                    <strong><?= $panelIcon($section['icon']) ?> <?= $section['title'] ?></strong>
                    <?php foreach ($section['items'] as $entry): ?>
                        <a href="<?= $entry['href'] ?>"><?= $panelIcon($entry['href']) ?> <?= $entry['label'] ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>
</div></div>
</body></html>
