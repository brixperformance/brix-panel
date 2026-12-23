<?php
require_once __DIR__ . '/topbar.php';
require_once BASE_PATH . '/application/services/IntegroUi.php';

try {
    $uiBundle = integro_ui_assets(!empty($loadArticleEditor));
} catch (RuntimeException $error) {
    error_log($error->getMessage());
    if (!headers_sent()) {
        http_response_code(503);
    }
    exit('Panel unavailable. Please contact the administrator.');
}
?>
<script>
try { document.documentElement.dataset.iuTheme = localStorage.getItem('brix-theme') === 'dark' ? 'dark' : 'light'; } catch {}
</script>
<?php foreach ($uiBundle['styles'] as $uiSheet): ?>
<link rel="stylesheet" href="<?= $uiBundle['assets'][$uiSheet]['url'] ?>" integrity="<?= $uiBundle['assets'][$uiSheet]['integrity'] ?>" crossorigin="anonymous" onerror="this.dataset.uiFailed = '1'">
<?php endforeach; ?>
<link rel="stylesheet" href="/assets/css/panel.css?v=<?= filemtime(BASE_PATH . '/assets/css/panel.css') ?>">
<?php foreach ($uiBundle['scripts'] as $uiScript): ?>
<script defer src="<?= $uiBundle['assets'][$uiScript]['url'] ?>" integrity="<?= $uiBundle['assets'][$uiScript]['integrity'] ?>" crossorigin="anonymous" onerror="this.dataset.uiFailed = '1'"></script>
<?php endforeach; ?>
<?php if ($uiBundle['scripts']): ?>
<script defer src="/assets/js/panel.js?v=<?= filemtime(BASE_PATH . '/assets/js/panel.js') ?>"></script>
<?php endif; ?>
