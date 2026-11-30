/* Native details provide keyboard and no-script fallback. Each block owns its mode. */
document.querySelectorAll('.sac-faq-block').forEach(block => {
    const items = [...block.querySelectorAll('.sac-faq-item')];
    const modes = block.querySelector('.sac-faq-modes');
    if (!modes || block.dataset.faqReady) return;
    block.dataset.faqReady = 'true';
    modes.hidden = false;
    let single = false;
    modes.addEventListener('click', event => {
        const button = event.target.closest('[data-faq-mode]');
        if (!button) return;
        single = button.dataset.faqMode === 'single';
        modes.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
        if (single) {
            let kept = false;
            items.forEach(item => { if (item.open) { item.open = !kept; kept = true; } });
        }
    });
    items.forEach(item => {
        // Close peers before the native toggle to avoid queued toggle-event races.
        item.querySelector('summary').addEventListener('click', () => {
            if (single && !item.open) items.forEach(peer => { if (peer !== item) peer.open = false; });
        });
    });
});
