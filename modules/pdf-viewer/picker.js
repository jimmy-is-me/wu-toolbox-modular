(() => {
    const box = document.querySelector('#wutm-pdf-picker');
    if (!box) return;
    let id;
    const [title, height, download] = box.querySelectorAll('input');
    function update() {
        if (!id) return;
        const name = title.value.replace(/["[\]<>]/g, '');
        box.querySelector('textarea').value = '[wutm_pdf id="' + id + '" title="' + name +
            '" height="' + Math.max(320, Math.min(1200, Number(height.value))) + '" zoom="' +
            box.querySelector('select').value + '" download="' + Number(download.checked) + '"]';
    }
    box.addEventListener('input', update);
    box.querySelector('textarea').onclick = e => e.target.select();
    box.querySelector('button').onclick = () => {
        const frame = wp.media({ title:'選取 PDF', library:{type:'application/pdf'}, multiple:false });
        frame.on('select', () => {
            const doc = frame.state().get('selection').first().toJSON();
            id = doc.id;
            box.querySelector('span').textContent = doc.filename;
            update();
        });
        frame.open();
    };
})();
