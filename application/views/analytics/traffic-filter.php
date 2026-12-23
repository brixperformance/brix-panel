<?php
$trafficQuery = $_GET;
unset($trafficQuery['page'], $trafficQuery['event_group'], $trafficQuery['event_path']);
$trafficDescriptions = [
    'human' => 'Perkiraan aktivitas manusia berdasarkan User-Agent. Bot yang tidak dikenali bisa ikut terhitung.',
    'bot' => 'Aktivitas otomatis yang dikenali dari User-Agent, termasuk Meta Web Indexer.',
    'all' => 'Semua aktivitas yang tercatat, termasuk bot dan crawler.',
];
?>
<nav class="iu-row mb-2" aria-label="Traffic filter">
    <?php foreach (['human' => 'Human Traffic', 'bot' => 'Bot Traffic', 'all' => 'All Traffic'] as $key => $label): ?>
        <?php $trafficQuery['traffic'] = $key; ?>
        <a class="iu-btn<?= $traffic === $key ? ' iu-primary' : '' ?>"
           href="?<?= htmlspecialchars(http_build_query($trafficQuery), ENT_QUOTES, 'UTF-8') ?>"
           <?= $traffic === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
</nav>
<div class="iu-muted"><?= $trafficDescriptions[$traffic] ?></div>
