document.addEventListener('DOMContentLoaded', () => {
    const escapeHtml = value => String(value).replace(/[&<>'"]/g, character => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;'}[character]));
    const form = document.querySelector('[data-master-article-form]');
    const detailBlocks = document.getElementById('detail-blocks');
    const codeInput = document.getElementById('msa_code');
    const categoryInput = document.getElementById('msa_category');
    const titleInput = document.getElementById('msa_title');
    const headerAssetSelect = document.getElementById('head_header_existing');
    const slugInput = document.getElementById('msa_slug');
    const headerFileInput = document.getElementById('head_header_file');
    const headerPreview = document.getElementById('head_header_preview');
    const headerPreviewWrap = document.getElementById('head_header_preview_wrap');
    const headerClearButton = document.getElementById('head_header_clear');
    const assetFolderButton = document.getElementById('article_asset_folder_button');
    let activeImageRow = null;

    const categoryPrefixes = {
        'street-series': 'SS',
        'competition-series': 'CS',
        'event': 'EV',
    };

    function setArticleFieldsEnabled(enabled) {
        if (!form) return;
        form.querySelectorAll('input, select, textarea, button').forEach(control => {
            if (control === assetFolderButton || control.name === 'csrf_token' || control.name === 'asset_ordinal') return;
            control.disabled = !enabled;
        });
        form.classList.toggle('article-editor-form--locked', !enabled);
    }

    if (assetFolderButton) {
        const hiddenOrdinal = form?.querySelector('input[name="asset_ordinal"]');
        const folderLabel = assetFolderButton.querySelector('[data-asset-folder-label]');
        const folderList = document.querySelector('[data-folder-picker-list]');
        const chooseFolderButton = document.querySelector('[data-folder-picker-choose]');
        let pendingFolder = null;
        setArticleFieldsEnabled((hiddenOrdinal?.value || '') !== '');
        folderList?.addEventListener('click', event => {
            const choice = event.target.closest('[data-folder-picker-ordinal]');
            if (!choice) return;
            folderList.querySelectorAll('[data-folder-picker-ordinal]').forEach(item => item.classList.remove('active'));
            choice.classList.add('active');
            pendingFolder = {ordinal: choice.dataset.folderPickerOrdinal, article: choice.dataset.folderPickerArticle};
            chooseFolderButton.disabled = false;
        });
        chooseFolderButton?.addEventListener('click', () => {
            if (!pendingFolder) return;
            const ordinal = pendingFolder.ordinal;
            const hiddenOrdinal = form?.querySelector('input[name="asset_ordinal"]');
            if (hiddenOrdinal) hiddenOrdinal.value = ordinal;
            window.BRIX_SELECTED_ASSET_ORDINAL = ordinal;
            if (folderLabel) folderLabel.textContent = `Ordinal ${ordinal} · ${pendingFolder.article}`;
            setArticleFieldsEnabled(ordinal !== '');
            if (headerAssetSelect) headerAssetSelect.value = '';
            const headerSource = document.getElementById('head_header_source_ordinal');
            if (headerSource) headerSource.value = ordinal;
            const selectedLabel = document.querySelector('[data-header-asset-label]');
            if (selectedLabel) selectedLabel.textContent = 'Browse VPS assets';
            if (headerPreview) updatePreviewImage(headerPreview, '');
            if (headerPreviewWrap) headerPreviewWrap.style.display = 'none';
        });
    }

    function slugify(value) {
        return value
            .toString()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9\s-]/g, '')
            .replace(/\s+/g, '-')
            .replace(/-+/g, '-');
    }

    async function fetchNextCode(category) {
        if (!categoryPrefixes[category]) {
            return null;
        }

        try {
            const response = await fetch(`/master-article/next-code?category=${encodeURIComponent(category)}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();

            if (!payload || !payload.ok || !payload.code) {
                return null;
            }

            return String(payload.code).replace(/(\d+)(?!.*\d)/, match => match.padStart(2, '0'));
        } catch (_) {
            return null;
        }
    }

    function setCodeValue(value) {
        if (!codeInput) {
            return;
        }

        codeInput.value = value;
        codeInput.setAttribute('value', value);
        codeInput.defaultValue = value;
    }

    function nextBlockId() {
        window.__masterArticleBlockCounter = (window.__masterArticleBlockCounter || 0) + 1;
        return `new${window.__masterArticleBlockCounter}`;
    }

    function nextBlockOrder() {
        if (!detailBlocks) {
            return 1;
        }

        let max = 0;
        detailBlocks.querySelectorAll("input[name$='[order]']").forEach(input => {
            const value = parseInt(input.value || '0', 10) || 0;
            if (value > max) {
                max = value;
            }
        });

        return max + 1;
    }

    function reindexOrders() {
        if (!detailBlocks) {
            return;
        }

        Array.from(detailBlocks.querySelectorAll('.article-block')).forEach((block, index) => {
            const orderInput = block.querySelector("input[name$='[order]']");
            if (orderInput) {
                orderInput.value = String(index + 1);
            }
        });
    }

    function prepareBlockOrdering(block) {
        if (!(block instanceof HTMLElement) || block.dataset.orderReady === 'true') return;
        const header = block.querySelector('.article-block-header');
        const title = header?.querySelector('.article-block-title');
        if (!header || !title) return;

        const titleWrap = document.createElement('div');
        titleWrap.className = 'article-block-heading';
        title.parentNode.insertBefore(titleWrap, title);
        const controls = document.createElement('div');
        controls.className = 'article-block-order-controls';
        controls.innerHTML = '<button type="button" class="article-block-order-button" data-block-order="up" aria-label="Move block up" title="Move block up">↑</button><button type="button" class="article-block-order-button" data-block-order="down" aria-label="Move block down" title="Move block down">↓</button>';
        titleWrap.append(controls, title);
        block.dataset.orderReady = 'true';

        controls.addEventListener('click', event => {
            const button = event.target.closest('[data-block-order]');
            if (!button) return;
            if (button.dataset.blockOrder === 'up' && block.previousElementSibling) {
                detailBlocks.insertBefore(block, block.previousElementSibling);
            } else if (button.dataset.blockOrder === 'down' && block.nextElementSibling) {
                detailBlocks.insertBefore(block.nextElementSibling, block);
            }
            reindexOrders();
            updateBlockOrderButtons();
            button.focus();
        });
    }

    function updateBlockOrderButtons() {
        if (!detailBlocks) return;
        const blocks = [...detailBlocks.querySelectorAll('.article-block')];
        blocks.forEach((block, index) => {
            const up = block.querySelector('[data-block-order="up"]');
            const down = block.querySelector('[data-block-order="down"]');
            if (up) up.disabled = index === 0;
            if (down) down.disabled = index === blocks.length - 1;
        });
    }

    if (detailBlocks) {
        detailBlocks.querySelectorAll('.article-block').forEach(prepareBlockOrdering);
        updateBlockOrderButtons();
    }

    function reindexImageRows(blockId) {
        const container = document.querySelector(`.article-image-rows[data-blockid='${blockId}']`);
        if (!container) {
            return;
        }

        Array.from(container.querySelectorAll('.article-image-row')).forEach((row, index) => {
            row.dataset.index = String(index);

            const altInput = row.querySelector('[data-role="img-alt"]');
            if (altInput) {
                altInput.name = `block_${blockId}_img_${index}_alt`;
            }

            const altIdInput = row.querySelector('[data-role="img-alt-id"]');
            if (altIdInput) {
                altIdInput.name = `block_${blockId}_img_${index}_alt_id`;
            }

            const existingInput = row.querySelector('[data-role="img-existing"]');
            if (existingInput) {
                existingInput.name = `block_${blockId}_img_${index}_existing`;
            }
        });
    }

    function updatePreviewImage(previewNode, fileOrUrl) {
        if (!previewNode) {
            return;
        }

        if (typeof fileOrUrl === 'string') {
            previewNode.src = fileOrUrl;
            previewNode.style.display = fileOrUrl !== '' ? 'block' : 'none';
            return;
        }

        if (!(fileOrUrl instanceof File) || !fileOrUrl.type.startsWith('image/')) {
            previewNode.src = '';
            previewNode.style.display = 'none';
            return;
        }

        const objectUrl = URL.createObjectURL(fileOrUrl);
        previewNode.src = objectUrl;
        previewNode.style.display = 'block';
        previewNode.onload = () => URL.revokeObjectURL(objectUrl);
    }

    function buildImageRow(blockId, index, existingUrl = '', existingFilename = '', existingAlt = '', existingAltId = '') {
        const altTabId = `image-alt-${String(blockId).replace(/[^a-zA-Z0-9_-]/g, '-')}-${index}`;
        return `
            <div class="article-image-row" data-index="${index}">
                <div>
                    <label class="form-label">Image Asset</label>
                    <input type="hidden" data-role="img-existing" name="block_${blockId}_img_${index}_existing" value="${escapeHtml(existingFilename)}">
                    <button class="btn btn-outline-primary w-100 justify-content-start" type="button" data-action="choose-image" data-bs-toggle="modal" data-bs-target="#header-asset-browser"><span data-image-asset-label>${escapeHtml(existingFilename || 'Choose from VPS assets')}</span></button>
                    <img class="article-preview-image mt-3" alt="Body image preview" ${existingUrl ? `src="${escapeHtml(existingUrl)}" style="display:block"` : ''}>
                </div>
                <div class="article-language-tabs article-alt-tabs">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item" role="presentation"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#${altTabId}-en" role="tab" aria-selected="true">ALT English</button></li>
                        <li class="nav-item" role="presentation"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#${altTabId}-id" role="tab" aria-selected="false">ALT Indonesia</button></li>
                    </ul>
                    <div class="tab-content">
                    <div class="tab-pane active show" id="${altTabId}-en" role="tabpanel">
                        <label class="form-label">ALT Text (English)</label>
                        <input class="form-control" data-role="img-alt" name="block_${blockId}_img_${index}_alt" value="${escapeHtml(existingAlt)}" placeholder="Describe the image">
                    </div>
                    <div class="tab-pane" id="${altTabId}-id" role="tabpanel">
                        <label class="form-label">ALT Text (Indonesia)</label>
                        <input class="form-control" data-role="img-alt-id" name="block_${blockId}_img_${index}_alt_id" value="${escapeHtml(existingAltId)}" placeholder="Optional; English is used when empty">
                    </div>
                    </div>
                </div>
                <div class="article-image-actions">
                    <button type="button" class="btn btn-outline-warning btn-sm" data-action="clear-file">Clear Selection</button>
                </div>
            </div>
        `;
    }

    function buildTextFields(id, label = 'Text') {
        const tabId = `text-language-${String(id).replace(/[^a-zA-Z0-9_-]/g, '-')}`;
        return `<div class="article-language-tabs">
            <ul class="nav nav-tabs" role="tablist">
                <li class="nav-item" role="presentation"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#${tabId}-en" role="tab" aria-selected="true">English</button></li>
                <li class="nav-item" role="presentation"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#${tabId}-id" role="tab" aria-selected="false">Indonesia</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane active show" id="${tabId}-en" role="tabpanel"><label class="form-label">${label} (English)</label><textarea class="form-control" name="blocks[${id}][content]" rows="7"></textarea></div>
                <div class="tab-pane" id="${tabId}-id" role="tabpanel"><label class="form-label">${label} (Indonesia)</label><textarea class="form-control" name="blocks[${id}][content_id]" rows="7" placeholder="Optional; English is used when empty"></textarea></div>
            </div>
        </div>`;
    }

    function renderBlock(type, id, order) {
        const hiddenFields = `
            <input type="hidden" name="blocks[${id}][type]" value="${type}">
            <input type="hidden" name="blocks[${id}][order]" value="${order}">
        `;

        if (type === 'T' || type === 'H') {
            return `
                ${hiddenFields}
                <div class="article-block-header">
                    <h3 class="article-block-title">${type === 'H' ? 'Heading' : 'Text'} Block</h3>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
                </div>
                <div class="article-block-body">
                    ${buildTextFields(id, type === 'H' ? 'Heading' : 'Content')}
                </div>
            `;
        }

        if (/^(I|II|IIII|IT|IIT|TI|TII)$/.test(type)) {
            const imageCount = (type.match(/I/g) || []).length;
            const images = Array.from({length: imageCount}, (_, index) => buildImageRow(id, index)).join('');
            const textFields = type.includes('T') ? buildTextFields(id) : '';
            const imageRows = `<div class="article-image-rows article-image-rows--${imageCount}" data-blockid="${id}">${images}</div>`;
            const body = type.startsWith('T') ? `${textFields}${imageRows}` : `${imageRows}${textFields}`;
            return `
                ${hiddenFields}
                <div class="article-block-header">
                    <h3 class="article-block-title">${type} · ${type === 'IIII' ? 'Image Grid 4' : type.replaceAll('I', 'Image ').replace('T', 'Text')}</h3>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
                </div>
                <div class="article-block-body">
                    ${body}
                </div>
            `;
        }

        if (type === 'C') {
            const ctaTabId = `cta-language-${String(id).replace(/[^a-zA-Z0-9_-]/g, '-')}`;
            return `
                ${hiddenFields}
                <div class="article-block-header">
                    <h3 class="article-block-title">CTA Block</h3>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
                </div>
                <div class="article-block-body">
                    <div class="article-language-tabs">
                        <ul class="nav nav-tabs"><li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#${ctaTabId}-en">English</button></li><li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#${ctaTabId}-id">Indonesia</button></li></ul>
                        <div class="tab-content">
                            <div class="tab-pane active show" id="${ctaTabId}-en"><div class="article-block-body"><div><label class="form-label">Heading (English)</label><input class="form-control" name="blocks[${id}][content][head]" placeholder="Short CTA title"></div><div><label class="form-label">Body (English)</label><textarea class="form-control" name="blocks[${id}][content][body]" rows="4" placeholder="CTA copy"></textarea></div></div></div>
                            <div class="tab-pane" id="${ctaTabId}-id"><div class="article-block-body"><div><label class="form-label">Heading (Indonesia)</label><input class="form-control" name="blocks[${id}][content][head_id]" placeholder="Optional; English is used when empty"></div><div><label class="form-label">Body (Indonesia)</label><textarea class="form-control" name="blocks[${id}][content][body_id]" rows="4" placeholder="Optional; English is used when empty"></textarea></div></div></div>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Links</label>
                        <div class="article-block-body article-cta-links" data-blockid="${id}"></div>
                        <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-action="add-cta-link" data-blockid="${id}">Add Link</button>
                    </div>
                </div>
            `;
        }

        if (type === 'L') {
            return `
                ${hiddenFields}
                <div class="article-block-header">
                    <h3 class="article-block-title">List Block</h3>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
                </div>
                <div class="article-block-body">
                    <div>
                        <label class="form-label">Head</label>
                        <textarea class="form-control" name="blocks[${id}][content][head]" rows="3" placeholder="Optional intro"></textarea>
                    </div>
                    <div>
                        <label class="form-label">Items</label>
                        <div class="article-block-body article-list-items" data-blockid="${id}"></div>
                        <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-action="add-list-item" data-blockid="${id}">Add Item</button>
                    </div>
                </div>
            `;
        }

        if (type === 'LG') {
            return `
                ${hiddenFields}
                <div class="article-block-header">
                    <h3 class="article-block-title">Grouped List Block</h3>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
                </div>
                <div class="article-block-body">
                    <div>
                        <label class="form-label">Head</label>
                        <textarea class="form-control" name="blocks[${id}][content][head]" rows="3" placeholder="Optional intro"></textarea>
                    </div>
                    <div>
                        <label class="form-label">Grouped Items</label>
                        <div class="article-block-body article-grouped-items" data-blockid="${id}"></div>
                        <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-action="add-group-item" data-blockid="${id}">Add Group</button>
                    </div>
                </div>
            `;
        }

        return `
            ${hiddenFields}
            <div class="article-block-header">
                <h3 class="article-block-title">Unknown Block</h3>
                <button type="button" class="btn btn-outline-danger btn-sm" data-action="remove-block">Delete Block</button>
            </div>
        `;
    }

    function appendBlock(type) {
        if (!detailBlocks) {
            return;
        }

        const id = nextBlockId();
        const block = document.createElement('section');
        block.className = 'article-block';
        block.innerHTML = renderBlock(type, id, nextBlockOrder());
        detailBlocks.appendChild(block);
        prepareBlockOrdering(block);
        reindexOrders();
        updateBlockOrderButtons();
        reindexImageRows(id);
    }

    function addCtaLink(blockId, label = '', url = '', labelId = '') {
        const container = document.querySelector(`.article-cta-links[data-blockid='${blockId}']`);
        if (!container) {
            return;
        }

        const index = container.querySelectorAll('.article-cta-link-row').length;
        const row = document.createElement('div');
        const linkTabId = `cta-link-${String(blockId).replace(/[^a-zA-Z0-9_-]/g, '-')}-${index}`;
        row.className = 'article-cta-link-row';
        row.innerHTML = `
            <div class="article-language-tabs article-alt-tabs">
                <ul class="nav nav-tabs"><li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#${linkTabId}-en">Label English</button></li><li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#${linkTabId}-id">Label Indonesia</button></li></ul>
                <div class="tab-content"><div class="tab-pane active show" id="${linkTabId}-en"><label class="form-label">Label (English)</label><input class="form-control" name="blocks[${blockId}][content][links][${index}][label]" value="${escapeHtml(label)}" placeholder="Shop now"></div><div class="tab-pane" id="${linkTabId}-id"><label class="form-label">Label (Indonesia)</label><input class="form-control" name="blocks[${blockId}][content][links][${index}][label_id]" value="${escapeHtml(labelId)}" placeholder="Optional; English is used when empty"></div></div>
            </div>
            <div>
                <label class="form-label">URL</label>
                <input class="form-control" name="blocks[${blockId}][content][links][${index}][url]" value="${escapeHtml(url)}" placeholder="https://...">
            </div>
        `;
        container.appendChild(row);
    }

    function addListItem(blockId, value = '') {
        const container = document.querySelector(`.article-list-items[data-blockid='${blockId}']`);
        if (!container) {
            return;
        }

        const index = container.querySelectorAll('input').length;
        const input = document.createElement('input');
        input.className = 'form-control';
        input.name = `blocks[${blockId}][content][items][${index}]`;
        input.value = value;
        input.placeholder = `Item ${index + 1}`;
        container.appendChild(input);
    }

    function addGroupItem(blockId, title = '', body = '') {
        const container = document.querySelector(`.article-grouped-items[data-blockid='${blockId}']`);
        if (!container) {
            return;
        }

        const index = container.querySelectorAll("input[name*='[title]']").length;
        const row = document.createElement('div');
        row.className = 'article-block-body';
        row.innerHTML = `
            <input class="form-control" name="blocks[${blockId}][content][items][${index}][title]" value="${title}" placeholder="Title">
            <textarea class="form-control" name="blocks[${blockId}][content][items][${index}][body]" rows="3" placeholder="Body">${body}</textarea>
        `;
        container.appendChild(row);
    }

    window.addMasterArticleBlock = appendBlock;
    window.renderMasterArticleBlock = renderBlock;

    document.querySelectorAll('[data-add-master-article-block]').forEach(button => {
        button.addEventListener('click', () => appendBlock(button.getAttribute('data-add-master-article-block')));
    });

    document.querySelectorAll('.article-block-picker').forEach(picker => {
        const submenus = [...picker.querySelectorAll('.article-block-submenu')];
        submenus.forEach(submenu => {
            const category = submenu.querySelector('.article-block-category');
            category?.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                const willOpen = !submenu.classList.contains('is-open');
                submenus.forEach(item => {
                    item.classList.remove('is-open');
                    item.querySelector('.article-block-category')?.setAttribute('aria-expanded', 'false');
                });
                if (willOpen) {
                    submenu.classList.add('is-open');
                    category.setAttribute('aria-expanded', 'true');
                }
            });
        });
        picker.addEventListener('hidden.bs.dropdown', () => {
            submenus.forEach(item => {
                item.classList.remove('is-open');
                item.querySelector('.article-block-category')?.setAttribute('aria-expanded', 'false');
            });
        });
    });

    if (categoryInput && codeInput) {
        categoryInput.addEventListener('change', async () => {
            if (form?.dataset.mode === 'update' && codeInput.value.trim() !== '') {
                return;
            }

            const code = await fetchNextCode(categoryInput.value);
            if (code) {
                setCodeValue(code);
            }
        });

        if (categoryInput.value && codeInput.value.trim() === '') {
            fetchNextCode(categoryInput.value).then(code => {
                if (code) {
                    setCodeValue(code);
                }
            });
        }
    }

    if (titleInput && slugInput) {
        const currentSlug = slugInput.value.trim();
        if (currentSlug !== '' && currentSlug !== slugify(titleInput.value)) {
            slugInput.dataset.touched = 'true';
        }

        titleInput.addEventListener('input', () => {
            if (slugInput.dataset.touched === 'true') {
                return;
            }

            slugInput.value = slugify(titleInput.value);
        });

        slugInput.addEventListener('input', () => {
            slugInput.dataset.touched = 'true';
        });
    }

    if (
        headerAssetSelect && headerPreview && headerPreviewWrap && headerClearButton
        && document.querySelector('[data-asset-browser-folders]')
        && document.querySelector('[data-asset-browser-files]')
        && document.querySelector('[data-asset-browser-back]')
        && document.querySelector('[data-asset-browser-path]')
        && document.querySelector('[data-header-asset-choose]')
        && document.getElementById('header-asset-browser')
    ) {
        const foldersWrap = document.querySelector('[data-asset-browser-folders]');
        const filesWrap = document.querySelector('[data-asset-browser-files]');
        const backButton = document.querySelector('[data-asset-browser-back]');
        const pathLabel = document.querySelector('[data-asset-browser-path]');
        const selectedLabel = document.querySelector('[data-header-asset-label]');
        const browserModal = document.getElementById('header-asset-browser');
        const chooseButton = document.querySelector('[data-header-asset-choose]');
        const folders = Array.isArray(window.BRIX_ARTICLE_ASSET_BROWSER) ? window.BRIX_ARTICLE_ASSET_BROWSER : [];
        let selectedOrdinal = String(window.BRIX_SELECTED_ASSET_ORDINAL || '');
        let pendingAsset = null;

        const showFolders = () => {
            filesWrap.classList.add('d-none'); foldersWrap.classList.remove('d-none'); backButton.classList.add('d-none');
            pathLabel.textContent = 'Article asset folders';
            foldersWrap.innerHTML = `<div class="list-group list-group-flush">${folders.map(folder => `<button type="button" class="list-group-item list-group-item-action" data-browser-folder="${folder.ordinal}"><strong>Ordinal ${folder.ordinal}</strong><div class="text-secondary small">${escapeHtml(folder.article)} · ${folder.files.length} assets</div></button>`).join('')}</div>`;
        };
        const showFiles = ordinal => {
            const folder = folders.find(item => String(item.ordinal) === String(ordinal)); if (!folder) return;
            foldersWrap.classList.add('d-none'); filesWrap.classList.remove('d-none'); backButton.classList.remove('d-none');
            pathLabel.textContent = `Ordinal ${folder.ordinal} · ${folder.article}`;
            filesWrap.innerHTML = `<div class="row row-cards">${folder.files.map(file => `<div class="col-sm-6 col-lg-4"><button type="button" class="card w-100 text-start" data-browser-file="${escapeHtml(file.name)}" data-browser-url="${escapeHtml(file.url)}" data-browser-ordinal="${folder.ordinal}"><img class="card-img-top" src="${escapeHtml(file.url)}" alt="" loading="lazy"><div class="card-body py-2 text-truncate">${escapeHtml(file.name)}</div></button></div>`).join('')}</div>`;
        };
        foldersWrap.addEventListener('click', event => { const button = event.target.closest('[data-browser-folder]'); if (button) showFiles(button.dataset.browserFolder); });
        filesWrap.addEventListener('click', event => {
            const button = event.target.closest('[data-browser-file]'); if (!button) return;
            filesWrap.querySelectorAll('[data-browser-file]').forEach(item => item.classList.remove('border-primary'));
            button.classList.add('border-primary');
            pendingAsset = {name: button.dataset.browserFile, url: button.dataset.browserUrl, ordinal: button.dataset.browserOrdinal};
            chooseButton.disabled = false;
        });
        chooseButton.addEventListener('click', () => {
            if (!pendingAsset) return;
            if (activeImageRow) {
                const existingInput = activeImageRow.querySelector('[data-role="img-existing"]');
                const preview = activeImageRow.querySelector('.article-preview-image');
                const label = activeImageRow.querySelector('[data-image-asset-label]');
                if (existingInput) existingInput.value = pendingAsset.name;
                if (label) label.textContent = pendingAsset.name;
                if (preview) updatePreviewImage(preview, pendingAsset.url);
                activeImageRow = null;
                return;
            }
            headerAssetSelect.value = pendingAsset.name;
            document.getElementById('head_header_source_ordinal').value = pendingAsset.ordinal;
            const assetOrdinalInput = form?.querySelector('input[name="asset_ordinal"]');
            if (assetOrdinalInput) assetOrdinalInput.value = pendingAsset.ordinal;
            selectedLabel.textContent = pendingAsset.name;
            updatePreviewImage(headerPreview, pendingAsset.url);
            headerPreviewWrap.style.display = 'block';
        });
        backButton.addEventListener('click', showFolders);
        browserModal.addEventListener('show.bs.modal', event => {
            selectedOrdinal = String(window.BRIX_SELECTED_ASSET_ORDINAL || '');
            const imageTrigger = event.relatedTarget?.closest('[data-action="choose-image"]');
            activeImageRow = imageTrigger ? imageTrigger.closest('.article-image-row') : null;
            pendingAsset = null; chooseButton.disabled = true;
            if (selectedOrdinal !== '') showFiles(selectedOrdinal); else showFolders();
            browserModal.querySelector('.modal-title').textContent = activeImageRow ? 'Choose block image' : 'Choose header image';
        });
        headerClearButton.addEventListener('click', () => { headerAssetSelect.value = ''; selectedLabel.textContent = 'Browse VPS assets'; updatePreviewImage(headerPreview, ''); headerPreviewWrap.style.display = 'none'; });
    } else if (headerFileInput && headerPreview && headerPreviewWrap && headerClearButton) {
        const existingSrc = headerPreview.dataset.existingSrc || headerPreview.getAttribute('src') || '';

        headerFileInput.addEventListener('change', () => {
            const file = headerFileInput.files && headerFileInput.files[0];
            if (file) {
                updatePreviewImage(headerPreview, file);
                headerPreviewWrap.style.display = 'block';
            } else if (existingSrc !== '') {
                updatePreviewImage(headerPreview, existingSrc);
                headerPreviewWrap.style.display = 'block';
            } else {
                updatePreviewImage(headerPreview, '');
                headerPreviewWrap.style.display = 'none';
            }
        });

        headerClearButton.addEventListener('click', () => {
            headerFileInput.value = '';
            if (existingSrc !== '') {
                updatePreviewImage(headerPreview, existingSrc);
                headerPreviewWrap.style.display = 'block';
            } else {
                updatePreviewImage(headerPreview, '');
                headerPreviewWrap.style.display = 'none';
            }
        });
    }

    document.addEventListener('change', event => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement) || target.type !== 'file') {
            return;
        }

        if (target === headerFileInput) {
            return;
        }

        const row = target.closest('.article-image-row');
        if (!row) {
            return;
        }

        const preview = row.querySelector('.article-preview-image');
        const file = target.files && target.files[0];
        if (preview instanceof HTMLImageElement) {
            updatePreviewImage(preview, file || '');
        }
    });

    document.addEventListener('click', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        const blockButton = target.closest('[data-action]');
        if (!(blockButton instanceof HTMLElement)) {
            return;
        }

        const action = blockButton.getAttribute('data-action');
        if (!action) {
            return;
        }

        if (action === 'remove-block') {
            const block = blockButton.closest('.article-block');
            if (block) {
                block.remove();
                reindexOrders();
                updateBlockOrderButtons();
            }
            return;
        }

        if (action === 'choose-image') {
            activeImageRow = blockButton.closest('.article-image-row');
            return;
        }

        if (action === 'add-image-row') {
            const blockId = blockButton.getAttribute('data-blockid') || '';
            const container = document.querySelector(`.article-image-rows[data-blockid='${blockId}']`);
            if (!container) {
                return;
            }

            const index = container.querySelectorAll('.article-image-row').length;
            container.insertAdjacentHTML('beforeend', buildImageRow(blockId, index));
            reindexImageRows(blockId);
            return;
        }

        if (action === 'add-cta-link') {
            addCtaLink(blockButton.getAttribute('data-blockid') || '');
            return;
        }

        if (action === 'add-list-item') {
            addListItem(blockButton.getAttribute('data-blockid') || '');
            return;
        }

        if (action === 'add-group-item') {
            addGroupItem(blockButton.getAttribute('data-blockid') || '');
            return;
        }

        const row = blockButton.closest('.article-image-row');
        const container = blockButton.closest('.article-image-rows');
        if (!row || !container) {
            return;
        }

        const blockId = container.getAttribute('data-blockid') || '';

        if (action === 'move-up' && row.previousElementSibling) {
            container.insertBefore(row, row.previousElementSibling);
            reindexImageRows(blockId);
            return;
        }

        if (action === 'move-down' && row.nextElementSibling) {
            container.insertBefore(row.nextElementSibling, row);
            reindexImageRows(blockId);
            return;
        }

        if (action === 'remove-row') {
            if (container.querySelectorAll('.article-image-row').length <= 1) {
                const fileInput = row.querySelector('input[type="file"]');
                const altInput = row.querySelector('[data-role="img-alt"]');
                const existingInput = row.querySelector('[data-role="img-existing"]');
                const preview = row.querySelector('.article-preview-image');
                if (fileInput instanceof HTMLInputElement) {
                    fileInput.value = '';
                }
                if (altInput instanceof HTMLInputElement) {
                    altInput.value = '';
                }
                if (existingInput instanceof HTMLInputElement) {
                    existingInput.value = '';
                }
                if (preview instanceof HTMLImageElement) {
                    updatePreviewImage(preview, '');
                }
                return;
            }

            row.remove();
            reindexImageRows(blockId);
            return;
        }

        if (action === 'clear-file') {
            const existingInput = row.querySelector('[data-role="img-existing"]');
            const preview = row.querySelector('.article-preview-image');
            const label = row.querySelector('[data-image-asset-label]');
            if (existingInput instanceof HTMLInputElement) existingInput.value = '';
            if (label) label.textContent = 'Choose from VPS assets';
            if (preview instanceof HTMLImageElement) {
                updatePreviewImage(preview, '');
            }
        }
    });

    document.querySelectorAll('.article-image-rows[data-blockid]').forEach(container => {
        reindexImageRows(container.getAttribute('data-blockid') || '');
    });
});
