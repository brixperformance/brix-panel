(() => {
    'use strict';
    const devices = {mobile:[430,932], tablet:[820,1180], desktop:[1440,900]};
    let overlay, frame, shell, stage, label, device = 'desktop', language = 'en', refreshTimer = 0, restoreScrollTop = 0;
    function build() {
        if (overlay) return;
        const wrap = document.createElement('div');
        wrap.innerHTML = `<div class="article-pv-overlay" role="dialog" aria-modal="true" aria-label="Article preview"><div class="article-pv-bar"><span class="article-pv-title">Article Preview</span><div class="article-pv-devices">${Object.keys(devices).map(k=>`<button type="button" class="article-pv-device${k===device?' is-active':''}" data-pv-device="${k}">${k[0].toUpperCase()+k.slice(1)}</button>`).join('')}</div><div class="article-pv-languages"><button type="button" class="article-pv-language is-active" data-pv-lang="en">EN</button><button type="button" class="article-pv-language" data-pv-lang="id">ID</button></div><button type="button" class="article-pv-close" aria-label="Close">×</button></div><div class="article-pv-stage"><div class="article-pv-shell"><iframe class="article-pv-frame" name="article-preview-frame" title="Article preview" scrolling="yes" tabindex="0"></iframe></div></div><div class="article-pv-label"></div></div>`;
        overlay=wrap.firstElementChild; document.body.appendChild(overlay);
        frame=overlay.querySelector('iframe'); shell=overlay.querySelector('.article-pv-shell'); stage=overlay.querySelector('.article-pv-stage'); label=overlay.querySelector('.article-pv-label');
        frame.addEventListener('load',()=>{enableDragScroll();if(restoreScrollTop){const root=frame.contentDocument.querySelector('.s-pagewrap')||frame.contentDocument.scrollingElement;root.scrollTop=restoreScrollTop;restoreScrollTop=0;}});
        frame.addEventListener('mouseenter',focusPreviewFrame);
        overlay.querySelector('.article-pv-close').onclick=close;
        stage.addEventListener('wheel',event=>{
            if(event.ctrlKey) return;
            event.preventDefault();
            try {
                const root=frame.contentDocument.querySelector('.s-pagewrap') || frame.contentDocument.scrollingElement;
                root.scrollBy(event.deltaX,event.deltaY);
            } catch (_) {}
        },{passive:false});
        overlay.addEventListener('click', e => {const d=e.target.closest('[data-pv-device]'); if(d){device=d.dataset.pvDevice; overlay.querySelectorAll('[data-pv-device]').forEach(x=>x.classList.toggle('is-active',x===d)); scale();} const l=e.target.closest('[data-pv-lang]'); if(l){language=l.dataset.pvLang; overlay.querySelectorAll('[data-pv-lang]').forEach(x=>x.classList.toggle('is-active',x===l)); submit();}});
        window.addEventListener('resize', scale); document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
        const source=document.querySelector('[data-master-article-form]');
        const scheduleRefresh=()=>{if(!overlay.classList.contains('is-open'))return;clearTimeout(refreshTimer);refreshTimer=window.setTimeout(()=>submit(true),400);};
        source?.addEventListener('input',scheduleRefresh);
        source?.addEventListener('change',scheduleRefresh);
        source?.addEventListener('click',()=>window.setTimeout(scheduleRefresh,0));
        const blocks=source?.querySelector('#detail-blocks');
        if(blocks)new MutationObserver(scheduleRefresh).observe(blocks,{childList:true,subtree:true});
    }
    function focusPreviewFrame(){
        try { frame.focus({preventScroll:true}); frame.contentWindow.focus(); } catch (_) {}
    }
    function enableDragScroll(){
        let doc;
        try { doc=frame.contentDocument; } catch (_) { return; }
        if(!doc || doc.documentElement.dataset.dragScrollReady==='true') return;
        doc.documentElement.dataset.dragScrollReady='true';
        doc.documentElement.style.cursor='grab';
        const scrollRoot=doc.querySelector('.s-pagewrap') || doc.scrollingElement;
        doc.addEventListener('mouseenter',focusPreviewFrame);
        doc.addEventListener('wheel',event=>{
            if(event.ctrlKey) return;
            const multiplier=event.deltaMode===1 ? 18 : (event.deltaMode===2 ? frame.clientHeight : 1);
            scrollRoot.scrollBy({
                left:event.deltaX*multiplier,
                top:event.deltaY*multiplier,
                behavior:'auto'
            });
            event.preventDefault();
        },{passive:false});
        let dragging=false,startX=0,startY=0,scrollX=0,scrollY=0,moved=false;
        doc.addEventListener('mousedown',event=>{
            if(event.button!==0 || event.target.closest('a,button,input,textarea,select,summary')) return;
            dragging=true;moved=false;startX=event.clientX;startY=event.clientY;scrollX=scrollRoot.scrollLeft;scrollY=scrollRoot.scrollTop;
            doc.documentElement.style.cursor='grabbing';doc.body.style.userSelect='none';
        });
        doc.addEventListener('mousemove',event=>{
            if(!dragging) return;
            const dx=event.clientX-startX,dy=event.clientY-startY;
            if(Math.abs(dx)>3 || Math.abs(dy)>3) moved=true;
            if(!moved) return;
            event.preventDefault();scrollRoot.scrollTo(scrollX-dx,scrollY-dy);
        });
        const stop=()=>{if(!dragging)return;dragging=false;doc.documentElement.style.cursor='grab';doc.body.style.userSelect='';};
        doc.addEventListener('mouseup',stop);doc.addEventListener('mouseleave',stop);
        doc.addEventListener('click',event=>{if(moved){event.preventDefault();event.stopPropagation();moved=false;}},true);
        requestAnimationFrame(focusPreviewFrame);
    }
    function scale(){
        const [w,h]=devices[device];
        const availableWidth=Math.max(100,stage.clientWidth-32);
        const availableHeight=Math.max(160,stage.clientHeight-16);
        if(overlay.classList.contains('is-split')){
            const ratio=Math.min(1,availableWidth/w,availableHeight/h);
            frame.style.width=w+'px';
            frame.style.height=h+'px';
            frame.style.transformOrigin='top left';
            frame.style.transform=`scale(${ratio})`;
            shell.style.width=Math.floor(w*ratio)+'px';
            shell.style.height=Math.floor(h*ratio)+'px';
            label.textContent=`${w} × ${h}px · ${Math.round(ratio*100)}% · Live editing`;
            return;
        }
        const viewportWidth=Math.min(w,availableWidth);
        const viewportHeight=Math.min(h,availableHeight);
        frame.style.width=viewportWidth+'px';
        frame.style.height=viewportHeight+'px';
        frame.style.transformOrigin='top left';
        frame.style.transform='none';
        shell.style.width=viewportWidth+'px';
        shell.style.height=viewportHeight+'px';
        label.textContent=`${viewportWidth} × ${viewportHeight}px viewport · Click and drag to scroll`;
    }
    function close(){if(!overlay)return;clearTimeout(refreshTimer);overlay.classList.remove('is-open','is-split');document.body.classList.remove('article-pv-live-open');document.body.style.overflow='';frame.src='about:blank';}
    function submit(preserveScroll=false){const source=document.querySelector('[data-master-article-form]');if(!source)return;try{const root=frame.contentDocument.querySelector('.s-pagewrap')||frame.contentDocument.scrollingElement;restoreScrollTop=preserveScroll?root.scrollTop:0;if(!preserveScroll)root.scrollTo(0,0);}catch(_){restoreScrollTop=0;}const form=document.createElement('form');form.method='post';form.action='/master-article/preview';form.target='article-preview-frame';form.hidden=true;new FormData(source).forEach((value,key)=>{if(value instanceof File)return;const input=document.createElement('input');input.type='hidden';input.name=key;input.value=value;form.appendChild(input);});const lang=document.createElement('input');lang.type='hidden';lang.name='preview_language';lang.value=language;form.appendChild(lang);document.body.appendChild(form);form.submit();form.remove();}
    document.addEventListener('click',e=>{if(!e.target.closest('[data-article-preview]'))return;build();const split=window.innerWidth>=1200;overlay.classList.add('is-open');overlay.classList.toggle('is-split',split);document.body.classList.toggle('article-pv-live-open',split);document.body.style.overflow=split?'':'hidden';scale();submit();});
})();
