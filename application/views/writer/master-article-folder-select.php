<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Select Asset Folder - BRIX</title>
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"><link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"><link href="/assets/css/demo.css" rel="stylesheet"><link href="/assets/css/dashboard.css" rel="stylesheet"><link href="/assets/css/article-assets.css" rel="stylesheet">
</head>
<body><script src="/assets/dist/js/tabler-theme.js"></script>
<div class="page"><?php include VIEW_PATH . '/layouts/sidebar.php'; ?><div class="page-wrapper">
    <div class="page-header"><div class="container-xl"><div class="row align-items-center"><div class="col"><div class="page-pretitle">BRIX Writer · Step 1</div><h1 class="page-title">Choose asset folder</h1><div class="text-secondary mt-1">Select an unused VPS folder for the new article.</div></div><div class="col-auto"><a class="btn btn-primary" href="/article-assets">Manage asset folders</a></div></div></div></div>
    <main class="page-body"><div class="container-xl"><div class="card"><div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Nama di VPS</th><th>Assets</th><th>Last modified</th><th></th></tr></thead><tbody>
    <?php foreach ($assetFolders as $folder): ?><tr><td><span class="article-assets-folder-icon me-2">▰</span><strong><?= htmlspecialchars($folder['ordinal'], ENT_QUOTES) ?></strong></td><td><?= number_format($folder['files']) ?> files</td><td class="text-secondary"><?= htmlspecialchars(date('d M Y, H:i', $folder['modified']), ENT_QUOTES) ?></td><td class="text-end"><a class="btn btn-sm btn-primary" href="/master-article/create?ordinal=<?= urlencode($folder['ordinal']) ?>">Select</a></td></tr><?php endforeach; ?>
    <?php if (!$assetFolders): ?><tr><td colspan="4"><div class="empty"><p class="empty-title">No unused asset folders</p><p class="empty-subtitle text-secondary">Create a folder in Article Assets first.</p><div class="empty-action"><a class="btn btn-primary" href="/article-assets">Open Article Assets</a></div></div></td></tr><?php endif; ?>
    </tbody></table></div></div></div></main>
</div></div><script src="/assets/dist/js/tabler.js"></script><script src="/assets/js/idle-timeout.js" defer></script></body></html>
