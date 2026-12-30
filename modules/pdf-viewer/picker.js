(() => {
    const box = document.querySelector('#wupdf-admin');
    if (!box) return;
    function pick(callback) {
        const frame = wp.media({title:'選取 PDF',library:{type:'application/pdf'},multiple:false});
        frame.on('select',()=>callback(frame.state().get('selection').first().toJSON()));
        frame.open();
    }
    box.querySelectorAll('[data-copy]').forEach(button => button.onclick = async () => {
        const input = button.previousElementSibling;
        input.select();
        try {
            await navigator.clipboard.writeText(input.value);
            button.textContent = '已複製';
        } catch { button.textContent = '已選取，請手動複製'; }
    });
    box.querySelectorAll('[data-remove]').forEach(form => form.onsubmit = () =>
        confirm('確認移除這組設定？已找到 '+form.dataset.remove+' 篇引用，移除後固定短代碼將停止顯示。媒體庫 PDF 會保留。'));
    const form = box.querySelector('#pdf-config');
    const preview = box.querySelector('iframe');
    if (form && preview) {
        const id = form.elements['pdf[id]'];
        let timer, sequence = 0;
        function update() {
            clearTimeout(timer);
            const request = ++sequence;
            if (!Number(id.value)) return;
            timer = setTimeout(async () => {
                const data = new FormData(form);
                data.set('action','wutm_pdf_preview');
                data.set('token',preview.dataset.token);
                try {
                    const result = await fetch(ajaxurl,{method:'POST',body:data});
                    const html = await result.text();
                    if (!result.ok || !html.startsWith('<!doctype html>')) throw new Error();
                    if (sequence !== request) return;
                    preview.height = Number(form.elements['pdf[height]'].value)+260;
                    preview.srcdoc = html;
                } catch {
                    if (sequence === request) preview.srcdoc = '無法取得預覽，請重新整理設定頁。';
                }
            },400);
        }
        form.querySelector('[data-select]').onclick = ()=>pick(doc=>{
            id.value = doc.id;
            form.querySelector('[role=status]').textContent = doc.filename;
            if (!form.elements.name.value) form.elements.name.value = doc.title || doc.filename;
            update();
        });
        form.addEventListener('input',update);
        update();
    }

    const check = box.querySelector('[data-base]');
    if (!check) return;
    const base = check.dataset.base, engine = base+'pdfjs/';
    const rows = check.querySelectorAll('td'), details = check.querySelector('pre'), canvas = check.querySelector('canvas');
    async function diagnose(url) {
        const buttons = check.querySelectorAll('button');
        function timed(promise) {
            return Promise.race([promise,new Promise((_,reject)=>setTimeout(()=>reject(new Error('連線逾時')),30000))]);
        }
        buttons.forEach(b=>b.disabled=true);
        canvas.hidden = true;
        details.textContent = '';
        rows.forEach(row=>row.textContent='檢查中…');
        let lib, worker, task, bytes;
        async function step(n, run, hint) {
            try {
                await timed(run());
                rows[n].textContent = n===4?'成功':'正常';
            } catch (e) {
                rows[n].textContent = n===4?'失敗':n===2?'缺少或無法存取':'異常';
                details.textContent += rows[n].previousElementSibling.textContent+'：'+e.message+'。'+hint+'\n';
            }
        }
        async function resource(path) {
            const res = await fetch(path,{cache:'no-cache'});
            const type = res.headers.get('content-type') || '';
            if (!res.ok || type.includes('text/html') || (path.endsWith('.js') && !/javascript|ecmascript/i.test(type))) {
                throw new Error(path.split('/').pop().split('?')[0]+' HTTP '+res.status+' '+type);
            }
            const data = new Uint8Array(await res.arrayBuffer());
            if (!data.length) throw new Error('檔案空白');
            return data;
        }
        try {
            await step(0,async()=>{
                const path = engine+'pdf-6.5.438.min.js';
                await resource(path);
                lib = await import(path);
                if (lib.version!=='6.5.438') throw new Error('引擎版本不一致');
            },'請確認主機以 JavaScript 類型提供檔案，停用腳本合併、延遲後再試。');
            await step(1,async()=>{
                if (!lib) throw new Error('主程式未載入');
                lib.GlobalWorkerOptions.workerSrc = engine+'pdf.worker-6.5.438.min.js';
                await resource(lib.GlobalWorkerOptions.workerSrc);
                worker = new lib.PDFWorker();
                await worker.promise;
                if (!(worker.port instanceof Worker)) throw new Error('已退回主執行緒');
            },'請檢查 worker-src、跨網域設定與快取版本。');
            await step(2,async()=>{
                await Promise.all(['cmaps/Adobe-CNS1-UCS2.bcmap','standard_fonts/LiberationSans-Regular.ttf',
                    'iccs/CGATS001Compat-v2-micro.icc','wasm/openjpeg.wasm','wasm/qcms_bg.wasm','wasm/jbig2.wasm']
                    .map(name=>resource(engine+name)));
            },'請確認外掛套件完整，並允許存取字型、CMap、ICC 與 WASM。');
            await step(3,async()=>{
                bytes = await resource(url);
                if (!new TextDecoder().decode(bytes.slice(0,1024)).includes('%PDF-')) throw new Error('未讀到 PDF 檔頭');
            },'請確認文件網址、權限及跨網域規則。');
            await step(4,async()=>{
                if (!lib || !bytes || !worker || rows[1].textContent!=='正常') throw new Error('請先排除上方異常');
                task = lib.getDocument({data:bytes,worker,enableXfa:false,isEvalSupported:false,
                    standardFontDataUrl:engine+'standard_fonts/',cMapUrl:engine+'cmaps/',cMapPacked:true,iccUrl:engine+'iccs/',wasmUrl:engine+'wasm/'});
                const doc = await task.promise;
                const page = await doc.getPage(1);
                const raw = page.getViewport({scale:1});
                const viewport = page.getViewport({scale:Math.min(640/raw.width,800/raw.height)});
                canvas.width = viewport.width; canvas.height = viewport.height;
                await page.render({canvas,viewport,annotationMode:lib.AnnotationMode.DISABLE}).promise;
                canvas.hidden = false;
            },'請確認文件未加密且格式正常，並清除快取。');
            if (!details.textContent) details.textContent='已用本機引擎與獨立 Worker 繪製第一頁。資源檢查包含各類代表檔案，前台快取與安全政策仍可能不同。';
        } finally {
            buttons.forEach(b=>b.disabled=false);
            await task?.destroy();
            worker?.destroy();
        }
    }
    check.querySelector('[data-check]').onclick = ()=>diagnose(base+'check.pdf');
    check.querySelector('[data-test]').onclick = ()=>pick(doc=>diagnose(doc.url));
})();
