(() => {
    'use strict';

    function init() {
        if (!window.IntersectionObserver || !window.requestAnimationFrame) return;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        if (reduced.matches) return;

        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                const number = entry.target;
                observer.unobserve(number);
                if (reduced.matches) continue;
                const finalText = number.textContent;
                const total = Number(finalText);
                if (!Number.isSafeInteger(total) || total <= 0) continue;

                const start = performance.now();
                const duration = Math.min(1200, 520 + 140 * Math.log10(total));
                function step(now) {
                    const fraction = Math.min(1, Math.max(0, (now - start) / duration));
                    if (fraction === 1 || reduced.matches) {
                        number.textContent = finalText;
                        return;
                    }
                    const text = String(Math.floor(total * (1 - (1 - fraction) ** 3)));
                    if (text !== number.textContent) number.textContent = text;
                    requestAnimationFrame(step);
                }
                step(start);
            }
        });
        document.querySelectorAll('.wu-views [data-wu-count]:not([data-wu-observed])').forEach(number => {
            number.dataset.wuObserved = '1';
            observer.observe(number);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
})();
