(function (wp, config) {
    'use strict';
    const { createElement: el, useState } = wp.element;
    const { InspectorControls, useBlockProps } = wp.blockEditor;
    const { PanelBody, SelectControl, TextControl, ToggleControl, RangeControl, Button, Notice } = wp.components;
    const Preview = wp.serverSideRender.ServerSideRender || wp.serverSideRender;

    function Edit({ attributes: a, setAttributes }) {
        const [preview, setPreview] = useState(null);
        const mode = a.sourceMode || (a.mapId ? 'managed' : 'direct');
        const direct = mode === 'direct';
        function update(key, value) {
            setPreview(null);
            setAttributes({ [key]: value });
        }
        const field = (key, label, help) => el(TextControl, {
            label, help, value: a[key] ?? '', onChange: v => update(key, v)
        });
        const toggle = (key, label) => el(ToggleControl, {
            label, checked: a[key], onChange: v => update(key, v)
        });
        const range = (key, label, min, max) => el(RangeControl, {
            label, min, max, value: a[key], onChange: v => update(key, v)
        });
        const ready = direct ? Boolean(a.address?.trim() || a.placeName?.trim() || a.embedUrl?.trim() ||
            (String(a.latitude ?? '').trim() && String(a.longitude ?? '').trim())) : !!a.mapId;

        return el('div', useBlockProps({ style: { padding: 20, border: '1px solid #dcdcde', borderRadius: 12 } }),
            direct && el(InspectorControls, null,
                el(PanelBody, { title: '定位與資訊' },
                    field('placeName', '地點名稱'),
                    field('latitude', '緯度（−90 到 90）'),
                    field('longitude', '經度（−180 到 180）'),
                    field('embedUrl', '完整 Google Maps 網址', '定位優先順序為網址、座標、地址、地點名稱。嵌入網址若無可辨識的地點，請另填導航地址。'),
                    toggle('showInfo', '顯示下方資訊'),
                    a.showInfo && field('title', '地圖標題'),
                    a.showInfo && field('displayAddress', '自訂顯示地址'),
                    a.showInfo && field('description', '地點補充說明'),
                    toggle('showDirections', '顯示導航按鈕'),
                    a.showDirections && field('directionsLabel', '導航按鈕文字')),
                el(PanelBody, { title: '版面與載入', initialOpen: false },
                    range('height', '桌面高度（px）', 150, 2000),
                    range('mobileHeight', '手機高度（px）', 150, 1500),
                    field('maxWidth', '最大寬度', '例如 960px 或 100%'),
                    el(SelectControl, { label: '對齊', value: a.align || 'center',
                        options: [{label:'靠左',value:'left'},{label:'置中',value:'center'},{label:'靠右',value:'right'}],
                        onChange: v => update('align', v) }),
                    range('borderRadius', '圓角（px）', 0, 100),
                    toggle('lazyLoad', '延遲載入'))),
            el('strong', null, 'WUMETAX 地圖'),
            el(SelectControl, { label: '地圖來源', value: mode, options: [
                { label: '直接輸入地點', value: 'direct' }, { label: '選擇已建立的地圖', value: 'managed' }
            ], onChange: v => update('sourceMode', v) }),
            direct ? field('address', '景點名稱、地址、經緯度或 Google Maps 完整網址',
                '例如 銀山溫泉 或 38.2602,140.8823。請預覽確認定位，短網址請改貼完整連結。') :
                el(SelectControl, { label: '選擇地點', value: a.mapId, options: [
                    { label: '請選擇已發佈的地圖', value: 0 }, ...config.options
                ], onChange: v => update('mapId', Number(v)) }),
            direct && el('p', null, [a.title, a.placeName, a.height + 'px / 手機 ' + a.mobileHeight + 'px'].filter(Boolean).join(' · ')),
            el(Button, { variant: 'secondary', disabled: !ready, onClick: () => setPreview(preview ? null : {...a}) },
                preview ? '關閉預覽' : '預覽地圖'),
            preview && el(Preview, { block: 'wumetax/map', attributes: preview, httpMethod: 'POST',
                EmptyResponsePlaceholder: () => el(Notice, {status:'warning',isDismissible:false}, '無法顯示地圖，請確認地點、座標範圍或 Google Maps 完整網址。') })
        );
    }

    wp.blocks.registerBlockType('wumetax/map', {
        apiVersion: 2, title: 'WUMETAX 地圖', description: '直接輸入地點或選用地圖管理中的 Google Maps。',
        icon: 'location-alt', category: 'widgets', keywords: ['map','google','地圖'],
        attributes: config.attributes, edit: Edit, save: () => null
    });
})(window.wp, window.wutmMapEditor);
