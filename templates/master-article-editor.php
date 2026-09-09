<?php

declare(strict_types=1);

$articlePageTitle = isset($articlePageTitle) ? (string) $articlePageTitle : 'Master Article';
$articlePageDescription = isset($articlePageDescription) ? (string) $articlePageDescription : '';
$articleFormAction = isset($articleFormAction) ? (string) $articleFormAction : '/master-article/create';
$articleFormMode = isset($articleFormMode) ? (string) $articleFormMode : 'create';
$articleSubmitLabel = isset($articleSubmitLabel) ? (string) $articleSubmitLabel : 'Save Article';
$articleBackHref = isset($articleBackHref) ? (string) $articleBackHref : '/master-article';
$articleOld = isset($articleOld) && is_array($articleOld) ? $articleOld : [];
$articleBlocksHtml = isset($articleBlocksHtml) ? (string) $articleBlocksHtml : '';
$articleErrors = isset($articleErrors) && is_array($articleErrors) ? $articleErrors : [];
$articleSuccess = isset($articleSuccess) ? (string) $articleSuccess : '';
$articleStorage = isset($articleStorage) && is_array($articleStorage) ? $articleStorage : [];
$articleBlockTypes = isset($articleBlockTypes) && is_array($articleBlockTypes) ? $articleBlockTypes : [];
$articleBlockGroups = [
    'Text' => ['H', 'T'],
    'Image layouts' => ['I', 'II', 'IIII'],
    'Mixed layouts' => ['IT', 'IIT', 'TI', 'TII'],
    'Components' => ['C', 'L', 'LG'],
];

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
    <link href="/assets/dist/css/tabler.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-flags.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-socials.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-payments.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-vendors.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-marketing.css" rel="stylesheet"/>
    <link href="/assets/dist/css/tabler-themes.css" rel="stylesheet"/>
    <link href="/preview/css/demo.css" rel="stylesheet"/>
    <link href="/assets/css/dashboard.css" rel="stylesheet"/>
    <link href="/assets/css/article-editor.css?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/css/article-editor.css') ?>" rel="stylesheet"/>
