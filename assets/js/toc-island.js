(() => {
    'use strict';
    const phone = matchMedia('(max-width: 767px)');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const system = matchMedia('(prefers-color-scheme: dark)');
    const icon = path => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="' + path + '"/></svg>';
    const template = `
        <div class="wu-is-shade"></div>
        <div class="wu-is-shape">
          <button type="button" class="wu-is-trigger" aria-expanded="false">
            <span class="wu-is-dot"></span><span class="wu-is-label"></span>
            <svg class="wu-is-ring" width="26" height="26" viewBox="0 0 32 32" fill="none" stroke-width="3" aria-hidden="true">
              <circle cx="16" cy="16" r="13" stroke="currentColor" opacity=".18"/>
              <circle class="wu-is-value" cx="16" cy="16" r="13" pathLength="100" stroke-dasharray="100" stroke-dashoffset="100" stroke-linecap="round"/>
            </svg><span class="wu-is-arrow">${icon('M6 15l6-6 6 6')}</span>
          </button>
          <section class="wu-is-panel" aria-label="文章目錄" inert>
            <div class="wu-is-top"><strong>文章目錄</strong><span class="wu-is-percent"></span>
              <button type="button" class="wu-is-close" aria-label="關閉目錄">${icon('M6 6l12 12M18 6L6 18')}</button>
            </div>
          </section>
        </div>`;

    function siteDark() {
        const root = document.documentElement;
        for (const el of [root, document.body]) {
            if (el.matches('.dark,.dark-mode,.is-dark,[data-theme="dark"],[data-color-mode="dark"]')) return true;
        }
        const rgb = getComputedStyle(document.body).backgroundColor.match(/[\d.]+/g);
        if (rgb && rgb[3] !== '0') return rgb[0]*.299 + rgb[1]*.587 + rgb[2]*.114 < 128;
        return getComputedStyle(root).colorScheme === 'dark';
    }

    // Keep custom text legible even if both color pickers are set to the same shade.
    function readableInk(background, ink) {
        function luminance(hex) {
            return hex.slice(1).match(/../g).reduce((sum, pair, i) => {
                const c = parseInt(pair,16)/255;
                return sum + [0.2126,0.7152,0.0722][i]*(c<=0.04045 ? c/12.92 : ((c+0.055)/1.055)**2.4);
            },0);
        }
        const bg = luminance(background), fg = luminance(ink);
        if ((Math.max(bg,fg)+0.05)/(Math.min(bg,fg)+0.05) >= 4.5) return ink;
        return bg > 0.179 ? '#000000' : '#ffffff';
    }

    function mount(toc, demo) {
        if (toc.dataset.islandReady) return;
        const original = [...toc.querySelectorAll('.wu-toc-link')];
        const targets = demo ? [] : original.map(a => {
            try { return document.getElementById(decodeURIComponent(a.hash.slice(1))); }
            catch { return null; }
        });
        const id = toc.dataset.wuTocRoot;
        if (!original.length || targets.some(t => !t) || !/^wu-toc-\d+$/.test(id)) return;
        const start = document.querySelector('[data-wu-start="' + id + '"]');
        const end = document.querySelector('[data-wu-end="' + id + '"]');
        if (!demo && (!start || !end || !window.wuTocSetup)) return;
        toc.dataset.islandReady = '1';
        const host = document.createElement('div');
        host.hidden = !demo;
        host.className = 'wu-toc-island';
        host.innerHTML = template;
        const get = cls => host.querySelector('.wu-is-' + cls);
        const trigger = get('trigger'), panel = get('panel'), close = get('close');
        const label = get('label'), percent = get('percent'), ring = get('value');
        panel.id = id + '-panel';
        trigger.setAttribute('aria-controls', panel.id);
        const nav = toc.cloneNode(true);
        ['data-wu-toc-root','data-wu-island','data-island-ready','data-toc-ready','hidden'].forEach(key => nav.removeAttribute(key));
        nav.querySelectorAll('[id]').forEach(el => { el.id += '-island'; });
        nav.querySelectorAll('[aria-controls]').forEach(el => el.setAttribute('aria-controls', el.getAttribute('aria-controls') + '-island'));
        panel.append(nav);
        (demo || document.body).append(host);
        const links = [...nav.querySelectorAll('.wu-toc-link')];
        let settings, expand, index = -1, open = false, frame = 0, dirty = true;
        let positions = [], top = 0, bottom = 0, progress = -1, inlineTop = 0, inlineHeight = 0;
        const privacy = document.getElementById('wutm-atm-privacy');
        const preferences = document.getElementById('wutm-atm-privacy-dialog');
        const tails = demo ? [] : [...start.parentElement.querySelectorAll('footer,.related-posts,.ct-related-posts,.related.products,.wp-block-comments,#comments,.wu-views')]
            .filter(el => (targets[targets.length-1].compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING)
                && (el.compareDocumentPosition(end) & Node.DOCUMENT_POSITION_FOLLOWING));
        const slider = demo && document.getElementById('wu-toc-demo-progress');

        function reveal() {
            const link = links[index];
            if (!open || !link) return;
            for (let el = link.closest('.wu-toc-children'); el; el = el.parentElement.closest('.wu-toc-children')) {
                if (el.inert) expand(el.previousElementSibling.querySelector('button'), true);
            }
            const box = nav.getBoundingClientRect(), row = link.getBoundingClientRect();
            if (row.top < box.top || row.bottom > box.bottom) nav.scrollTop += row.top - box.top - (box.height-row.height)/2;
        }
        function toggle(next, focus = true) {
            open = next;
            host.classList.toggle('is-open', open);
            trigger.setAttribute('aria-expanded', String(open));
            trigger.inert = open;
            panel.inert = !open;
            if (focus) (open ? close : trigger).focus({preventScroll:true});
            if (open) requestAnimationFrame(reveal);
        }
        get('shape').addEventListener('transitionend', e => { if (e.propertyName === 'height') reveal(); });
        nav.addEventListener('transitionend', e => { if (e.propertyName === 'grid-template-rows' && !e.target.inert) reveal(); });
        nav.addEventListener('click', e => {
            if (e.target.closest('[data-toc-action="expand"]')) requestAnimationFrame(reveal);
        });
        trigger.onclick = () => toggle(true);
        close.onclick = () => toggle(false);
        document.addEventListener('keydown', e => { if (open && e.key === 'Escape') toggle(false); });
        document.addEventListener('pointerdown', e => {
            if (open && !get('shape').contains(e.target) && (!demo || demo.contains(e.target))) toggle(false, e.target === get('shade'));
        });
        // Non-modal navigation: leaving it with Tab releases the backdrop.
        document.addEventListener('focusin', e => {
            if (open && !demo && !host.contains(e.target) && !targets.includes(e.target)) toggle(false,false);
        });
        if (!demo) expand = window.wuTocSetup(nav, () => { if (settings.close) toggle(false,false); });
        else links.forEach((a,i) => a.onclick = e => {
            e.preventDefault();
            slider.value = Math.round(i*100/(links.length-1));
            if (settings.close) toggle(false);
            schedule();
        });

        function update(i, value) {
            if (i !== index) {
                [original,links].forEach(list => {
                    list[index]?.removeAttribute('aria-current');
                    list[i].setAttribute('aria-current','location');
                });
                const name = links[i].querySelector('.wu-toc-text').textContent;
                const direction = i > index ? 1 : -1;
                label.textContent = settings.chapter ? name : '文章目錄';
                trigger.setAttribute('aria-label', '開啟文章目錄 · ' + label.textContent);
                if (settings.chapter && index >= 0 && settings.motion && !reduced.matches && label.animate) {
                    label.getAnimations().forEach(a => a.cancel());
                    label.animate([{transform:'translateY(' + direction*11 + 'px)',opacity:0,filter:'blur(3px)'},
                        {transform:'translateY(0)',opacity:1,filter:'blur(0)'}], {duration:340,easing:'cubic-bezier(.22,1,.36,1)'});
                }
                index = i;
                reveal();
            }
            if (value !== progress) {
                progress = value;
                ring.style.strokeDashoffset = 100-value;
                percent.textContent = Math.round(value) + '%';
            }
        }

        function render() {
            frame = 0;
            if (demo) {
                update(Math.round(slider.value*(links.length-1)/100), Number(slider.value));
                return;
            }
            const y = window.scrollY, h = window.innerHeight;
            if (dirty) {
                const inline = toc.getBoundingClientRect();
                inlineTop = inline.top+y;
                inlineHeight = inline.height;
                top = start.getBoundingClientRect().top+y;
                bottom = end.getBoundingClientRect().top+y;
                for (const tail of tails) {
                    if (tail.getClientRects().length) bottom = Math.min(bottom,tail.getBoundingClientRect().top+y);
                }
                positions = targets.map(t => t.getBoundingClientRect().top+y);
                dirty = false;
            }
            const offset = Math.min(h-1,Number(toc.dataset.scrollOffset) || 0);
            const reading = y+offset;
            const done = y+h >= bottom-1;
            // An expanded inline index can span multiple screens. Count only article text.
            const consumed = reading-top-Math.min(inlineHeight,Math.max(0,reading-inlineTop));
            const distance = Math.max(1,bottom-top-inlineHeight-h+offset);
            const value = done ? 100 : Math.max(0,Math.min(99,consumed*100/distance));
            const typing = (phone.matches || matchMedia('(pointer:coarse)').matches)
                && (document.activeElement?.isContentEditable || document.activeElement?.matches('input,textarea,select'));
            const consent = (privacy && !privacy.hidden && (!privacy.matches('dialog') || privacy.open)) || preferences?.open;
            const visible = (phone.matches ? settings.mobile : settings.desktop) && !typing && !consent && (settings.timing === 'now' || y+h > top);
            if (!visible && open) toggle(false,false);
            if (host.hidden === visible) host.hidden = !visible;
            let low = 0, high = positions.length;
            while (low < high) {
                const mid = (low+high) >> 1;
                if (positions[mid] <= reading+2) low = mid+1;
                else high = mid;
            }
            update(done && bottom-top > h ? positions.length-1 : Math.max(0,low-1), Math.round(value*10)/10);
        }
        function schedule() {
            if (!frame) frame = requestAnimationFrame(render);
        }
        function measure() { dirty = true; schedule(); }

        function theme() {
            host.dataset.palette = settings.theme === 'site' ? (siteDark() ? 'dark':'light') :
                settings.theme === 'system' ? (system.matches ? 'dark':'light') : settings.theme;
        }
        function configure() {
            settings = demo ? {} : JSON.parse(toc.dataset.wuIsland);
            if (demo) {
                for (const field of demo.closest('form').elements) {
                    const match = /^wu_toc\[(\w+)\]$/.exec(field.name);
                    if (!match) continue;
                    settings[match[1]] = field.type==='checkbox' ? field.checked : field.value;
                }
                index = -1;
                nav.querySelectorAll('.wu-toc-num').forEach(n => n.hidden = !settings.numbers);
                links.forEach(a => a.removeAttribute('aria-current'));
            } else {
                toc.hidden = settings.mode === 'island' && (phone.matches ? settings.mobile : settings.desktop);
            }
            for (const key of ['width','expanded','gap','height','radius']) host.style.setProperty('--wi-'+key, Number(settings[key])+'px');
            for (const key of ['ink','background','accent','z']) host.style.setProperty('--wi-'+key,settings[key]);
            host.dataset.position = settings.position;
            host.classList.toggle('has-shade', settings.overlay);
            host.classList.toggle('has-blur', settings.blur);
            host.classList.toggle('no-motion', !settings.motion);
            nav.dataset.motion = settings.motion ? 'on' : 'off';
            host.style.setProperty('--wi-ink',readableInk(settings.background,settings.ink));
            get('ring').toggleAttribute('hidden', !settings.ring);
            percent.hidden = !settings.percent;
            get('arrow').hidden = !settings.arrow;
            theme();
            measure();
        }
        configure();
        system.addEventListener('change',theme);
        if (demo) {
            demo.closest('form').addEventListener('input', e => e.target===slider ? schedule() : configure());
            return;
        }
        phone.addEventListener('change',configure);
        window.addEventListener('scroll',schedule,{passive:true});
        window.addEventListener('resize',measure);
        window.addEventListener('pageshow',measure);
        window.visualViewport?.addEventListener('resize',measure);
        document.addEventListener('load',measure,true);
        document.addEventListener('focusin',schedule);
        document.addEventListener('focusout',schedule);
        document.fonts?.ready.then(measure);
        if (window.ResizeObserver) {
            const observer = new ResizeObserver(measure);
            new Set([document.body,start.parentElement,toc,...targets]).forEach(el => observer.observe(el));
        }
        const consentObserver = new MutationObserver(schedule);
        for (const el of [privacy,preferences]) {
            if (el) consentObserver.observe(el,{attributes:true,attributeFilter:['hidden','open']});
        }
        const colors = new MutationObserver(theme);
        for (const el of [document.body, document.documentElement]) colors.observe(el,{attributes:true,attributeFilter:['class','data-theme','data-color-mode','style']});
    }

    function init() {
        const toc = document.querySelector('[data-wu-island]');
        if (toc) mount(toc);
        const demo = document.querySelector('.wu-toc-demo[data-wu-preview]');
        if (!demo || demo.children.length) return;
        const sample = document.createElement('nav');
        sample.className = 'wu-toc-container';
        sample.dataset.wuTocRoot = 'wu-toc-0';
        ['旅程概覽','交通與住宿','在地美食','周邊景點','行程建議','行前準備','常見問題'].forEach((title,i) => {
            const row = document.createElement('div');
            row.className = 'wu-toc-row';
            row.innerHTML = '<a class="wu-toc-link" href="#"><span class="wu-toc-num"></span><span class="wu-toc-text"></span></a>';
            row.querySelector('.wu-toc-num').textContent = i+1;
            row.querySelector('.wu-toc-text').textContent = title;
            sample.append(row);
        });
        mount(sample,demo);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init);
    else init();
})();
