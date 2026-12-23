document.addEventListener('DOMContentLoaded', () => {
    const escapeHtml = value => String(value).replace(/[&<>'"]/g, character => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;'}[character]));
    const form = document.querySelector('[data-master-article-form]');
    const detailBlocks = document.getElementById('detail-blocks');
    const codeInput = document.getElementById('msa_code');
    const categoryInput = document.getElementById('msa_category');
    const titleInput = document.getElementById('msa_title');
    const headerAssetSelect = document.getElementById('head_header_existing');
    const slugInput = document.getElementById('msa_slug');
    const headerPreview = document.getElementById('head_header_preview');
    const headerPreviewWrap = document.getElementById('head_header_preview_wrap');
    const headerClearButton = document.getElementById('head_header_clear');
    const assetFolderButton = document.getElementById('article_asset_folder_button');
    const editor = detailBlocks && window.IntegroUI?.get(detailBlocks);
    const submit = form.querySelector('button[type="submit"]');
    if (!editor?.newBlock || !IntegroUI.get(form)?.refresh || !window.Quill || !window.Panel) {
        if (detailBlocks) document.querySelector('[data-editor-unavailable]').hidden = false;
        form.addEventListener('submit', event => event.preventDefault());
        return;
    }

    // The public BRIX templates use extra copy around CTA links and lists.
    // Keep it keyed to the block when Integro redraws rows or switches languages.
    const extras = new Map();
    let nextKey = 0;
    function syncBody() {
        const blocks = editor.getBlocks();
        const seen = new Set();
        let changed = false;
        for (const block of blocks) {
            if (!['links', 'list', 'groups'].includes(block.type)) continue;
            if (!extras.has(block.brixKey) || seen.has(block.brixKey)) {
                const copy = extras.get(block.brixKey);
                block.brixKey = ++nextKey;
                extras.set(block.brixKey, structuredClone(copy || {
                    heading: block.heading || {}, body: block.body || {}, footer: block.footer || {}
                }));
                changed = true;
            }
            seen.add(block.brixKey);
        }
        if (changed) {
            editor.setBlocks(blocks);
            return;
        }
        const rows = detailBlocks.querySelector('.iu-block-rows');
        const language = rows.lang;
        blocks.forEach((block, index) => {
            const row = rows.children[index];
            if (!row || row.dataset.brixReady) return;
            row.dataset.brixReady = '1';
            for (const slot of row.querySelectorAll('.iu-block-slot')) {
                // Only assets in this article's folder can be stored as BRIX filenames.
                slot.querySelector('.iu-inline .iu-field').hidden = true;
            }
            const fields = extras.get(block.brixKey);
            if (!fields) return;
            const controls = document.createElement('div');
            controls.className = 'iu-stack';
            const labels = block.type === 'links' ? {heading:'Heading', body:'Body'} : {heading:'Introduction', footer:'Closing text'};
            for (const [name, title] of Object.entries(labels)) {
                const label = document.createElement('label');
                label.className = 'iu-field';
                label.textContent = title + ' · ' + language.toUpperCase();
                const control = document.createElement(name === 'body' ? 'textarea' : 'input');
                control.className = 'iu-input';
                control.value = fields[name][language] || '';
                control.oninput = () => { fields[name][language] = control.value; };
                label.append(control);
                controls.append(label);
            }
            if (block.type === 'links') {
                const hint = document.createElement('small');
                hint.textContent = 'Use the link labels in the body where the links should appear.';
                controls.append(hint);
            }
            row.querySelector('.iu-block-head').after(controls);
        });
    }
    detailBlocks.addEventListener('iu:locale', syncBody);
    detailBlocks.addEventListener('iu:change', () => {
        if (detailBlocks.querySelector('.iu-block-row:not([data-brix-ready])')) syncBody();
    });
    syncBody();
    form.addEventListener('formdata', event => {
        const blocks = editor.getBlocks();
        for (const block of blocks) {
            if (extras.has(block.brixKey)) Object.assign(block, extras.get(block.brixKey));
            delete block.brixKey;
        }
        event.formData.set('article_blocks', JSON.stringify(blocks));
    });
    form.addEventListener('submit', event => {
        if (headerAssetSelect.value) return;
        event.preventDefault();
        form.querySelector('[data-panel-target="#header-asset-browser"]').click();
    });
    submit.disabled = false;
    let chooseBlockAsset = null;

    const categoryPrefixes = {
        'street-series': 'SS',
        'competition-series': 'CS',
        'event': 'EV',
    };

    const hiddenOrdinal = form.querySelector('input[name="asset_ordinal"]');
    const headerSource = document.getElementById('head_header_source_ordinal');
    const folders = Array.isArray(window.BRIX_ARTICLE_ASSET_BROWSER) ? window.BRIX_ARTICLE_ASSET_BROWSER : [];

    // New articles can start with text. The first image fixes the media directory.
    function selectFolder(folder) {
        if (!hiddenOrdinal || !folder || folder.ordinal === hiddenOrdinal.value) return;
        if (editor.getBlocks().some(block => block.images?.some(image => image.id))) {
            IntegroUI.showActionDialog({title:'Images already selected', icon:'warning', text:'Remove the image blocks before switching asset folders.'});
            return;
        }
        hiddenOrdinal.value = folder.ordinal;
        headerSource.value = folder.ordinal;
        headerAssetSelect.value = '';
        updatePreviewImage('');
        assetFolderButton.querySelector('[data-asset-folder-label]').textContent = 'Ordinal ' + folder.ordinal + ' · ' + folder.article;
        hiddenOrdinal.dispatchEvent(new Event('change', {bubbles:true}));
    }

    if (assetFolderButton) {
        const folderList = document.querySelector('[data-folder-picker-list]');
        const chooseFolderButton = document.querySelector('[data-folder-picker-choose]');
        let pendingFolder = null;
        folderList?.addEventListener('click', event => {
            const choice = event.target.closest('[data-folder-picker-ordinal]');
            if (!choice) return;
            folderList.querySelectorAll('[data-folder-picker-ordinal]').forEach(item => item.classList.remove('active'));
            choice.classList.add('active');
            pendingFolder = {ordinal: choice.dataset.folderPickerOrdinal, article: choice.dataset.folderPickerArticle};
            chooseFolderButton.disabled = false;
        });
        chooseFolderButton?.addEventListener('click', () => selectFolder(pendingFolder));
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

            return String(payload.code);
        } catch (_) {
            return null;
        }
    }

    function updatePreviewImage(url) {
        for (const image of [headerPreview, form.querySelector('[data-cover-background]')]) {
            if (url) image.src = url;
            else image.removeAttribute('src');
        }
        headerPreviewWrap.style.display = url ? 'block' : 'none';
        form.querySelector('[data-header-asset-label]').hidden = Boolean(url);
    }

    if (form.dataset.mode === 'create') {
        const badge = form.querySelector('[data-article-code]');
        async function refreshCode() {
            const category = categoryInput.value;
            badge.hidden = true;
            codeInput.value = '';
            const code = await fetchNextCode(category);
            if (category !== categoryInput.value || !code) return;
            codeInput.value = code;
            badge.textContent = code;
            badge.hidden = false;
        }
        categoryInput.addEventListener('change', refreshCode);
        if (categoryInput.value && !codeInput.value) refreshCode();
    }

    if (titleInput && slugInput) {
        const translatedTitle = document.getElementById('msa_title_id');
        const showFallback = () => {
            translatedTitle.placeholder = titleInput.value.trim() || 'Uses English when empty';
        };
        showFallback();
        titleInput.addEventListener('input', showFallback);
        const currentSlug = slugInput.value.trim();
        if (currentSlug !== '' && currentSlug !== slugify(titleInput.value)) {
            slugInput.dataset.touched = 'true';
        }

        titleInput.addEventListener('input', () => {
            if (slugInput.dataset.touched === 'true') {
                return;
            }

            slugInput.value = slugify(titleInput.value);
            IntegroUI.get(form).refresh();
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
        const browserModal = document.getElementById('header-asset-browser');
        const chooseButton = document.querySelector('[data-header-asset-choose]');
        let selectedOrdinal = headerSource.value;
        let pendingAsset = null;

        const showFolders = () => {
            pendingAsset = null;
            chooseButton.disabled = true;
            filesWrap.classList.add('d-none'); foldersWrap.classList.remove('d-none'); backButton.classList.add('d-none');
            pathLabel.textContent = 'Article asset folders';
            foldersWrap.innerHTML = `<div class="list-group list-group-flush">${folders.map(folder => `<button type="button" class="list-group-item list-group-item-action" data-browser-folder="${folder.ordinal}"><strong>Ordinal ${folder.ordinal}</strong><div class="text-secondary small">${escapeHtml(folder.article)} · ${folder.files.length} assets</div></button>`).join('')}</div>`;
        };
        const showFiles = ordinal => {
            const folder = folders.find(item => String(item.ordinal) === String(ordinal));
            if (!folder || !folder.files.length) {
                foldersWrap.classList.add('d-none');
                filesWrap.classList.remove('d-none');
                filesWrap.textContent = 'No images in this folder. Upload images in Article Assets first.';
                backButton.classList.toggle('d-none', !!selectedOrdinal);
                pathLabel.textContent = 'Ordinal ' + ordinal;
                return;
            }
            foldersWrap.classList.add('d-none'); filesWrap.classList.remove('d-none'); backButton.classList.toggle('d-none', !!selectedOrdinal);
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
            if (!headerSource.value) selectFolder(folders.find(item => String(item.ordinal) === pendingAsset.ordinal));
            if (chooseBlockAsset) {
                chooseBlockAsset({id: pendingAsset.name, src: pendingAsset.url});
                chooseBlockAsset = null;
                return;
            }
            selectCover(pendingAsset);
        });
        function selectCover(file) {
            headerAssetSelect.value = file.name;
            headerSource.value = file.ordinal;
            updatePreviewImage(file.url);
            headerAssetSelect.dispatchEvent(new Event('change', {bubbles:true}));
        }
        form.querySelector('[data-header-url]').addEventListener('click', async () => {
            const match = value => {
                for (const folder of folders) {
                    if (headerSource.value && String(folder.ordinal) !== headerSource.value) continue;
                    const file = folder.files.find(item => new URL(item.url, location.href).href === value.trim());
                    if (file) return {file, folder};
                }
            };
            const result = await IntegroUI.showActionDialog({
                title: 'Use image URL', input: 'url', inputLabel: 'Image URL',
                text: headerSource.value ? 'Paste an image URL from this article’s asset folder.' : 'Paste a URL from Article Assets to select the image and its folder.',
                inputAttributes: {required: true}, confirmButtonText: 'Use image', showCancelButton: true,
                validate: value => match(value) ? '' : 'Choose a URL from this article’s folder in Article Assets.'
            });
            if (!result.isConfirmed) return;
            const {file, folder} = match(result.value);
            if (!headerSource.value) selectFolder(folder);
            selectCover({...file, ordinal: folder.ordinal});
        });
        backButton.addEventListener('click', showFolders);
        detailBlocks.addEventListener('iu:pick', event => {
            event.preventDefault();
            chooseBlockAsset = event.detail.set;
            Panel.open(browserModal, detailBlocks);
        });
        browserModal.addEventListener('panel:closed', () => { chooseBlockAsset = null; });
        browserModal.addEventListener('panel:open', event => {
            selectedOrdinal = headerSource.value;
            if (event.detail.trigger !== detailBlocks) chooseBlockAsset = null;
            pendingAsset = null; chooseButton.disabled = true;
            if (selectedOrdinal !== '') showFiles(selectedOrdinal); else showFolders();
            browserModal.querySelector('.modal-title').textContent = chooseBlockAsset ? 'Choose block image' : 'Choose header image';
        });
        headerClearButton.addEventListener('click', () => {
            headerAssetSelect.value = '';
            updatePreviewImage('');
            headerAssetSelect.dispatchEvent(new Event('change', {bubbles:true}));
        });
    }
});
