(() => {
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const mobile = matchMedia('(max-width: 760px)');
    const sections = [...document.querySelectorAll('.wutm-timeline')].filter(section => !section.dataset.ready);
    const reset = [];
    const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.dispatchEvent(new Event('wutm-timeline-visible'));
            observer.unobserve(entry.target);
        }
    }, { threshold: 0 }) : null;

    for (const section of sections) {
        section.dataset.ready = '1';
        const rail = section.querySelector('ol');
        const items = [...rail.children];
        const ticks = section.querySelector('.wutm-timeline-ticks');
        const buttons = ticks ? [...ticks.querySelectorAll('button')] : [];
        const progress = section.querySelector('progress');
        const style = section.dataset.style;
        let revealed = 0;
        let active = 0;
        let seen = false;
        let frame = 0;
        let crest = 0;
        const scales = buttons.map(() => 1);

        function updateRail() {
            const horizontal = style === 'roadmap' && !mobile.matches;
            const length = index => {
                const item = items[index];
                return horizontal ? item.offsetLeft + item.offsetWidth / 2 : item.offsetTop + 15;
            };
            const start = length(0);
            const end = length(items.length - 1);
            const target = style === 'roadmap' ? Number(section.dataset.current) : revealed - 1;
            rail.style.setProperty('--start', start + 'px');
            rail.style.setProperty('--length', Math.max(0, end - start) + 'px');
            rail.style.setProperty('--fill', target >= 0 && seen ? Math.max(0, length(target) - start) + 'px' : '0px');
        }

        function select(index) {
            active = index;
            progress.value = index + 1;
            buttons.forEach((button, i) => {
                button.setAttribute('aria-pressed', String(i === index));
                items[i].hidden = i !== index;
            });
        }

        function animateTicks() {
            frame = 0;
            let moving = false;
            buttons.forEach((button, index) => {
                const distance = (index - crest) / 1.4;
                const target = crest < 0 ? 1 : 1 + 1.1 * Math.exp(-distance * distance / 2);
                scales[index] += (target - scales[index]) * .23;
                if (Math.abs(target - scales[index]) > .01) moving = true;
                else scales[index] = target;
                button.style.setProperty('--tick-scale', scales[index]);
            });
            if (moving) frame = requestAnimationFrame(animateTicks);
        }

        function magnify(index) {
            crest = index;
            if (!frame) frame = requestAnimationFrame(animateTicks);
        }

        if (style === 'ticks') {
            buttons.forEach((button, index) => {
                button.addEventListener('click', () => select(index));
                button.addEventListener('pointerenter', event => {
                    if (event.pointerType !== 'mouse' || motion.matches) return;
                    select(index);
                    magnify(index);
                });
                button.addEventListener('keydown', event => {
                    const directions = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 };
                    if (!(event.key in directions) && event.key !== 'Home' && event.key !== 'End') return;
                    event.preventDefault();
                    const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : Math.min(buttons.length - 1, Math.max(0, index + directions[event.key]));
                    select(next);
                    buttons[next].focus();
                });
            });
            ticks.addEventListener('pointerleave', () => { if (!motion.matches) magnify(-1); });
        } else {
            if ('ResizeObserver' in window) new ResizeObserver(updateRail).observe(rail);
            mobile.addEventListener('change', updateRail);
            if (style === 'vertical') {
                items.forEach((item, index) => {
                    item.addEventListener('wutm-timeline-visible', () => {
                        revealed = Math.max(revealed, index + 1);
                        items.slice(0, revealed).forEach(visible => visible.classList.add('is-revealed'));
                        seen = true;
                        updateRail();
                    });
                });
            } else {
                section.addEventListener('wutm-timeline-visible', () => { seen = true; updateRail(); });
            }
        }

        reset.push(() => {
            section.classList.toggle('is-enhanced', !motion.matches);
            if (ticks) ticks.hidden = progress.hidden = motion.matches;
            if (motion.matches) {
                if (frame) cancelAnimationFrame(frame);
                frame = 0;
                items.forEach(item => { item.hidden = false; });
                return;
            }
            if (style === 'ticks') select(active);
            else if (observer) {
                if (style === 'vertical') items.slice(revealed).forEach(item => observer.observe(item));
                else if (!seen) observer.observe(section);
            } else {
                seen = true;
                revealed = items.length;
                items.forEach(item => item.classList.add('is-revealed'));
            }
            if (style !== 'ticks') updateRail();
        });
    }
    reset.forEach(apply => apply());
    motion.addEventListener('change', () => reset.forEach(apply => apply()));
})();
