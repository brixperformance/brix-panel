/* Connect Integro UI to BRIX forms without changing field names or POST contracts. */
(() => {
    'use strict';
    const ui = window.IntegroUI;
    if (!ui || document.head.querySelector('[data-ui-failed]')) {
        const dialog = document.createElement('dialog');
        dialog.setAttribute('aria-label', 'Panel unavailable');
        dialog.textContent = 'The panel could not load Integro UI. Check your connection and try again. ';
        const retry = document.createElement('button');
        retry.textContent = 'Reload';
        retry.onclick = () => location.reload();
        dialog.append(retry);
        document.body.append(dialog);
        dialog.showModal();
        return;
    }
    const all = (root, selector) => [...root.querySelectorAll(selector)];
    const div = cls => Object.assign(document.createElement('div'), {className: cls});
    const labelFor = input => input.labels?.[0]?.textContent.trim() || input.previousElementSibling?.closest('label')?.textContent.trim() || input.getAttribute('aria-label') || input.name || 'Select';
    const dialogs = new WeakMap();
    const controls = new WeakMap();
    const notice = (title, text, icon = 'error') => ui.showActionDialog({title, text, icon});

    function open(content, trigger) {
        if (!content) return;
        let dialog = dialogs.get(content);
        if (!dialog) {
            dialog = document.createElement('dialog');
            dialog.className = 'iu-dialog panel-dialog';
            content.before(dialog);
            dialog.append(content);
            content.removeAttribute('aria-hidden');
            content.removeAttribute('tabindex');
            content.removeAttribute('role');
            dialog.onclose = () => content.dispatchEvent(new Event('panel:closed'));
            dialogs.set(content, dialog);
        }
        if (dialog.open) return;
        content.dispatchEvent(new CustomEvent('panel:open', {detail: {trigger}, bubbles:true}));
        enhance(content);
        dialog.setAttribute('aria-label', content.querySelector('.modal-title,h3')?.textContent.trim() || 'Details');
        dialog.showModal();
        dialog.scrollTop = 0;
    }
    function close(content) {
        dialogs.get(content)?.close();
    }
    window.Panel = {open, close};

    // Preserve the original select as the authoritative form field for the application.
    function bindSelect(select) {
        if (controls.has(select)) return controls.get(select)();
        const picker = div('');
        picker.dataset.iuLookup = '';
        if (select.multiple) picker.dataset.multiple = '';
        const field = document.createElement('input');
        field.className = 'iu-input';
        const title = labelFor(select);
        field.setAttribute('aria-label', title);
        field.placeholder = select.multiple ? 'Search vehicles' : title;
        if (select.id) {
            field.id = select.id + '-lookup';
            for (const label of [...select.labels]) if (label.htmlFor === select.id) label.htmlFor = field.id;
        }
        const list = div('');
        list.setAttribute('role','listbox');
        list.setAttribute('aria-label', title);
        picker.append(field, list);
        select.after(picker);
        select.hidden = true;
        const required = select.required;
        select.required = false;
        ui.init(picker);
        let syncing = false;
        function refresh() {
            syncing = true;
            const entries = [...select.options].filter(o => !o.disabled).map(o => [o.value, o.text.trim()]);
            ui.get(picker).setOptions(entries, [...select.selectedOptions].map(o => o.value));
            field.disabled = select.disabled;
            field.setCustomValidity(required && !select.value ? 'Choose an option.' : '');
            syncing = false;
        }
        picker.addEventListener('iu:change', e => {
            e.stopPropagation();
            if (syncing) return;
            const keys = ui.get(picker).value();
            for (const option of select.options) option.selected = keys.includes(option.value);
            field.setCustomValidity(required && !select.value ? 'Choose an option.' : '');
            select.dispatchEvent(new Event('input', {bubbles:true}));
            select.dispatchEvent(new Event('change', {bubbles:true}));
        });
        select.addEventListener('change', refresh);
        new MutationObserver(refresh).observe(select, {childList:true, attributes:true, attributeFilter:['disabled']});
        controls.set(select,refresh);
        refresh();
    }

    function bindDate(input) {
        const timed = input.type === 'datetime-local' || input.hasAttribute('data-panel-time');
        const required = input.required;
        const title = input.dataset.panelLabel || labelFor(input);
        input.dataset.panelLabel = title;
        const holder = controls.get(input) || div('panel-date');
        if (!holder.parentNode) input.before(holder);
        holder.replaceChildren(input);
        if (!controls.has(input)) {
            const initial = input.defaultValue;
            input.form?.addEventListener('reset', () => { input.value = initial; });
        }
        input.type = 'hidden';
        input.required = false;
        if (required) input.dataset.required = '';
        if (timed) {
            input.dataset.panelTime = '';
            input.dataset.label = title;
            const widget = div('');
            widget.dataset.iuDatetime = '';
            holder.append(widget);
            widget.append(input);
            ui.init(widget);
            input.onchange = () => input.dispatchEvent(new Event('input', {bubbles:true}));
        } else {
            const widget = div('');
            widget.dataset.iuDate = '';
            if (input.lang) widget.lang = input.lang;
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'iu-input';
            trigger.setAttribute('aria-label', title);
            widget.append(input,trigger);
            holder.append(widget);
            ui.init(widget);
            const sync = () => trigger.disabled = input.disabled;
            sync();
            if (!controls.has(input)) new MutationObserver(() => {
                holder.querySelector('button').disabled = input.disabled;
            }).observe(input,{attributes:true,attributeFilter:['disabled']});
        }
        controls.set(input,holder);
    }

    function decorate(root) {
        all(root,'.btn:not(.iu-btn)').forEach(btn => {
            btn.classList.add('iu-btn');
            if (btn.classList.contains('btn-sm')) btn.classList.add('iu-small');
            if (btn.classList.contains('btn-primary')) btn.classList.add('iu-primary');
        });
        all(root,'.badge:not(.iu-badge),.alert:not(.iu-alert)').forEach(el => {
            const tone = el.className.match(/success|danger|warning|secondary|muted/)?.[0];
            el.classList.add(el.classList.contains('alert') ? 'iu-alert' : 'iu-badge');
            if (tone) el.classList.add(['secondary','muted'].includes(tone)?'iu-neutral':'iu-'+tone);
        });
        all(root,'td .btn-icon:not([data-iu-icon]),td a[href^="/master-article/update"]').forEach(el => {
            const target = el.dataset.panelTarget || '';
            const icon = /edit-/.test(el.className) || /-.*edit-/.test(target) || el.href?.includes('/update') ? 'edit'
                : /del-/.test(target) ? 'delete' : /reactivate-/.test(target) ? null : 'view';
            if (!icon) return;
            el.dataset.iuIcon = icon;
            el.classList.remove('iu-primary','iu-danger');
            el.classList.add('iu-ghost','iu-small','btn-icon');
            el.setAttribute('aria-label',el.getAttribute('aria-label') || el.title || icon);
            el.removeAttribute('title');
            ui.init(el);
        });
        all(root,'.form-control, .form-row input:not([type=hidden],[type=checkbox],[type=radio]),.form-row textarea').forEach(el=>el.classList.add('iu-input'));
        all(root,'.switch,.form-switch,.form-check').forEach(el=>{
            el.classList.add('iu-check');
            if(el.matches('.switch,.form-switch')) el.querySelector('input')?.setAttribute('role','switch');
        });
        all(root,'a.iu-btn').forEach(a=>{
            if (a.closest('[data-iu-topbar]')) return;
            if (/^(back|kembali)\b/i.test(a.textContent.trim())) a.classList.add('iu-primary');
        });
    }
    function enhance(root) {
        decorate(root);
        all(root,'select:not([data-native-select])').filter(el=>root!==document||!el.closest('.modal')).forEach(bindSelect);
        all(root,'input[type=date],input[type=datetime-local],input[data-panel-label]').filter(el=>root!==document||!el.closest('.modal')).forEach(bindDate);
        ui.init(root);
    }

    function articleTabs(root) {
        all(root, '.nav-tabs:not(.iu-tabs)').forEach(bar => {
            const buttons = all(bar, '[data-panel-toggle="tab"]');
            if (!buttons.length) return;
            const panes = buttons.map(button => document.getElementById(button.dataset.panelTarget.slice(1)));
            const group = bar.parentElement;
            if (!panes.every(pane => pane && group.contains(pane))) return;
            group.dataset.iuTabs = '';
            bar.classList.add('iu-tabs');
            panes.forEach(pane => pane.dataset.iuPanel = '');
            ui.init(group);
        });
    }

    function navigation() {
        const sidebar = document.querySelector('[data-iu-sidebar]');
        if (!sidebar) return;
        sidebar.querySelector('.iu-side-version').textContent = 'UI v' + ui.version;
        const collapse = sidebar.querySelector('[data-iu-collapse]');
        try { if (localStorage.getItem('brix-sidebar-compact')==='1') collapse.click(); } catch {}
        new MutationObserver(()=>{
            try { localStorage.setItem('brix-sidebar-compact',sidebar.classList.contains('iu-collapsed')?'1':'0'); } catch {}
        }).observe(sidebar,{attributes:true,attributeFilter:['class']});
        sidebar.querySelector('[data-iu-theme-switch]').addEventListener('click',()=>{
            const theme = document.body.dataset.iuTheme;
            document.documentElement.dataset.iuTheme = theme;
            try { localStorage.setItem('brix-theme',theme); } catch {}
        });
        sidebar.querySelector('[data-panel-logout]').onclick = async () => {
            if (await ui.message(document.body,'Log out?','End your BRIX session.','Log out')) location.assign('/logout');
        };
    }

    function sessionWarning() {
        const block = div('');
        block.dataset.iuSession = '10';
        block.innerHTML = '<button type="button" data-warn hidden></button><dialog class="iu-dialog" aria-label="Session expiring"><h2>Still working?</h2><p>Signing out in <output></output>.</p><form method="dialog" class="iu-row"><button class="iu-btn" value="logout">Log out</button><button class="iu-btn iu-primary" value="stay">Stay signed in</button></form></dialog>';
        document.body.append(block);
        const dialog = block.querySelector('dialog');
        dialog.oncancel = e=>e.preventDefault();
        ui.init(block);
        let timer, busy = false;
        function reset() {
            if (dialog.open || busy) return;
            clearTimeout(timer);
            timer = setTimeout(()=>ui.get(block).warn(),890000);
        }
        block.addEventListener('iu:session',async e=>{
            e.preventDefault();
            if (e.detail.action === 'expired') {
                try { await fetch('/logout', {method:'POST'}); }
                finally { location.replace('/login?timeout=1'); }
                return;
            }
            if(e.detail.action!=='stay') return location.assign('/logout');
            busy=true;
            try {
                const res=await fetch('/keepalive',{method:'POST'});
                if(!res.ok || !(await res.json()).ok) throw new Error();
            } catch { return location.assign('/login?timeout=1'); }
            busy=false;
            reset();
        });
        for (const type of ['pointerdown','keydown','scroll','pointermove']) document.addEventListener(type,reset,{passive:true});
        reset();
    }

    // Load a single pricing/referral record's dialogs, even for 500-row lists.
    let request;
    async function openTarget(trigger) {
        request?.abort();
        const id = trigger.dataset.panelTarget.slice(1);
        const existing = document.getElementById(id);
        if (existing) return open(existing,trigger);
        const match = /^modal-[pr](?:edit|view|del|reactivate)-(\d+)$/.exec(id);
        if (!match) return;
        const controller = new AbortController();
        request=controller;
        const url=new URL(location.href);
        url.searchParams.set('panel_record',match[1]);
        trigger.disabled=true;
        const finish=ui.loading.start();
        try {
            const result=await fetch(url,{signal:controller.signal,headers:{'X-Panel-Fragment':'dialogs'}});
            if (result.redirected || !result.ok) throw new Error();
            const template=document.createElement('template');
            template.innerHTML=await result.text();
            const modal=template.content.querySelector('#'+id);
            if (controller.signal.aborted) return;
            if (!modal) throw new Error();
            trigger.disabled = false;
            trigger.focus({preventScroll:true});
            document.body.append(modal);
            modal.dispatchEvent(new Event('panel:mount',{bubbles:true}));
            modal.addEventListener('panel:closed',()=>dialogs.get(modal).remove(),{once:true});
            open(modal,trigger);
        } catch(error) {
            if (!controller.signal.aborted) await notice('Unable to open record','Refresh the list and try again.');
        } finally {trigger.disabled=false;finish();}
    }

    document.addEventListener('click',e=>{
        const target=e.target.closest('[data-panel-toggle="modal"]');
        if(target) {e.preventDefault();openTarget(target);}
        const dismiss=e.target.closest('[data-panel-close]');
        if(dismiss) close(dismiss.closest('.modal'));
    });

    function forms() {
        all(document,'form').forEach(form=>{
            if(form.method!=='get'||!document.querySelector('[data-iu-pager]')) return;
            const input=document.createElement('input');
            input.type='hidden';
            input.name='per_page';
            input.value=document.querySelector('[data-iu-pager]').dataset.size;
            form.append(input);
        });
        // Reveal the first invalid field even when its language tab is hidden.
        let validating = false;
        document.addEventListener('invalid', event => {
            if (validating) return;
            validating = true;
            queueMicrotask(() => { validating = false; });
            const pane = event.target.closest('[data-iu-panel][hidden]');
            if (pane) document.getElementById(pane.getAttribute('aria-labelledby'))?.click();
        }, true);
        document.addEventListener('submit',async e=>{
            const form=e.target;
            if(e.defaultPrevented || form.method!=='post') return;
            const invalidTime = all(form,'input[data-panel-time]').find(input =>
                !input.disabled && input.value && ((input.min && input.value < input.min) || (input.max && input.value > input.max))
            );
            if (invalidTime) {
                e.preventDefault();
                await notice('Check the time', invalidTime.dataset.panelLabel + ' is outside the allowed range.');
                return;
            }
            const missing=form.querySelector('input[data-required]:not(:disabled):not([value]),input[data-required][value=""]:not(:disabled)');
            if(missing && !missing.value) {
                e.preventDefault();
                await notice('Choose a date',missing.dataset.panelLabel);
                return;
            }
            // Named controls such as name="action" can mask form.action.
            const action=new URL(form.getAttribute('action') || location.href, location.href);
            const article=form.matches('[data-master-article-form]');
            const rename=action.pathname==='/article-assets/rename';
            if(!article && !rename && !/^\/(master-(brand|car|product|distributor)|shop\/(pricing|referrals))$/.test(action.pathname)) return;
            e.preventDefault();
            if(form.dataset.saving) return;
            form.dataset.saving='1';
            const submit=e.submitter || form.querySelector('[type=submit]');
            const data=new FormData(form,e.submitter);
            if(submit){submit.disabled=true;submit.setAttribute('aria-busy','true');}
            const finish=ui.loading.start();
            try {
                const headers={Accept:'application/json'};
                const res=await fetch(action,{method:'POST',body:data,headers});
                const dest=new URL(res.url);
                if(dest.pathname==='/login') return location.assign(dest);
                const result=await res.json().catch(()=>null);
                if (!res.ok || !result?.ok) {
                    await notice('Unable to save',result?.message || 'Check whether the change was saved before retrying.');
                    return;
                }
                await notice('Saved',result.message,'success');
                if (article) return location.assign(form.dataset.mode==='create' ? '/master-article' : action);
                const current=new URL(location.href);
                for(const key of ['error','message','modal','asset_saved','asset_replaced','asset_error']) current.searchParams.delete(key);
                location.replace(current);
            } catch {
                await notice('Connection interrupted','Check whether the change was saved before trying again.');
            } finally {
                finish();
                delete form.dataset.saving;
                if(submit){submit.disabled=false;submit.removeAttribute('aria-busy');}
            }
        });
    }
    document.addEventListener('DOMContentLoaded',()=>{
        enhance(document);
        navigation();
        articleTabs(document);
        forms();
        if(document.querySelector('[data-iu-sidebar]')) sessionWarning();
        all(document,'.dropdown').forEach(el=>{
            if(el.querySelector(':scope > [data-panel-toggle=dropdown]')){
                el.dataset.iuActions='';
                ui.init(el);
            }
        });
        all(document,'[data-panel-toggle=tooltip]').forEach(el=>{
            const wrapper=document.createElement('span');
            wrapper.dataset.iuTip='';
            const tip=div('iu-tip');
            tip.setAttribute('role','tooltip');
            tip.textContent=el.title;
            el.removeAttribute('title');
            el.before(wrapper);
            wrapper.append(el,tip);
            ui.init(wrapper);
        });
    });
})();
