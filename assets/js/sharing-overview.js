(() => {
    const root = document.getElementById('wutm-sharing');
    if (!root) return;
    const rows = Array.from(root.querySelectorAll('tbody tr'));
    const status = root.querySelector('[role=status]');
    root.querySelector('input[type=search]').addEventListener('input', event => {
        const term = event.target.value.trim().toLowerCase();
        rows.forEach(row => { row.hidden = !row.textContent.toLowerCase().includes(term); });
        root.querySelector('[data-empty]').hidden = rows.some(row => !row.hidden);
    });
    root.addEventListener('click', async event => {
        const button = event.target.closest('button[data-key]');
        if (!button || root.hasAttribute('aria-busy')) return;
        const name = button.closest('tr').querySelector('strong').textContent;
        if (!confirm('確定要將「' + name + '」' + button.textContent + '？')) return;
        root.setAttribute('aria-busy','true');
        button.disabled = true;
        status.textContent = '正在儲存…';
        try {
            const response = await fetch(ajaxurl, {method:'POST',body:new URLSearchParams({
                action:'wutm_share_module', nonce:root.dataset.nonce,
                module:button.dataset.key, enabled:button.dataset.enable
            })});
            const result = await response.json();
            if (!result.success) throw new Error(result.data?.message || '儲存失敗，請重新整理後再試。');
            location.reload();
        } catch (error) {
            status.textContent = error.message;
            button.disabled = false;
            root.removeAttribute('aria-busy');
        }
    });
})();
