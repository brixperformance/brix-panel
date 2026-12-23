<?php

declare(strict_types=1);

$articlePageTitle = isset($articlePageTitle) ? (string) $articlePageTitle : 'Master Article';
$articlePageDescription = isset($articlePageDescription) ? (string) $articlePageDescription : '';
$articleFormAction = isset($articleFormAction) ? (string) $articleFormAction : '/master-article/create';
$articleFormMode = isset($articleFormMode) ? (string) $articleFormMode : 'create';
$articleSubmitLabel = isset($articleSubmitLabel) ? (string) $articleSubmitLabel : 'Save Article';
$articleBackHref = isset($articleBackHref) ? (string) $articleBackHref : '/master-article';
$articleOld = isset($articleOld) && is_array($articleOld) ? $articleOld : [];
$articleErrors = isset($articleErrors) && is_array($articleErrors) ? $articleErrors : [];
$articleSuccess = isset($articleSuccess) ? (string) $articleSuccess : '';
$articleStorage = isset($articleStorage) && is_array($articleStorage) ? $articleStorage : [];
$loadArticleEditor = true;

if (!function_exists('master_article_form_esc')) {
    function master_article_form_esc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title><?= master_article_form_esc($articlePageTitle) ?> - BRIX</title>
    <link rel="icon" href="/favicon.ico" type="image/x-icon"/>
    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>

    <link href="/assets/css/article-editor.css?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/article-editor.css') ?>" rel="stylesheet"/>
    <?php require VIEW_PATH . '/layouts/panel-head.php'; ?>
</head>
<body class="iu iu-shell panel">

    <div class="page iu-layout">
        <?php include VIEW_PATH . '/layouts/sidebar.php'; ?>
        <?php
        $esc = 'master_article_form_esc';
        $value = static fn(string $key): string => master_article_form_esc($articleOld[$key] ?? '');
        $languages = ['id' => '_id', 'en' => ''];
        $creating = $articleFormMode === 'create';
        $cover = $value('head_header_url');
        if ($cover === '' && !empty($articleOld['head_header_existing']) && !empty($articleOld['asset_ordinal'])) {
            $cover = $esc(article_media_public_url((int) $articleOld['asset_ordinal'], basename($articleOld['head_header_existing'])));
        }
        ?>
        <main class="page-wrapper article-page">
            <form method="post" action="<?= $esc($articleFormAction) ?>" enctype="multipart/form-data"
                  class="iu-page" data-master-article-form data-iu-article-editor data-mode="<?= $esc($articleFormMode) ?>">
                <input type="hidden" name="csrf_token" value="<?= $esc(csrf_token()) ?>">
                <input type="hidden" id="msa_code" name="msa_code" value="<?= $value('msa_code') ?>">
                <?php if ($creating): ?>
                    <input type="hidden" name="asset_ordinal" value="<?= $value('asset_ordinal') ?>">
                <?php else: ?>
                    <input type="hidden" name="code" value="<?= $value('msa_code') ?>">
                <?php endif; ?>
                <?php
                panel_topbar(
                    'Master Article',
                    $articlePageTitle,
                    '<button type="submit" disabled class="iu-btn iu-primary">' . $esc($articleSubmitLabel) . '</button>',
                    '<a href="' . $esc($articleBackHref) . '" class="iu-btn">' . ($creating ? 'Cancel' : 'Back to list') . '</a>'
                        . '<button type="button" class="iu-btn" data-article-preview>Preview</button>',
                    (string) ($articleOld['msa_code'] ?? ''),
                    $articleBackHref
                );
                ?>
                <div class="iu-page-body iu-article-grid">
                    <?php if ($articleSuccess !== ''): ?>
                        <div class="iu-alert iu-success"><?= $esc($articleSuccess) ?></div>
                    <?php endif; ?>
                    <?php if ($articleErrors): ?>
                        <div class="iu-alert iu-danger" role="alert"><?= $esc(implode(' ', $articleErrors)) ?></div>
                    <?php endif; ?>
                    <div class="iu-alert iu-warning" role="alert" data-editor-unavailable hidden>
                        The article editor could not load. Reload the page before saving.
                    </div>
                    <section class="iu-article-card iu-article-details">
                        <header>
                            <h2>Article details</h2>
                            <div class="iu-article-tabs" role="group" aria-label="Article language">
                                <button type="button" data-iu-language="id">Indonesia</button>
                                <button type="button" data-iu-language="en">English</button>
                            </div>
                        </header>
                        <?php foreach ($languages as $lang => $suffix): ?>
                            <div class="iu-article-fields" data-iu-translation="<?= $lang ?>" <?= $suffix ? '' : 'hidden' ?>>
                                <label class="iu-field">
                                    <span class="iu-between">
                                        <span>Title <?= $suffix ? '' : '<em>*</em>' ?></span>
                                        <small>English required</small>
                                    </span>
                                    <input class="iu-input iu-article-title" id="msa_title<?= $suffix ?>" name="msa_title<?= $suffix ?>"
                                           maxlength="200" value="<?= $value('msa_title' . $suffix) ?>"
                                           <?= $suffix ? 'placeholder="Uses English when empty"' : 'required' ?>>
                                </label>
                                <label class="iu-field">Excerpt
                                    <textarea class="iu-input" id="msa_subtitle<?= $suffix ?>" name="msa_subtitle<?= $suffix ?>"
                                              rows="3" maxlength="255"><?= $value('msa_subtitle' . $suffix) ?></textarea>
                                </label>
                            </div>
                        <?php endforeach; ?>
                        <details>
                            <summary>
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round">
                                    <path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7L12 5M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7L12 19"/>
                                </svg>
                                Article links <small data-iu-path="/articles/"></small><span class="iu-chevron"></span>
                            </summary>
                            <div class="iu-article-fields">
                                <label class="iu-field"><span>Slug <em>*</em></span>
                                    <input class="iu-input" id="msa_slug" name="msa_slug" data-iu-article-slug value="<?= $value('msa_slug') ?>" required>
                                </label>
                                <?php foreach ($languages as $lang => $suffix): ?>
                                    <label class="iu-field" data-iu-translation="<?= $lang ?>">
                                        <span>Meta description <?= $suffix ? '' : '<em>*</em>' ?></span>
                                        <textarea class="iu-input" id="msa_meta_description<?= $suffix ?>" name="msa_meta_description<?= $suffix ?>"
                                                  rows="3" maxlength="255" <?= $suffix ? '' : 'required' ?>><?= $value('msa_meta_description' . $suffix) ?></textarea>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    </section>

                    <section class="iu-article-card iu-article-publishing">
                        <header><h2>Publishing</h2><span data-iu-status role="status"></span></header>
                        <div class="iu-article-fields">
                            <div class="iu-field">
                                <label for="msa_category">Group <em>*</em></label>
                                <select name="msa_category" id="msa_category" required>
                                    <option value="">Select group</option>
                                    <?php foreach (['street-series' => 'Street Series', 'competition-series' => 'Competition Series', 'event' => 'Event'] as $key => $group): ?>
                                        <option value="<?= $key ?>" <?= $value('msa_category') === $key ? 'selected' : '' ?>><?= $group ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="iu-field">
                                <label for="msa_date">Publish date <small>(WIB)</small> <em>*</em></label>
                                <div class="iu-article-schedule">
                                    <input type="date" lang="en-GB" id="msa_date" name="msa_date" data-iu-publish-date="+07:00" value="<?= $value('msa_date') ?>" required>
                                    <input type="text" class="iu-input" name="msa_time" id="msa_time" data-iu-publish-time
                                           inputmode="numeric" placeholder="HH:MM" maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]"
                                           aria-label="Publish time (WIB)" value="<?= $value('msa_time') ?: '00:00' ?>" required>
                                </div>
                            </div>
                            <div class="iu-article-flags">
                                <input type="hidden" name="msa_flag" value="N">
                                <label class="iu-check">Active
                                    <input type="checkbox" role="switch" data-iu-active name="msa_flag" value="Y" <?= ($articleOld['msa_flag'] ?? 'Y') === 'Y' ? 'checked' : '' ?>>
                                </label>
                                <input type="hidden" name="msa_is_must" value="N">
                                <label class="iu-check">Must Read
                                    <input type="checkbox" role="switch" name="msa_is_must" value="Y" <?= $value('msa_is_must') === 'Y' ? 'checked' : '' ?>>
                                </label>
                            </div>
                        </div>
                    </section>

                    <section class="iu-article-card iu-article-content">
                        <header>
                            <h2>Content editor &nbsp;<small data-iu-language-name></small></h2>
                            <button type="button" class="iu-article-link" data-iu-new-block <?= is_array($articleBlocks) ? '' : 'disabled' ?>>+ New block</button>
                        </header>
                        <?php if (is_array($articleBlocks)): ?>
                            <div id="detail-blocks" data-iu-block-editor="article_blocks">
                                <script type="application/json"><?= json_encode(
                                    ['locales' => array_keys($languages), 'blocks' => $articleBlocks],
                                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
                                ) ?></script>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="iu-article-card iu-article-thumbnail">
                        <header>
                            <h2>Thumbnail <em>*</em></h2>
                            <button class="iu-article-link" type="button" data-header-url>Use URL</button>
                        </header>
                        <input type="hidden" id="head_header_existing" name="head_header_existing" value="<?= $value('head_header_existing') ?>">
                        <input type="hidden" id="head_header_source_ordinal" name="head_header_source_ordinal" value="<?= $value('asset_ordinal') ?>">
                        <div class="iu-article-fields">
                            <button type="button" class="iu-article-cover" data-panel-toggle="modal" data-panel-target="#header-asset-browser">
                                <span data-header-asset-label <?= $cover ? 'hidden' : '' ?>>Choose image</span>
                                <span id="head_header_preview_wrap" <?= $cover ? '' : 'style="display:none"' ?>>
                                    <img data-cover-background alt="" <?= $cover ? 'src="' . $cover . '"' : '' ?>>
                                    <img id="head_header_preview" alt="" <?= $cover ? 'src="' . $cover . '"' : '' ?>>
                                    <strong>Replace image</strong>
                                </span>
                            </button>
                            <?php if ($creating): ?>
                                <button type="button" class="iu-btn" id="article_asset_folder_button" data-panel-toggle="modal" data-panel-target="#asset-folder-browser">
                                    <span data-asset-folder-label><?= $value('asset_ordinal') ? 'Ordinal ' . $value('asset_ordinal') : 'Choose asset folder' ?></span>
                                </button>
                            <?php endif; ?>
                            <details>
                                <summary class="iu-between">Image details <span class="iu-chevron"></span></summary>
                                <?php foreach ($languages as $lang => $suffix): ?>
                                    <label class="iu-field" data-iu-translation="<?= $lang ?>">Alt text
                                        <input class="iu-input" id="head_header_alt<?= $suffix ?>" name="head_header_alt<?= $suffix ?>"
                                               value="<?= $value('head_header_alt' . $suffix) ?>" placeholder="Describe the image">
                                    </label>
                                <?php endforeach; ?>
                                <button type="button" class="iu-article-link" id="head_header_clear">Clear selection</button>
                            </details>
                        </div>
                    </section>
                </div>
            </form>
        </main>
    </div>

    <?php if ($articleFormMode === 'create'): ?>
    <div class="modal modal-blur fade" id="asset-folder-browser" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title">Choose asset folder</h2><div class="text-secondary small">Select the folder assigned to this article.</div></div><button class="btn-close" type="button" data-panel-close></button></div><div class="modal-body"><div class="list-group list-group-flush" data-folder-picker-list><?php foreach (($articleAssetBrowser ?? []) as $assetFolder): ?><button type="button" class="list-group-item list-group-item-action" data-folder-picker-ordinal="<?= master_article_form_esc($assetFolder['ordinal'] ?? '') ?>" data-folder-picker-article="<?= master_article_form_esc($assetFolder['article'] ?? '') ?>"><strong>Ordinal <?= master_article_form_esc($assetFolder['ordinal'] ?? '') ?></strong><div class="text-secondary small"><?= master_article_form_esc($assetFolder['article'] ?? 'Belum terhubung ke article') ?> · <?= count($assetFolder['files'] ?? []) ?> assets</div></button><?php endforeach; ?></div></div><div class="modal-footer"><button class="iu-btn btn btn-link" type="button" data-panel-close>Cancel</button><button class="iu-btn iu-primary btn btn-primary" type="button" data-folder-picker-choose data-panel-close disabled>Choose folder</button></div></div></div></div>
    <?php endif; ?>
    <div class="modal modal-blur fade" id="header-asset-browser" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title">Choose header image</h2><div class="text-secondary small" data-asset-browser-path>Article asset folders</div></div><button class="btn-close" type="button" data-panel-close></button></div><div class="modal-body"><div data-asset-browser-folders></div><div class="d-none" data-asset-browser-files></div></div><div class="modal-footer"><button class="iu-btn btn btn-outline-secondary d-none me-auto" type="button" data-asset-browser-back>Back to folders</button><button class="iu-btn btn btn-link" type="button" data-panel-close>Cancel</button><button class="iu-btn iu-primary btn btn-primary" type="button" data-header-asset-choose data-panel-close disabled>Choose image</button></div></div></div></div>
    <script>window.BRIX_ARTICLE_ASSET_BROWSER = <?= json_encode(array_values($articleAssetBrowser ?? []), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>

    <script src="/assets/js/master-article/create.js?v=<?= (int) @filemtime(BASE_PATH . '/assets/js/master-article/create.js') ?>" defer></script>
    <?php require VIEW_PATH . '/writer/article-preview/dialog.php'; ?>

</body>
</html>
