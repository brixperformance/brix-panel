<?php

declare(strict_types=1);

// Only pass action markup rendered by the application. Escape titles and record IDs here.
function panel_topbar(
    string $section,
    string $title,
    string $primaryHtml = '',
    string $secondaryHtml = '',
    ?string $articleCode = null,
    string $parentHref = ''
): void {
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    ?>
    <header data-iu-topbar>
        <div class="iu-topbar-title">
            <nav aria-label="Breadcrumb">
                <?php if ($parentHref !== ''): ?>
                    <a href="<?= $escape($parentHref) ?>"><?= $escape($section) ?></a>
                <?php else: ?>
                    <span><?= $escape($section) ?></span>
                <?php endif; ?>
            </nav>
            <div class="iu-inline">
                <h1 title="<?= $escape($title) ?>"><?= $escape($title) ?></h1>
                <?php if ($articleCode !== null): ?>
                    <code data-article-code <?= $articleCode === '' ? 'hidden' : '' ?>><?= $escape($articleCode) ?></code>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($primaryHtml !== '' || $secondaryHtml !== ''): ?>
            <div class="iu-topbar-actions">
                <?php if ($secondaryHtml !== ''): ?>
                    <div class="iu-topbar-secondary" aria-label="More actions"><?= $secondaryHtml ?></div>
                <?php endif; ?>
                <?= $primaryHtml ?>
            </div>
        <?php endif; ?>
    </header>
    <?php
}
