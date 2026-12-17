(() => {
    'use strict';
    window.wutmAdsConsent = false;
    function publishAds(next) {
        const granted = next?.chosen === true && next.marketing === true;
        window.wutmAdsConsent = granted;
        window.dispatchEvent(new CustomEvent('wutm:ads-consent', {detail:{granted}}));
    }
    const config = window.wutmAtmPrivacy;
    const banner = document.getElementById('wutm-atm-privacy');
    const dialog = document.getElementById('wutm-atm-privacy-dialog');
    if (!config || !banner || !dialog) return publishAds(null);

    const meta = window.wutmAtmPixel;
    const analytics = dialog.querySelector('[name="analytics"]');
    const marketing = dialog.querySelector('[name="marketing"]');
    const buttons = document.querySelectorAll('[data-wutm-privacy-choice]');
    const reminders = [banner, dialog].map(el => el.querySelector('.wutm-atm-privacy-status'));
    const launcher = document.querySelector('.wutm-atm-privacy-launcher');
    const linkOnly = launcher.hasAttribute('data-wutm-privacy-link-only');
    const preferencesHash = '#wu-cookie-preferences';
    const compact = banner.hasAttribute('data-wutm-privacy-compact');
    const defaultNotice = dialog.querySelector('[data-wutm-privacy-default]');
    const modalBanner = banner.tagName === 'DIALOG';
    const denied = {analytics:false, marketing:false, tags:{}};
    let state = null;
    let effective = denied;
    let busy = false;
    let stateRequest;
    let edited = false;
    let applying = 0;
    let pendingVisit = false;
    let visitLevel = 0;
    let matchSent = false;
    let cartPending = false;
    let fetchingCart = false;
    let expiryTimer;
    let opener;
    let bannerDismissed = false;
    const visit = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('wutm-atm-privacy:' + config.url) : null;
    const configured = new Set();
    const containers = new Map();
    let googleLoaded = false;
    let ga4Id = '';
    // Basic Consent Mode. Defaults are queued locally before any external tag can load.
    window.dataLayer = window.dataLayer || [];
    const gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag = gtag;
    const googleConsent = (analysis, ads, explicit = false) => ({
        analytics_storage:analysis ? 'granted' : 'denied',
        ad_storage:ads ? 'granted' : 'denied',
        ad_user_data:ads && explicit ? 'granted' : 'denied',
        ad_personalization:ads && explicit ? 'granted' : 'denied'
    });
    gtag('consent', 'default', googleConsent(false, false));

    function script(url, onError) {
        const tag = document.createElement('script');
        tag.async = true;
        if (onError) tag.addEventListener('error', () => {
            tag.remove();
            onError();
        }, {once:true});
        tag.src = url;
        document.head.append(tag);
    }

    function tagsFor(preference) {
        return preference && preference.tags || {};
    }

    function configureTags(next) {
        const tags = tagsFor(next);
        const ga = /^G-[A-Z0-9]+$/.test(tags.ga4 || '') ? tags.ga4 : '';
        const ads = /^AW-\d+(?:\/[A-Za-z0-9_-]+)?$/.test(tags.ads || '') ? tags.ads.split('/')[0] : '';
        const gtm = /^GTM-[A-Z0-9]+$/.test(tags.gtm || '') ? tags.gtm : '';
        if (ga4Id) window['ga-disable-' + ga4Id] = ga4Id !== ga;
        if (ga) {
            ga4Id = ga;
            window['ga-disable-' + ga] = false;
        }
        const consent = googleConsent(next.analytics, next.marketing, !!next.chosen);
        gtag('consent', 'update', consent);
        if ((ga || ads) && !googleLoaded) {
            googleLoaded = true;
            gtag('js', new Date());
            script('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga || ads));
        }
        if (ga && !configured.has(ga)) {
            configured.add(ga);
            gtag('config', ga, {allow_google_signals:false, allow_ad_personalization_signals:false});
        }
        if (ads && !configured.has(ads)) {
            configured.add(ads);
            gtag('config', ads);
        }
        window.wutmAtmConsent = Object.freeze({necessary:true, analytics:next.analytics, marketing:next.marketing});
        window.dataLayer.push({event:'wutm_atm_consent_changed', wutm_atm_consent:consent});
        if (gtm && !containers.get(gtm)) {
            // Retrying a failed download reuses the existing GTM bootstrap event.
            if (!containers.has(gtm)) window.dataLayer.push({'gtm.start':Date.now(), event:'gtm.js'});
            containers.set(gtm, true);
            script('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(gtm), () => containers.set(gtm, false));
        }
        if (meta) meta.setPixel(tags.pixel || '');
        document.dispatchEvent(new CustomEvent('wutm-atm-consent', {detail:{
            ...window.wutmAtmConsent, granted:!!next.chosen && next.marketing
        }}));
    }

    async function call(op, data = {}, csrf = '') {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);
        try {
            const response = await fetch(config.url, {
                method:'POST', credentials:'same-origin', cache:'no-store', signal:controller.signal,
                headers:{'Content-Type':'application/json', 'X-WUTM-Consent':'1'},
                body:JSON.stringify({op, csrf, ...data})
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error('Privacy request failed');
            return result.data;
        } finally {
            clearTimeout(timeout);
        }
    }

    function readState() {
        if (!stateRequest) stateRequest = call('state').finally(() => { stateRequest = null; });
        return stateRequest;
    }

    function hasBrowserId() {
        return document.cookie.split(';').some(cookie => /^_fbp=fb\.\d+\.\d{10,16}\.\d{1,30}$/.test(cookie.trim()));
    }

    async function waitForBrowserId(version) {
        // Pixel can set the cookie only after handling its first event. Never set or transmit it here.
        const deadline = Date.now() + 1500;
        while (version === applying && effective.chosen && effective.marketing && !matchSent) {
            if (hasBrowserId()) {
                matchSent = true;
                try { await call('visit_match', {page:config.page, visit}, state.csrf); }
                catch (_) { /* Keep the original diagnosis when matching is unavailable. */ }
                return;
            }
            if (Date.now() >= deadline) return;
            await new Promise(resolve => setTimeout(resolve, 80));
        }
    }

    async function trackVisit() {
        const tags = tagsFor(effective);
        const level = effective.chosen ? 2 : 1;
        if (visitLevel >= level || pendingVisit || !effective.marketing) return;
        if (tags.legacy && tags.pixel && meta) {
            visitLevel = level;
            meta.send({id:'legacy-' + visit, name:'PageView', data:{}});
        }
        if (!tags.visit) return;
        const version = applying;
        const shouldMatch = !!(effective.chosen && tags.match && meta && !hasBrowserId());
        pendingVisit = true;
        try {
            const items = await call('visit', {page:config.page, visit}, state.csrf);
            if (version === applying && effective.marketing) {
                visitLevel = level;
                if (meta) items.forEach(meta.send);
                if (shouldMatch && items.length) waitForBrowserId(version);
            }
        } catch (_) {
            // Event collection must not affect page and checkout behavior.
        } finally {
            pendingVisit = false;
            if (version !== applying && effective.marketing) trackVisit();
        }
    }

    async function trackCart() {
        if (!tagsFor(effective).cart || !effective.marketing) return;
        if (fetchingCart) { cartPending = true; return; }
        const version = applying;
        fetchingCart = true;
        try {
            const items = await call('cart', {}, state.csrf);
            if (meta && version === applying && effective.marketing) items.forEach(meta.send);
        } catch (_) {
            // An analytics error never blocks a cart operation.
        } finally {
            fetchingCart = false;
            if (cartPending) { cartPending = false; trackCart(); }
        }
    }

    function message(text) {
        reminders.forEach(el => { el.textContent = text; el.hidden = !text; });
    }

    function apply(next) {
        applying++;
        effective = next;
        configureTags(next);
    }

    function setBanner(visible) {
        visible = visible && !compact && !bannerDismissed;
        banner.hidden = !visible;
        launcher.hidden = linkOnly || visible;
        if (!modalBanner) return;
        if (visible && !banner.open) {
            if (typeof banner.showModal === 'function') banner.showModal();
            else banner.setAttribute('open', '');
        } else if (!visible && banner.open) {
            if (typeof banner.close === 'function') banner.close();
            else banner.removeAttribute('open');
        }
    }

    function display(next) {
        state = next;
        defaultNotice.hidden = !next.defaults;
        setBanner(!next.chosen && !(modalBanner && dialog.open));
        if (!dialog.open || !edited) {
            analytics.checked = next.analytics;
            marketing.checked = next.marketing;
        }
        message('');
        publishAds(next);
        apply(next);
        trackVisit();
        clearTimeout(expiryTimer);
        if (next.expires > 0) {
            const ms = next.expires * 1000 - Date.now();
            expiryTimer = setTimeout(() => refresh(true), Math.max(1000, Math.min(ms + 100, 2147483647)));
        }
    }

    async function refresh(pause = false) {
        if (busy || stateRequest) return;
        if (pause) {
            state = null;
            publishAds(null);
            apply(denied);
        }
        try {
            const next = await readState();
            if (!busy) display(next);
        } catch (_) {
            if (busy) return;
            state = null;
            publishAds(null);
            apply(denied);
            defaultNotice.hidden = true;
            setBanner(!(modalBanner && dialog.open));
            message('暫時無法確認 Cookie 偏好。非必要追蹤已暫停，請稍後再試。');
        }
    }

    async function save(choice) {
        if (busy) return;
        const next = {
            analytics:choice === 'accept' || (choice === 'custom' && analytics.checked),
            marketing:choice === 'accept' || (choice === 'custom' && marketing.checked)
        };
        busy = true;
        buttons.forEach(button => { button.disabled = true; });
        [banner, dialog].forEach(el => el.setAttribute('aria-busy', 'true'));
        message('');
        if (!next.marketing) window.wutmAdsConsent = false;
        // Local tracking stops immediately. A new grant waits for the server to save it.
        if ((effective.analytics && !next.analytics) || (effective.marketing && !next.marketing)) apply(denied);
        try {
            if (!state) state = await readState();
            display(await call('save', next, state.csrf));
            if (dialog.open) dialog.close();
            if (channel) channel.postMessage('changed');
        } catch (_) {
            state = null;
            publishAds(null);
            message('偏好尚未儲存。請再試一次。');
        } finally {
            busy = false;
            [banner, dialog].forEach(el => el.removeAttribute('aria-busy'));
            buttons.forEach(button => { button.disabled = false; });
        }
    }

    function openPreferences(trigger) {
        opener = trigger;
        edited = false;
        analytics.checked = !!(state && state.analytics);
        marketing.checked = !!(state && state.marketing);
        if (!dialog.open) {
            if (modalBanner) setBanner(false);
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        }
    }

    // Delegation also supports links inserted later by a menu/page builder.
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (link && !event.defaultPrevented && event.button === 0 &&
            !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey &&
            !link.hasAttribute('download') && (!link.target || link.target === '_self')) {
            const target = new URL(link.href, document.baseURI);
            if (target.origin === location.origin && target.pathname === location.pathname &&
                target.search === location.search && target.hash === preferencesHash) {
                event.preventDefault();
                openPreferences(link);
                return;
            }
        }
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-wutm-privacy-open')) {
            openPreferences(button);
        } else if (button.hasAttribute('data-wutm-privacy-close')) {
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        } else if (button.dataset.wutmPrivacyChoice) save(button.dataset.wutmPrivacyChoice);
    });
    dialog.addEventListener('change', () => { edited = true; });
    banner.addEventListener('cancel', event => {
        event.preventDefault();
        bannerDismissed = true;
        setBanner(false);
        if (!launcher.hidden) launcher.focus();
    });
    dialog.addEventListener('close', () => {
        if (modalBanner && !state?.chosen && !bannerDismissed) setBanner(true);
        if (opener && opener.getClientRects().length) opener.focus();
        else if (!launcher.hidden) launcher.focus();
    });
    window.addEventListener('hashchange', () => {
        if (location.hash === preferencesHash) openPreferences(null);
    });
    if (channel) channel.addEventListener('message', () => refresh(true));
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(true); });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && state?.expires * 1000 <= Date.now()) refresh(true);
    });
    if (window.jQuery) window.jQuery(document.body).on('added_to_cart', trackCart);
    document.body.addEventListener('wc-blocks_added_to_cart', trackCart);
    launcher.hidden = linkOnly;
    if (location.hash === preferencesHash) openPreferences(null);
    refresh();
})();
