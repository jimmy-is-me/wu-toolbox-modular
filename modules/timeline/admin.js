(() => {
    const form = document.querySelector('#wutm-timeline-form');
    if (!form) return;
    const items = form.querySelector('[data-items]');
    let index = items.children.length;
    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const row = button.closest('[data-item]');
        if (button.matches('[data-add]')) {
            if (items.children.length >= 100) return;
            const fragment = form.querySelector('template').content.cloneNode(true);
            for (const field of fragment.querySelectorAll('[name]')) field.name = field.name.replace('__INDEX__', index);
            index++;
            items.append(fragment);
            items.lastElementChild.querySelector('input').focus();
        } else if (row && button.matches('[data-remove]')) {
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next ? next.querySelector('input') : form.querySelector('[data-add]')).focus();
        } else if (row && button.dataset.move === 'up' && row.previousElementSibling) {
            items.insertBefore(row, row.previousElementSibling);
            button.focus();
        } else if (row && button.dataset.move === 'down' && row.nextElementSibling) {
            items.insertBefore(row.nextElementSibling, row);
            button.focus();
        }
    });
    form.addEventListener('submit', event => {
        if (event.submitter?.name === 'delete_group' && !window.confirm('確定刪除整組時間軸？已嵌入的短代碼將停止顯示。')) event.preventDefault();
    });
    document.querySelector('[data-copy]')?.addEventListener('click', async () => {
        const field = document.querySelector('#wutm-timeline-shortcode');
        const status = document.querySelector('[data-copy-status]');
        try {
            await navigator.clipboard.writeText(field.value);
            status.textContent = '已複製短代碼';
        } catch {
            field.focus();
            field.select();
            status.textContent = '短代碼已選取，可手動複製。';
        }
    });
})();
