<dialog class="iu-dialog" data-iu-live-preview id="article-preview" aria-label="Article preview">
    <script type="application/json">
        {"locales":["en","id"],"sameOrigin":true,"scrollContainer":".s-pagewrap","allowSplit":<?= !empty($loadArticleEditor) ? 'true' : 'false' ?>}
    </script>
</dialog>
<script src="/assets/js/master-article/preview.js?v=<?= (int) filemtime(BASE_PATH . '/assets/js/master-article/preview.js') ?>" defer></script>
