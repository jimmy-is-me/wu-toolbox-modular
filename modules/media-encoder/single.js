(() => {
    const cfg = window.wmeSingle;
    if (!cfg) return;
    const labels = {current:'已套用目前設定',stale:'已套用，設定已變更',clear:'已移除或已確認未套用',unknown:'無處理紀錄',check:'檔案已變動或舊紀錄需確認',font:'已套印，原字型需確認'};
    const backups = {indexed:'有備份，操作時驗證',missing:'備份檔遺失',none:'尚無原圖備份紀錄'};
    const pending = new Set();
    const tasks = {stamp:'套用或重套浮水印',convert:'轉換 WebP',remove:'移除浮水印',restore:'還原原圖'};
    function button(task, label) {
        const node = document.createElement('button');
        node.type = 'button';
        node.className = 'button';
        node.dataset.wmeSingle = task;
        node.textContent = label;
        return node;
    }
    function render(panel, data) {
        const {row, webp, result} = data;
        const status = row.state;
        const body = panel.lastElementChild;
        body.replaceChildren();
        const note = document.createElement('p');
        note.textContent = [row.mime, row.width + ' × ' + row.height, labels[status.status], backups[status.backup],
            status.at && '處理於 ' + status.at, status.profile && '設定檔 ' + status.profile].filter(Boolean).join(' · ');
        body.append(note);
        if (status.attempt || result) {
            const p = document.createElement('p');
            p.textContent = '最近結果　' + (result || status.attempt).message;
            body.append(p);
        }
        const canRebuild = row.local && status.backup === 'indexed' && status.status !== 'check';
        const known = status.status !== 'unknown';
        const mayWrite = row.local && status.status !== 'check' && (!known || canRebuild);
        if (mayWrite) body.append(button('stamp', tasks.stamp));
        if (mayWrite && row.convertible && webp) body.append(button('convert', tasks.convert));
        if (!mayWrite) body.append(document.createTextNode('請先確認目前檔案與原圖備份，才能安全重建。'));
        if (status.status === 'check' && status.backup === 'indexed') {
            // Legacy records may be verified on demand without mutating the attachment.
            body.append(button('verify', '驗證檔案與備份'));
        }
        const menu = document.createElement('details');
        const title = document.createElement('summary');
        title.textContent = '更多操作';
        menu.append(title);
        if (canRebuild && status.marked) menu.append(button('remove', tasks.remove));
        if (canRebuild) menu.append(button('restore', tasks.restore));
        if (cfg.manage) {
            const link = document.createElement('a');
            link.href = cfg.batch;
            link.textContent = '前往批次處理';
            menu.append(link);
        }
        if (menu.childElementCount > 1) body.append(menu);
    }
    document.addEventListener('click', async event => {
        const target = event.target.closest('[data-wme-single]');
        if (!target) return;
        const panel = target.closest('.wme-single');
        if (!panel || pending.has(panel.dataset.id)) return;
        const operation = target.dataset.wmeSingle;
        if (operation === 'restore' && !confirm('還原會使用原始檔案，可能重新公開原始 EXIF（含位置資訊）。確定繼續？')) return;
        const id = panel.dataset.id;
        pending.add(id);
        panel.setAttribute('aria-busy','true');
        const status = document.createElement('p');
        status.textContent = '正在處理，請稍候…';
        panel.lastElementChild.append(status);
        panel.querySelectorAll('button').forEach(item => item.disabled = true);
        try {
            const response = await fetch(cfg.url,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'wme_single',nonce:cfg.nonce,id,operation})});
            const reply = await response.json();
            if (!reply.success) throw new Error(reply.data?.message || '處理失敗，請重試');
            const {attachment, row} = reply.data;
            if (attachment && window.wp?.media?.attachment) {
                const model=window.wp.media.attachment(Number(id));
                model.set(attachment);
            }
            if (!panel.isConnected || panel.dataset.id !== id) return;
            render(panel,reply.data);
            if (attachment) {
                // The Backbone update refreshes the modal. The edit page uses static HTML.
                if (panel.closest('#wme-attachment')) {
                    const image=document.querySelector('#attachment-preview img, .wp_attachment_holder img');
                    if (image) { image.removeAttribute('srcset'); image.src=row.url; }
                    const url=document.getElementById('attachment_url') || document.getElementById('attachment-url');
                    if (url) url.value=row.url;
                    const set=(selector,text)=>{
                        const field=document.querySelector(selector);
                        if(field)field.textContent=text;
                    };
                    set('.misc-pub-filename strong',row.name);
                    set('.misc-pub-filetype strong',row.mime);
                    set('.misc-pub-dimensions strong',row.width+' × '+row.height);
                    const download=document.querySelector('.misc-pub-download a');
                    if(download)download.href=row.url;
                }
                if (panel.isConnected) {
                    const link=document.createElement('a');
                    link.href=row.url;
                    link.textContent='開啟新圖片';
                    panel.lastElementChild.append(link);
                }
            }
        } catch (error) { status.textContent=error.message; }
        finally {
            pending.delete(id);
            panel.removeAttribute('aria-busy');
            panel.querySelectorAll('button').forEach(item => item.disabled = false);
        }
    });
    function mount(node) {
        if (!(node instanceof Element)) return;
        const panels=node.matches('.wme-single[data-initial]')?[node]:node.querySelectorAll('.wme-single[data-initial]');
        for(const panel of panels) {
            const data=JSON.parse(panel.dataset.initial);
            delete panel.dataset.initial;
            render(panel,data);
        }
    }
    function init() {
        mount(document.body);
        const observer=new MutationObserver(records=>{
            for(const record of records) for(const node of record.addedNodes) mount(node);
        });
        observer.observe(document.body,{childList:true,subtree:true});
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init,{once:true});
    else init();
})();
