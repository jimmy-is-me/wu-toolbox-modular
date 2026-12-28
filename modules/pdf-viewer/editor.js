(({ blocks, element, components, blockEditor, data }) => {
    const h = element.createElement;
    const { Button, TextControl, RangeControl, SelectControl, ToggleControl } = components;
    const { MediaUpload, MediaUploadCheck, useBlockProps } = blockEditor;
    blocks.registerBlockType('wumetax/pdf', {
        apiVersion:3, title:'PDF 檢視器', category:'media', icon:'media-document',
        attributes: wutmPdfAttributes, supports:{html:false},
        edit({attributes:a, setAttributes:set}) {
            const doc = data.useSelect(select => a.id ? select('core').getMedia(a.id) : null, [a.id]);
            return h('div', useBlockProps({style:{padding:20,border:'1px solid #dfe2e7',borderRadius:10}}),
                h('strong', null, a.title || doc?.title?.raw || doc?.title?.rendered || 'PDF 檢視器'),
                h('p', null, a.id ? '附件 #' + a.id + (doc === null ? ' · 請確認附件仍可用' : '') : '請選擇可公開展示的文件。'),
                h(MediaUploadCheck, null, h(MediaUpload, {
                    allowedTypes:['application/pdf'], value:a.id, onSelect:file => set({id:file.id}),
                    render:({open}) => h(Button,{variant:'primary',onClick:open},a.id?'更換 PDF':'選取 PDF')
                })),
                h(TextControl,{label:'顯示標題',value:a.title,onChange:title=>set({title})}),
                h(RangeControl,{label:'閱讀區高度（像素）',min:320,max:1200,value:a.height,onChange:height=>set({height})}),
                h(SelectControl,{label:'初始縮放',value:a.zoom,onChange:zoom=>set({zoom}),options:[
                    {label:'符合寬度',value:'width'},{label:'整頁',value:'page'},{label:'100%',value:'actual'}]}),
                h(ToggleControl,{label:'顯示下載按鈕',checked:a.download,onChange:download=>set({download}),
                    help:'隱藏按鈕仍可另開公開檔案。草稿或受保護文章的附件不會公開顯示。'}));
        },
        save:()=>null
    });
})(wp);
