(() => {
    const roots = document.querySelectorAll('[data-wutm-offers]');
    if (!roots.length || !window.wp?.data) return;

    const element = (tag, text, className) => {
        const node = document.createElement(tag);
        node.textContent = text || '';
        if (className) node.className = className;
        return node;
    };

    roots.forEach(root => {
        const content = root.querySelector('[data-wutm-offer-content]');
        const result = root.querySelector('[role="status"]');
        let previous = '';
        let busy = false;

        const apply = async (code, button) => {
            if (busy) return;
            busy = true;
            button.setAttribute('aria-disabled', 'true');
            result.textContent = '正在套用折價券…';
            result.classList.remove('is-error');
            try {
                await wp.data.dispatch('wc/store/cart').applyCoupon(code);
                const applied = wp.data.select('wc/store/cart').getCartData().coupons || [];
                if (!applied.some(coupon => coupon.code.toLowerCase() === code.toLowerCase())) {
                    throw new Error('購物車未套用此折價券，請確認活動條件。');
                }
                result.textContent = '已套用折價券「' + code + '」。';
            } catch (error) {
                result.classList.add('is-error');
                result.textContent = error?.message || '套用失敗，請稍後再試。';
            } finally {
                result.tabIndex = -1;
                if (document.activeElement === button || document.activeElement === document.body) result.focus();
                busy = false;
                button.removeAttribute('aria-disabled');
                render();
            }
        };

        const render = () => {
            if (busy) return;
            const cart = wp.data.select('wc/store/cart')?.getCartData();
            const panels = cart?.extensions?.['wutm-offers']?.[root.dataset.wutmOffers] || [];
            const serialized = JSON.stringify(panels);
            if (previous === serialized) return;
            previous = serialized;
            const fragment = document.createDocumentFragment();
            panels.forEach(panel => {
                const section = element('section', '', 'wutm-offer-surface');
                section.append(element('h3', panel.title), element('p', panel.text, 'wutm-offer-muted'));
                if (panel.url && panel.action) {
                    const link = element('a', panel.action, 'wutm-offer-button');
                    link.href = panel.url;
                    section.append(link);
                }
                if (panel.coupons?.length) {
                    const grid = element('div', '', 'wutm-coupon-grid');
                    panel.coupons.forEach(coupon => {
                        const card = element('article', '', 'wutm-coupon-card');
                        card.append(element('strong', coupon.code), element('p', coupon.benefit), element('p', coupon.details, 'wutm-offer-muted'));
                        if (coupon.applied) {
                            card.append(element('span', '已套用', 'wutm-offer-pill'));
                        } else {
                            const button = element('button', '套用折價券', 'wutm-offer-button');
                            button.type = 'button';
                            button.setAttribute('aria-label', '套用折價券 ' + coupon.code);
                            button.addEventListener('click', () => apply(coupon.code, button));
                            card.append(button);
                        }
                        grid.append(card);
                    });
                    section.append(grid);
                }
                fragment.append(section);
            });
            content.replaceChildren(fragment);
        };

        wp.data.subscribe(render, 'wc/store/cart');
        render();
    });
})();
