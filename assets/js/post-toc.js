document.querySelectorAll('.wu-toc-container').forEach(toc => {
    if (toc.dataset.tocReady) return;
    toc.dataset.tocReady = 'true';
    const toggles = [...toc.querySelectorAll('.wu-toc-toggle')];
    const actions = toc.querySelector('.wu-toc-actions');
    if (actions) actions.hidden = toggles.length === 0;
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
        const id = link.getAttribute('href').slice(1);
        const target = document.getElementById(id);
        if (!target) return;
        event.preventDefault();
        const offset = Math.max(0, Number(toc.dataset.scrollOffset) || 0);
        window.scrollTo({top: target.getBoundingClientRect().top + window.scrollY - offset,
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
        history.pushState(null, '', '#' + encodeURIComponent(id));
        // Keyboard users continue at the article heading, not inside the navigation.
        if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
        target.focus({preventScroll: true});
        toc.querySelectorAll('[aria-current]').forEach(a => a.removeAttribute('aria-current'));
        link.setAttribute('aria-current', 'location');
    });
});
