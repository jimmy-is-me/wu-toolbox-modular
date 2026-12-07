(() => {
    'use strict';
    const config = document.getElementById('wutm-mi-config');
    const dialog = document.getElementById('wutm-mi-dialog');
    if (!config || !dialog) return;

    const dialogEditor = dialog.querySelector('.wutm-mi-editor');
    const dialogMessage = dialog.querySelector('.wutm-mi-dialog-feedback');
    const history = dialog.querySelector('.wutm-mi-history');
    const historyItems = dialog.querySelector('.wutm-mi-history-items');
    const more = dialog.querySelector('.wutm-mi-more');
    let dialogOrder = '';
    let dialogVersion = 0;
    let trigger;

    async function request(order, operation, values = {}) {
        const body = new URLSearchParams({
            action: config.dataset.action,
            nonce: config.dataset.nonce,
            order_id: order,
            operation,
            ...values,
        });
        const result = await fetch(config.dataset.url, {
            method: 'POST',
            credentials: 'same-origin',
            body,
        });
        const payload = await result.json().catch(() => null);
        if (!result.ok || !payload?.success) {
            throw new Error(payload?.data?.message || '無法完成請求，請稍後再試。');
        }
        return payload.data;
    }

    function fill(editor, data) {
        for (const field of editor.querySelectorAll('[data-mi-field]')) {
            const key = field.dataset.miField;
            if (field.type === 'checkbox') {
                field.checked = false;
            } else {
                field.value = data.state[key] ?? '';
            }
        }
        editor.querySelector('[data-mi-summary="actor"]').textContent = data.actor;
        editor.querySelector('[data-mi-summary="date"]').textContent = data.changed;
        const warning = editor.querySelector('.wutm-mi-provider');
        warning.textContent = data.provider;
        warning.hidden = !data.provider;
        editor.querySelector('.wutm-mi-fields').disabled = Boolean(data.provider);
    }

    function updateRows(id, data) {
        for (const selector of [
            '[data-wutm-mi-row="' + id + '"]',
            '#post-' + id,
            '#order-' + id,
        ]) {
            const row = document.querySelector(selector);
            if (!row) continue;
            for (const output of row.querySelectorAll('[data-mi-value]')) {
                const field = output.dataset.miValue;
                if (field === 'status') {
                    output.textContent = data.label || '—';
                    output.dataset.miStatus = data.state.status;
                    continue;
                }
                output.textContent = data.state[field] || '—';
                if (field !== 'number') continue;
                let button = output.parentElement.querySelector('.wutm-mi-copy');
                if (data.state.number && !button) {
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'button button-small wutm-mi-copy';
                    button.textContent = '複製';
                    output.after(' ', button);
                }
                if (button) button.hidden = !data.state.number;
            }
        }
    }

    async function save(editor) {
        const button = editor.querySelector('.wutm-mi-save');
        const message = editor.querySelector('.wutm-mi-message');
        const id = editor.dataset.wutmMiOrder;
        const version = dialogVersion;
        if (button.disabled || editor.querySelector('.wutm-mi-fields').disabled) return;
        button.disabled = true;
        message.textContent = '儲存中…';
        message.classList.remove('wutm-mi-error');
        const fields = {};
        for (const field of editor.querySelectorAll('[data-mi-field]')) {
            fields[field.dataset.miField] = field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
        }
        try {
            const data = await request(id, 'save', fields);
            updateRows(id, data);
            if (editor !== dialogEditor || version === dialogVersion) {
                fill(editor, data);
                message.textContent = '發票資訊已儲存。';
            }
        } catch (error) {
            if (editor !== dialogEditor || version === dialogVersion) {
                message.classList.add('wutm-mi-error');
                message.textContent = error.message;
            }
        } finally {
            button.disabled = false;
        }
    }

    async function reload(editor) {
        const message = editor.querySelector('.wutm-mi-message');
        message.textContent = '讀取中…';
        message.classList.remove('wutm-mi-error');
        try {
            fill(editor, await request(editor.dataset.wutmMiOrder, 'read'));
            message.textContent = '已讀取最新發票資料。';
        } catch (error) {
            message.classList.add('wutm-mi-error');
            message.textContent = error.message;
        }
    }

    function historyText(state, label) {
        return [label, state.number, state.date, state.note && '備註 ' + state.note].filter(Boolean).join(' ／ ');
    }

    function appendHistory(entry) {
        const section = document.createElement('article');
        const title = document.createElement('h3');
        title.textContent = entry.after.changed + '　' + entry.after.actor;
        section.append(title);
        const lines = [
            '原紀錄　' + historyText(entry.before, entry.before_label),
            '新紀錄　' + historyText(entry.after.state, entry.after.label),
        ];
        if (entry.reason) lines.push((entry.override ? '共用發票原因　' : '異動原因　') + entry.reason);
        for (const text of lines) {
            const paragraph = document.createElement('p');
            paragraph.textContent = text;
            section.append(paragraph);
        }
        historyItems.append(section);
    }

    async function loadHistory(id, before, version) {
        more.disabled = true;
        dialogMessage.textContent = '讀取異動紀錄…';
        try {
            const data = await request(id, 'history', {before});
            if (version !== dialogVersion) return;
            data.entries.forEach(appendHistory);
            more.dataset.before = data.before;
            more.hidden = !data.before;
            dialogMessage.textContent = historyItems.children.length ? '' : '尚無異動紀錄。';
        } catch (error) {
            if (version === dialogVersion) dialogMessage.textContent = error.message;
        } finally {
            more.disabled = false;
        }
    }

    async function open(button) {
        const id = button.dataset.wutmMiId;
        const showHistory = button.dataset.wutmMiMode === 'history';
        trigger = button;
        dialogOrder = id;
        const version = ++dialogVersion;
        dialogEditor.hidden = true;
        history.hidden = !showHistory;
        historyItems.replaceChildren();
        more.hidden = true;
        dialog.querySelector('h2').textContent = showHistory ? '發票異動紀錄' : '快速編輯發票';
        dialogMessage.textContent = '讀取中…';
        if (!dialog.open) dialog.showModal();
        if (showHistory) {
            await loadHistory(id, 0, version);
            return;
        }
        try {
            const data = await request(id, 'read');
            if (version !== dialogVersion) return;
            dialogEditor.dataset.wutmMiOrder = id;
            fill(dialogEditor, data);
            dialogEditor.querySelector('.wutm-mi-message').textContent = '';
            dialogEditor.hidden = false;
            dialogMessage.textContent = '';
        } catch (error) {
            if (version === dialogVersion) dialogMessage.textContent = error.message;
        }
    }

    dialog.addEventListener('close', () => {
        dialogVersion++;
        trigger?.focus();
    });
    dialog.querySelector('.wutm-mi-close').addEventListener('click', () => dialog.close());
    more.addEventListener('click', () => loadHistory(dialogOrder, more.dataset.before, dialogVersion));

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.classList.contains('wutm-mi-open')) {
            open(button);
        } else if (button.classList.contains('wutm-mi-save')) {
            save(button.closest('.wutm-mi-editor'));
        } else if (button.classList.contains('wutm-mi-reload')) {
            reload(button.closest('.wutm-mi-editor'));
        } else if (button.classList.contains('wutm-mi-copy')) {
            const number = button.parentElement.querySelector('[data-mi-value="number"]').textContent;
            try {
                await navigator.clipboard.writeText(number);
                button.textContent = '已複製';
            } catch {
                const range = document.createRange();
                range.selectNodeContents(button.parentElement.querySelector('[data-mi-value="number"]'));
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                button.textContent = '已選取';
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('.wutm-mi-editor input:not([type="checkbox"])')) {
            event.preventDefault();
        }
    });
})();
