(() => {
    function setup(toc, onSelect) {
        if (toc.dataset.tocReady) return;
        toc.dataset.tocReady = 'true';
        const toggles = [...toc.querySelectorAll('.wu-toc-toggle')];
        const actions = toc.querySelector('.wu-toc-actions');
        if (actions) actions.hidden = !toggles.length;
        toggles.forEach(button => { button.hidden = false; });
        function expand(button, open) {
            const children = document.getElementById(button.getAttribute('aria-controls'));
            if (!children) return;
            button.setAttribute('aria-expanded', String(open));
            children.classList.toggle('is-collapsed', !open);
            children.inert = !open;
        }
        toc.addEventListener('click', event => {
            const toggle = event.target.closest('.wu-toc-toggle');
            if (toggle) expand(toggle, toggle.getAttribute('aria-expanded') !== 'true');
            const action = event.target.closest('[data-toc-action]');
            if (action) toggles.forEach(button => expand(button, action.dataset.tocAction === 'expand'));
            const link = event.target.closest('.wu-toc-link');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button) return;
            let target;
            try { target = document.getElementById(decodeURIComponent(link.hash.slice(1))); }
            catch { return; }
            if (!target) return;
            event.preventDefault();
            if (onSelect) onSelect(link);
            const offset = Math.max(0, Number(toc.dataset.scrollOffset) || 0);
            window.scrollTo({top: target.getBoundingClientRect().top + window.scrollY - offset,
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches || toc.dataset.motion === 'off' ? 'instant' : 'smooth'});
            if (location.hash !== link.hash) history.pushState(null, '', link.hash);
            if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
            target.focus({preventScroll: true});
            if (!toc.dataset.wuIsland && !onSelect) {
                toc.querySelectorAll('[aria-current]').forEach(a => a.removeAttribute('aria-current'));
                link.setAttribute('aria-current', 'location');
            }
        });
        return expand;
    }
    window.wuTocSetup = setup;
    const init = () => document.querySelectorAll('.wu-toc-container[data-wu-toc-root]').forEach(toc => setup(toc));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