</head>
<body>
    <script src="/assets/dist/js/tabler-theme.js"></script>
    <div class="page">
        <?php include __DIR__ . '/sidebar.php'; ?>
        <div class="page-wrapper">
            <div class="page-header d-print-none">
                <div class="container-xl">
                    <div class="row g-2 align-items-center">
                        <div class="col">
                            <div class="page-pretitle">BRIX Data Hub</div>
                            <h1 class="page-title"><?= master_article_form_esc($articlePageTitle) ?></h1>
                            <?php if ($articlePageDescription !== ''): ?>
                                <div class="text-secondary mt-1"><?= master_article_form_esc($articlePageDescription) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-auto ms-auto d-print-none">
                            <a href="<?= master_article_form_esc($articleBackHref) ?>" class="btn btn-outline-secondary">
                                Back to Articles
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <main class="page-body">
                <div class="container-xl">
                    <div class="article-editor-shell">
                        <section class="card article-helper-card">
                            <div class="card-body">
                                <div class="article-helper-grid">
                                    <div>
                                        <span class="article-helper-label">Storage Root</span>
                                        <span class="article-helper-value"><?= master_article_form_esc($articleStorage['root'] ?? '-') ?></span>
                                    </div>
                                    <div>
                                        <span class="article-helper-label">Public Base URL</span>
                                        <span class="article-helper-value"><?= master_article_form_esc($articleStorage['base_url'] ?? '-') ?></span>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <?php if ($articleSuccess !== ''): ?>
                            <div class="alert alert-success"><?= master_article_form_esc($articleSuccess) ?></div>
                        <?php endif; ?>

                        <?php if ($articleErrors !== []): ?>
                            <div class="alert alert-danger">
                                <?= master_article_form_esc(implode(' ', $articleErrors)) ?>
                            </div>
                        <?php endif; ?>

                        <form
                                    method="post"
                                    action="<?= master_article_form_esc($articleFormAction) ?>"
                                    enctype="multipart/form-data"
                                    class="article-editor-form"
                                    data-master-article-form
                                    data-mode="<?= master_article_form_esc($articleFormMode) ?>"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= master_article_form_esc(csrf_token()) ?>">
                                    <?php if ($articleFormMode === 'create'): ?><input type="hidden" name="asset_ordinal" value="<?= master_article_form_esc($articleOld['asset_ordinal'] ?? '') ?>"><?php endif; ?>
                                    <?php if ($articleFormMode === 'update'): ?>
                                        <input type="hidden" name="code" value="<?= master_article_form_esc($articleOld['msa_code'] ?? '') ?>">
                                    <?php endif; ?>

                                    <section class="card article-editor-card">
                                        <div class="card-body">
                                            <h2 class="article-section-title">Article Meta</h2>
                                            <div class="article-editor-grid">
                                                <div>
                                                    <label for="msa_category" class="form-label">Category</label>
                                                    <select class="form-select" name="msa_category" id="msa_category" required>
                                                        <option value="">Select category</option>
                                                        <option value="street-series" <?= ($articleOld['msa_category'] ?? '') === 'street-series' ? 'selected' : '' ?>>Street Series</option>
                                                        <option value="competition-series" <?= ($articleOld['msa_category'] ?? '') === 'competition-series' ? 'selected' : '' ?>>Competition Series</option>
                                                        <option value="event" <?= ($articleOld['msa_category'] ?? '') === 'event' ? 'selected' : '' ?>>Event</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label for="msa_date" class="form-label">Date</label>
                                                    <input class="form-control" type="date" id="msa_date" name="msa_date" value="<?= master_article_form_esc($articleOld['msa_date'] ?? '') ?>" required>
                                                </div>
                                                <div>
                                                    <label for="msa_code" class="form-label">Article Code</label>
                                                    <input class="form-control" id="msa_code" name="msa_code" value="<?= master_article_form_esc($articleOld['msa_code'] ?? '') ?>" readonly>
                                                    <div class="article-field-help">Code is generated from the selected category.</div>
                                                </div>
                                                <div>
                                                    <label for="msa_slug" class="form-label">Slug</label>
                                                    <input class="form-control" id="msa_slug" name="msa_slug" value="<?= master_article_form_esc($articleOld['msa_slug'] ?? '') ?>" required>
                                                    <div class="article-field-help">Use lowercase and dashes only.</div>
                                                </div>
                                            </div>
                                        </div>
                                    </section>

                                    <section class="card article-editor-card">
                                        <div class="card-body">
                                        <h2 class="article-section-title">Article Head</h2>
                                        <div class="article-editor-grid">
                                            <?php if ($articleFormMode === 'create'): ?>
                                                <div class="article-editor-grid-full">
                                                    <label class="form-label">VPS Asset Folder</label>
                                                    <button class="btn btn-primary w-100 justify-content-start" id="article_asset_folder_button" type="button" data-bs-toggle="modal" data-bs-target="#asset-folder-browser">
                                                        <span data-asset-folder-label><?= !empty($articleOld['asset_ordinal']) ? 'Ordinal ' . master_article_form_esc($articleOld['asset_ordinal']) : 'Choose VPS asset folder' ?></span>
                                                    </button>
                                                    <div class="article-field-help">Choose the VPS folder that contains all images for this article.</div>
                                                </div>
                                            <?php endif; ?>
                                            <div class="article-editor-grid-full article-language-tabs">
                                                <ul class="nav nav-tabs" role="tablist">
                                                    <li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#article-head-en">English</button></li>
                                                    <li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#article-head-id">Indonesia</button></li>
                                                </ul>
                                                <div class="tab-content">
                                                    <div class="tab-pane active show" id="article-head-en" role="tabpanel">
                                                        <div class="article-block-body">
                                                            <div><label for="msa_title" class="form-label">Title (English)</label><input class="form-control" id="msa_title" name="msa_title" maxlength="200" value="<?= master_article_form_esc($articleOld['msa_title'] ?? '') ?>" required></div>
                                                            <div><label for="msa_subtitle" class="form-label">Subtitle (English)</label><input class="form-control" id="msa_subtitle" name="msa_subtitle" maxlength="255" value="<?= master_article_form_esc($articleOld['msa_subtitle'] ?? '') ?>"></div>
                                                            <div><label for="msa_meta_description" class="form-label">Meta Description (English)</label><textarea class="form-control" id="msa_meta_description" name="msa_meta_description" rows="4" maxlength="255" required><?= master_article_form_esc($articleOld['msa_meta_description'] ?? '') ?></textarea></div>
                                                        </div>
                                                    </div>
                                                    <div class="tab-pane" id="article-head-id" role="tabpanel">
                                                        <div class="article-block-body">
                                                            <div><label for="msa_title_id" class="form-label">Title (Indonesia)</label><input class="form-control" id="msa_title_id" name="msa_title_id" maxlength="200" value="<?= master_article_form_esc($articleOld['msa_title_id'] ?? '') ?>" placeholder="Optional; English is used when empty"></div>
                                                            <div><label for="msa_subtitle_id" class="form-label">Subtitle (Indonesia)</label><input class="form-control" id="msa_subtitle_id" name="msa_subtitle_id" maxlength="255" value="<?= master_article_form_esc($articleOld['msa_subtitle_id'] ?? '') ?>" placeholder="Optional; English is used when empty"></div>
                                                            <div><label for="msa_meta_description_id" class="form-label">Meta Description (Indonesia)</label><textarea class="form-control" id="msa_meta_description_id" name="msa_meta_description_id" rows="4" maxlength="255" placeholder="Optional; English is used when empty"><?= master_article_form_esc($articleOld['msa_meta_description_id'] ?? '') ?></textarea></div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                    <section>
                                        <h2 class="article-section-title">Header Image</h2>
                                        <div class="article-editor-grid">
                                            <div class="article-editor-grid-full">
                                                <label for="head_header_existing" class="form-label">Choose Header Image from Asset Folder</label>
                                                <input type="hidden" id="head_header_existing" name="head_header_existing" value="<?= master_article_form_esc($articleOld['head_header_existing'] ?? '') ?>" <?= $articleFormMode === 'create' ? 'required' : '' ?>>
                                                <input type="hidden" id="head_header_source_ordinal" name="head_header_source_ordinal" value="<?= master_article_form_esc($articleOld['asset_ordinal'] ?? '') ?>">
                                                <button class="btn btn-outline-primary w-100 justify-content-start" type="button" data-bs-toggle="modal" data-bs-target="#header-asset-browser"><span data-header-asset-label><?= master_article_form_esc(($articleOld['head_header_existing'] ?? '') ?: 'Browse VPS assets') ?></span></button>
                                                <div class="article-field-help">Browse folders by ordinal and article name, then select an image.</div>
                                            </div>
                                            <div class="article-editor-grid-full">
                                                <div class="article-preview-panel" id="head_header_preview_wrap" style="<?= !empty($articleOld['head_header_url']) ? '' : 'display:none;' ?>">
                                                    <img
                                                        id="head_header_preview"
                                                        class="article-preview-image"
                                                        src="<?= master_article_form_esc($articleOld['head_header_url'] ?? '') ?>"
                                                        data-existing-src="<?= master_article_form_esc($articleOld['head_header_url'] ?? '') ?>"
                                                        alt="Header image preview"
                                                        style="<?= !empty($articleOld['head_header_url']) ? 'display:block;' : '' ?>"
                                                    >
                                                    <div class="article-form-actions mt-3 pt-0 border-0">
                                                        <div class="text-secondary small">Preview of the current or selected header image.</div>
                                                        <div class="btn-list">
                                                            <button type="button" class="btn btn-outline-warning btn-sm" id="head_header_clear">Clear Selection</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="article-editor-grid-full article-language-tabs article-alt-tabs">
                                                <ul class="nav nav-tabs" role="tablist"><li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#header-alt-en">ALT English</button></li><li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#header-alt-id">ALT Indonesia</button></li></ul>
                                                <div class="tab-content"><div class="tab-pane active show" id="header-alt-en"><label for="head_header_alt" class="form-label">Header ALT Text (English)</label><input class="form-control" id="head_header_alt" name="head_header_alt" value="<?= master_article_form_esc($articleOld['head_header_alt'] ?? '') ?>" placeholder="Describe the header image"></div><div class="tab-pane" id="header-alt-id"><label for="head_header_alt_id" class="form-label">Header ALT Text (Indonesia)</label><input class="form-control" id="head_header_alt_id" name="head_header_alt_id" value="<?= master_article_form_esc($articleOld['head_header_alt_id'] ?? '') ?>" placeholder="Optional; English is used when empty"></div></div>
                                            </div>
                                        </div>
                                    </section>
                                        </div>
                                    </section>

                                    <section class="card article-editor-card">
                                        <div class="card-body">
                                        <div class="article-body-toolbar">
                                            <h2 class="article-section-title">Article Body</h2>
                                            <label class="form-label mb-1">Add new block</label>
                                            <div class="article-field-help mb-2">Choose a content layout to append to the article body.</div>
                                        <div class="article-toolbar">
                                            <div class="dropdown article-block-picker">
                                                <button class="article-block-select" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                                    <span>Select block type</span>
                                                    <span class="article-block-select-chevron" aria-hidden="true"></span>
                                                </button>
                                                <div class="dropdown-menu article-block-menu article-block-category-menu">
                                                    <div class="dropdown-header">Select category</div>
                                                    <?php foreach ($articleBlockGroups as $groupName => $groupCodes): ?>
                                                        <div class="dropend article-block-submenu">
                                                            <button class="dropdown-item article-block-category" type="button" aria-haspopup="true" aria-expanded="false">
                                                                <span><?= master_article_form_esc($groupName) ?></span><span aria-hidden="true">›</span>
                                                            </button>
                                                            <div class="dropdown-menu article-block-menu">
                                                                <?php foreach ($groupCodes as $blockTypeCode): ?>
                                                                    <?php if (!isset($articleBlockTypes[$blockTypeCode])) continue; ?>
                                                                    <button type="button" class="dropdown-item" data-add-master-article-block="<?= master_article_form_esc($blockTypeCode) ?>">
                                                                        <span><?= master_article_form_esc($articleBlockTypes[$blockTypeCode]) ?></span>
                                                                        <span class="article-block-code"><?= master_article_form_esc($blockTypeCode) ?></span>
                                                                    </button>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                        </div>
                                        <div id="detail-blocks" class="article-block-list"><?= $articleBlocksHtml ?></div>

                                    <div class="article-form-actions">
                                        <div class="text-secondary small">
                                            All article content is saved to database `brix_lp`, while images are stored in the configured media folder.
                                        </div>
                                        <div class="btn-list">
                                            <a href="<?= master_article_form_esc($articleBackHref) ?>" class="btn btn-outline-secondary">Cancel</a>
                                            <button type="submit" class="btn btn-primary"><?= master_article_form_esc($articleSubmitLabel) ?></button>
                                        </div>
                                    </div>
                                        </div>
                                    </section>
                                </form>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <?php if ($articleFormMode === 'create'): ?>
    <div class="modal modal-blur fade" id="asset-folder-browser" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title">Choose VPS asset folder</h2><div class="text-secondary small">Select the folder assigned to this article.</div></div><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="list-group list-group-flush" data-folder-picker-list><?php foreach (($articleAssetBrowser ?? []) as $assetFolder): ?><button type="button" class="list-group-item list-group-item-action" data-folder-picker-ordinal="<?= master_article_form_esc($assetFolder['ordinal'] ?? '') ?>" data-folder-picker-article="<?= master_article_form_esc($assetFolder['article'] ?? '') ?>"><strong>Ordinal <?= master_article_form_esc($assetFolder['ordinal'] ?? '') ?></strong><div class="text-secondary small"><?= master_article_form_esc($assetFolder['article'] ?? 'Belum terhubung ke article') ?> · <?= count($assetFolder['files'] ?? []) ?> assets</div></button><?php endforeach; ?></div></div><div class="modal-footer"><button class="btn btn-link" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="button" data-folder-picker-choose data-bs-dismiss="modal" disabled>Choose folder</button></div></div></div></div>
    <div class="modal modal-blur fade" id="header-asset-browser" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title">Choose header image</h2><div class="text-secondary small" data-asset-browser-path>Article asset folders</div></div><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body"><div data-asset-browser-folders></div><div class="d-none" data-asset-browser-files></div></div><div class="modal-footer"><button class="btn btn-outline-secondary d-none me-auto" type="button" data-asset-browser-back>Back to folders</button><button class="btn btn-link" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="button" data-header-asset-choose data-bs-dismiss="modal" disabled>Choose image</button></div></div></div></div>
    <script>window.BRIX_ARTICLE_ASSET_BROWSER = <?= json_encode(array_values($articleAssetBrowser ?? []), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.BRIX_SELECTED_ASSET_ORDINAL = <?= json_encode((string) ($articleOld['asset_ordinal'] ?? '')) ?>;</script><?php endif; ?>

    <script src="/assets/dist/js/tabler.js"></script>
    <script src="/assets/js/master-article/create.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/master-article/create.js') ?>" defer></script>
    <script src="/assets/js/idle-timeout.js" defer></script>
</body>
</html>
