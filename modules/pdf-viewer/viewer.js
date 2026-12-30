(() => {
    'use strict';
    const paths = {
        side:'M3 4h18v16H3z M9 4v16', prev:'M15 5l-7 7 7 7', next:'M9 5l7 7-7 7',
        minus:'M5 12h14', plus:'M5 12h14 M12 5v14',
        rotate:'M4 4v6h6 M4 10a8 8 0 1 1 2 8',
        full:'M3 9V3h6 M15 3h6v6 M21 15v6h-6 M9 21H3v-6',
        find:'M16 16l5 5 M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0'
    };
    function button(key, label, icon = key) {
        return '<button type="button" data-key="'+key+'" title="'+label+'" aria-label="'+label+'">' +
            '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="'+paths[icon]+'"/></svg></button>';
    }

    function fallback(root, message) {
        const open = root.querySelector('.pdf-open');
        open.hidden = false;
        const status = root.querySelector('.pdf-status');
        status.textContent = message || '無法啟動閱讀器，請另開 PDF。';
        if (navigator.pdfViewerEnabled !== false && !root.querySelector('.pdf-native')) {
            const frame = document.createElement('object');
            frame.className = 'pdf-native';
            frame.type = 'application/pdf';
            frame.data = open.href;
            frame.setAttribute('aria-label', root.getAttribute('aria-label'));
            frame.textContent = '瀏覽器未能內嵌文件，請使用上方另開連結。';
            status.before(frame);
            status.textContent += ' 已嘗試使用瀏覽器內建閱讀器。';
        }
    }

    async function start(root) {
        const options = JSON.parse(root.dataset.options || '{}');
        const status = root.querySelector('.pdf-status');
        const base = root.dataset.engine;
        status.textContent = '正在載入 PDF…';
        let lib, doc;
        try {
            let timer;
            try {
                lib = await Promise.race([import(base + 'pdf-6.5.438.min.js'),
                    new Promise((_,reject)=>{ timer = setTimeout(()=>reject(new Error('timeout')),30000); })]);
            } finally { clearTimeout(timer); }
            lib.GlobalWorkerOptions.workerSrc = base + 'pdf.worker-6.5.438.min.js';
            const task = lib.getDocument({
                url:root.querySelector('.pdf-open').href, enableXfa:false, isEvalSupported:false,
                cMapUrl:base+'cmaps/', cMapPacked:true, standardFontDataUrl:base+'standard_fonts/',
                iccUrl:base+'iccs/', wasmUrl:base+'wasm/'
            });
            doc = await task.promise;
        } catch (e) {
            status.textContent = !lib ? '瀏覽器不支援或閱讀元件無法載入，請另開 PDF。' :
                e.status === 404 ? '找不到檔案，請確認文件網址。' : '無法讀取 PDF，可能是檔案受保護、損壞或連線失敗。請另開 PDF。';
            return fallback(root,status.textContent);
        }
        const total = doc.numPages;
        // Only constant UI markup. PDF text is rendered by TextLayer and never interpreted as HTML.
        status.insertAdjacentHTML('beforebegin',
            '<div class="pdf-tools"><div>'+button('side','縮圖')+button('prev','上一頁')+
            '<input aria-label="頁碼" inputmode="numeric" size="3"> / <span></span>'+button('next','下一頁')+
            '</div><div>'+button('minus','縮小')+'<select aria-label="縮放"><option value="width">符合寬度</option><option value="page">整頁</option><option value="actual">100%</option><option value="custom" disabled></option></select>'+
            button('plus','放大')+'</div><div>'+button('rotate','順時針旋轉')+button('find','搜尋文字')+button('full','全螢幕')+'</div></div>'+
            '<div class="pdf-search" hidden><input aria-label="搜尋 PDF" type="search" placeholder="搜尋文件文字" maxlength="150">'+
            button('back','上一筆','prev')+button('forward','下一筆','next')+'<span role="status"></span></div>'+
            '<div class="pdf-layout"><div class="pdf-side" role="group" aria-label="頁面縮圖"></div>'+
            '<div class="pdf-stage" tabindex="0" role="region" aria-label="文件閱讀區"></div></div>');
        const $ = selector => root.querySelector(selector);
        const key = name => $('[data-key="'+name+'"]');
        const stage = $('.pdf-stage'), side = $('.pdf-side'), input = $('.pdf-tools input');
        const zoom = $('select'), search = $('.pdf-search'), query = $('.pdf-search input'), count = $('.pdf-search span');
        let visible = true;
        let page = 1, angle = 0, scale = 1, serial = 0, renderTask, layer, activePage;
        let hits = [], index = -1, searchId = 0, timer, narrow = root.clientWidth < 600;
        $('.pdf-tools span').textContent = total;
        zoom.value = narrow ? 'width' : root.dataset.zoom;
        key('side').hidden = options.sidebar === false;
        key('find').hidden = options.search === false;
        function panel(open) {
            open = open && options.sidebar !== false;
            side.hidden = !open;
            key('side').setAttribute('aria-expanded', String(open));
            if (open) reveal();
        }
        function reveal() {
            const item = side.children[page-1];
            if (!item || side.hidden) return;
            if (item.offsetTop < side.scrollTop || item.offsetTop+item.offsetHeight > side.scrollTop+side.clientHeight)
                side.scrollTop = item.offsetTop - 10;
        }

        // Keep one full-size canvas and only visible thumbnails.
        const thumbnails = new IntersectionObserver(entries => {
            for (const entry of entries) {
                const item = entry.target;
                if (!entry.isIntersecting) {
                    item.task?.cancel();
                    item.replaceChildren(item.lastElementChild);
                    item.token = null;
                } else if (!item.token) thumbnail(item);
            }
        }, {root:side});
        async function thumbnail(item) {
            const token = item.token = {};
            try {
                const p = await doc.getPage(Number(item.dataset.page));
                if (item.token !== token) return;
                const v = p.getViewport({scale:1});
                const viewport = p.getViewport({scale:Math.min(180/v.width,210/v.height)});
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                canvas.setAttribute('aria-hidden','true');
                item.prepend(canvas);
                item.task = p.render({canvas,viewport,annotationMode:lib.AnnotationMode.DISABLE});
                await item.task.promise;
                if (p !== activePage) p.cleanup();
            } catch { /* The numbered button remains usable even if this preview fails. */ }
        }
        function makeThumbs(first) {
            const end = Math.min(first+100,total+1);
            for (let n=first;n<end;n++) {
                const item = document.createElement('button');
                item.type = 'button';
                item.dataset.page = n;
                item.tabIndex = n === page ? 0 : -1;
                item.setAttribute('aria-label','第 '+n+' 頁');
                const number = document.createElement('span');
                number.textContent = n;
                item.append(number);
                if (n === page) item.setAttribute('aria-current','page');
                item.onclick = () => {
                    if (narrow) { panel(false); stage.focus({preventScroll:true}); }
                    go(n);
                };
                side.append(item);
                if (visible) thumbnails.observe(item);
            }
            if (end <= total) requestAnimationFrame(()=>makeThumbs(end));
            else reveal();
        }

        function highlight() {
            const hit = hits[index];
            if (!hit || hit.page !== page || !layer) return;
            let offset = 0, first;
            for (const span of layer.textDivs) {
                const value = span.textContent;
                const from = Math.max(0,hit.start-offset), to = Math.min(value.length,hit.end-offset);
                if (from < to) {
                    const mark = document.createElement('mark');
                    mark.textContent = value.slice(from,to);
                    span.replaceChildren(value.slice(0,from),mark,value.slice(to));
                    first ||= mark;
                }
                offset += value.length;
            }
            if (first) {
                const rect = first.getBoundingClientRect(), area = stage.getBoundingClientRect();
                stage.scrollTop += rect.top-area.top-area.height/3;
                stage.scrollLeft += rect.left-area.left-area.width/3;
            }
        }
        async function draw() {
            if (!visible) return;
            root.querySelector('.pdf-native')?.remove();
            root.querySelector('.pdf-layout').hidden = false;
            const current = ++serial;
            renderTask?.cancel();
            layer?.cancel();
            layer = null;
            stage.replaceChildren();
            status.textContent = '正在繪製第 '+page+' 頁…';
            let painted = false;
            try {
                const p = await doc.getPage(page);
                if (current !== serial) return;
                if (activePage && activePage !== p) activePage.cleanup();
                activePage = p;
                const rotation = (p.rotate+angle)%360;
                const raw = p.getViewport({scale:1,rotation});
                const width = Math.max(1,stage.clientWidth-32)/raw.width;
                if (zoom.value === 'width') scale = width;
                if (zoom.value === 'page') scale = Math.min(width,(stage.clientHeight-32)/raw.height);
                if (zoom.value === 'actual') scale = 1;
                scale = Math.min(scale,8192/Math.max(raw.width,raw.height));
                zoom.lastElementChild.textContent = Math.round(scale*100)+'%';
                const viewport = p.getViewport({scale,rotation});
                const ratio = Math.min(devicePixelRatio || 1,2,Math.sqrt(10000000/(viewport.width*viewport.height)),8192/Math.max(viewport.width,viewport.height));
                const sheet = document.createElement('div'), canvas = document.createElement('canvas');
                sheet.className = 'pdf-sheet';
                sheet.style.width = viewport.width+'px';
                sheet.style.height = viewport.height+'px';
                canvas.width = Math.ceil(viewport.width*ratio);
                canvas.height = Math.ceil(viewport.height*ratio);
                canvas.setAttribute('aria-label','第 '+page+' 頁');
                sheet.append(canvas);
                stage.append(sheet);
                stage.scrollTo(0,0);
                renderTask = p.render({canvas,viewport,transform:[ratio,0,0,ratio,0,0],annotationMode:lib.AnnotationMode.DISABLE});
                await renderTask.promise;
                painted = true;
                if (current !== serial) return;
                const text = document.createElement('div');
                text.className = 'pdf-text';
                text.style.setProperty('--total-scale-factor',viewport.scale*viewport.userUnit);
                sheet.append(text);
                layer = new lib.TextLayer({textContentSource:p.streamTextContent(),container:text,viewport});
                await layer.render();
                if (current !== serial) return;
                status.textContent = '第 '+page+' 頁，共 '+total+' 頁'+(text.textContent.trim()?'':' · 本頁無可搜尋文字，可能為掃描影像。');
                highlight();
            } catch {
                if (current === serial) {
                    root.querySelector('.pdf-open').hidden = false;
                    status.textContent = '此頁無法完整顯示，請另開 PDF。';
                    if (!painted) {
                        stage.replaceChildren();
                        root.querySelector('.pdf-layout').hidden = true;
                        fallback(root,status.textContent);
                    }
                }
            }
        }
        function go(n) {
            const old = side.querySelector('[aria-current]');
            if (old) { old.removeAttribute('aria-current'); old.tabIndex = -1; }
            page = Math.max(1,Math.min(total,Number.isInteger(n) && n ? n : page));
            input.value = page;
            key('prev').disabled = page === 1;
            key('next').disabled = page === total;
            side.children[page-1]?.setAttribute('aria-current','page');
            if (side.children[page-1]) side.children[page-1].tabIndex = 0;
            reveal();
            draw();
        }
        function jump(step) {
            if (!hits.length) return;
            index = (index+step+hits.length)%hits.length;
            count.textContent = (index+1)+' / '+hits.length+' 筆';
            go(hits[index].page);
        }
        async function find(id, word) {
            const matches = [];
            let readable = false;
            try {
                const pattern = new RegExp(word.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'giu');
                for (let n=1;n<=total;n++) {
                    if (id !== searchId) return;
                    count.textContent = '搜尋中 '+n+' / '+total;
                    const p = await doc.getPage(n);
                    const content = await p.getTextContent();
                    if (id !== searchId) return;
                    const value = content.items.map(item=>item.str).join('');
                    if (value.trim()) readable = true;
                    for (const m of value.matchAll(pattern)) {
                        matches.push({page:n,start:m.index,end:m.index+m[0].length});
                        if (matches.length > 50000) { count.textContent='超過 50,000 筆，請縮小搜尋範圍。'; return; }
                    }
                    if (p !== activePage) p.cleanup();
                }
                hits = matches;
                key('forward').disabled = key('back').disabled = !hits.length;
                if (hits.length) jump(1);
                else count.textContent = readable ? '找不到符合文字' : '文件無可搜尋文字，可能為掃描影像。';
            } catch { if (id === searchId) count.textContent = '搜尋未完成，請另開 PDF。'; }
        }
        query.oninput = () => {
            clearTimeout(timer);
            const id = ++searchId, word = query.value.trim();
            hits = []; index = -1;
            count.textContent = '';
            key('forward').disabled = key('back').disabled = true;
            stage.querySelectorAll('mark').forEach(mark=>mark.replaceWith(mark.textContent));
            if (word) timer = setTimeout(()=>find(id,word),350);
        };
        query.oninput();
        query.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); jump(e.shiftKey?-1:1); } };
        key('forward').onclick = ()=>jump(1);
        key('back').onclick = ()=>jump(-1);
        key('find').onclick = () => {
            search.hidden = !search.hidden;
            key('find').setAttribute('aria-expanded',String(!search.hidden));
            if (!search.hidden) query.focus();
        };
        key('find').setAttribute('aria-expanded','false');
        key('side').onclick = ()=>panel(side.hidden);
        key('prev').onclick = ()=>go(page-1);
        key('next').onclick = ()=>go(page+1);
        input.onchange = ()=>go(Number(input.value));
        input.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); input.blur(); } };
        zoom.onchange = draw;
        for (const name of ['minus','plus']) key(name).onclick = () => {
            zoom.value = 'custom';
            scale = Math.max(0.05,Math.min(6,scale*(name==='plus'?1.25:0.8)));
            draw();
        };
        key('rotate').onclick = ()=>{ angle+=90; draw(); };
        key('full').hidden = !document.fullscreenEnabled || options.full === false;
        key('full').onclick = async () => {
            try { if (document.fullscreenElement) await document.exitFullscreen(); else await root.requestFullscreen(); }
            catch { status.textContent = '無法切換全螢幕，請另開 PDF。'; }
        };
        root.onfullscreenchange = ()=>key('full').setAttribute('aria-pressed',String(document.fullscreenElement === root));
        root.addEventListener('keydown', e=>{
            if (e.key === 'Escape') {
                if (!search.hidden) { key('find').click(); key('find').focus(); }
                else if (narrow && !side.hidden) { panel(false); key('side').focus(); }
            }
            if (e.target === stage && ['ArrowLeft','ArrowRight'].includes(e.key)) {
                e.preventDefault(); go(page+(e.key==='ArrowRight'?1:-1));
            }
        });
        side.addEventListener("keydown", e => {
            if (!["ArrowUp","ArrowDown","Home","End"].includes(e.key)) return;
            e.preventDefault();
            go(e.key === "Home" ? 1 : e.key === "End" ? total : page + (e.key === "ArrowUp" ? -1 : 1));
            side.children[page-1]?.focus({preventScroll:true});
        });
        panel(!narrow);
        go(options.page || 1);
        if (options.sidebar !== false) requestAnimationFrame(()=>makeThumbs(1));
        let resize;
        const visibility = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting === visible) return;
            visible = entry.isIntersecting;
            if (visible) {
                draw();
                for (const item of side.children) thumbnails.observe(item);
            } else {
                clearTimeout(resize);
                ++serial;
                renderTask?.cancel();
                layer?.cancel();
                stage.replaceChildren();
                activePage?.cleanup();
                thumbnails.disconnect();
                for (const item of side.children) {
                    item.task?.cancel();
                    item.token = null;
                    item.querySelector("canvas")?.remove();
                }
            }
        }, {rootMargin:"600px"});
        visibility.observe(root);
        new ResizeObserver(()=>{
            const small = root.clientWidth < 600;
            if (small !== narrow) { narrow = small; panel(!small); }
            clearTimeout(resize);
            if (visible && !root.querySelector('.pdf-native')) resize = setTimeout(draw,120);
        }).observe(stage);
    }
    if (!window.IntersectionObserver || !window.ResizeObserver) {
        document.querySelectorAll('.wutm-pdf').forEach(root=>fallback(root));
        return;
    }
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) if (entry.isIntersecting) {
            observer.unobserve(entry.target);
            start(entry.target).catch(()=>fallback(entry.target));
        }
    },{rootMargin:'320px'});
    document.querySelectorAll('.wutm-pdf').forEach(root=>observer.observe(root));
})();
