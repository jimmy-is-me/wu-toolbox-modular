(()=>{
    'use strict';
    const root=document.getElementById('wutm-pfs');
    if(!root)return;
    const find=q=>root.querySelector(q);
    const preview=find('#pfs-preview');
    if(preview){
        const form=find('form');
        const render=()=>{
            const data=new FormData(form);
            preview.textContent=data.get('label');
            Object.assign(preview.style,{backgroundColor:data.get('bg'),color:data.get('fg'),borderRadius:Number(data.get('radius'))+'px'});
        };
        form.addEventListener('input',render);
        find('#pfs-reset').onclick=()=>{
            for(const key of ['label','fg','bg','radius','free','mixed'])form.elements.namedItem(key).value=wutmPfs.defaults[key];
            render();
        };
        render();
    }
    const q=find('#pfs-q');
    if(!q)return;
    const scope=find('#pfs-scope'),type=find('#pfs-type'),body=find('tbody'),status=find('#pfs-result'),all=find('#pfs-all');
    let page=1,sequence=0,timer,saving=false;
    const el=(tag,text)=>{
        const node=document.createElement(tag);
        if(text!==undefined)node.textContent=text||'—';
        return node;
    };
    async function send(fields){
        const response=await fetch(ajaxurl,{method:'POST',body:new URLSearchParams({action:'wutm_pfs',nonce:wutmPfs.nonce,...fields})});
        const result=await response.json();
        if(!result.success)throw new Error(typeof result.data==='string'?result.data:'無法讀取，請重新整理。');
        return result.data;
    }
    function row(p){
        const tr=el('tr'),pick=el('input'),image=el('img'),name=el('a'),action=el('td');
        pick.type='checkbox';pick.value=p.id;pick.setAttribute('aria-label','選取 '+p.name);
        image.src=p.image;image.alt='';image.width=image.height=40;
        name.href=p.url;name.textContent=p.name;
        const first=el('td'),item=el('td');
        first.append(pick);item.append(image,name,el('small','#'+p.id+(p.sku?' · '+p.sku:'')));
        const edit=el('a','編輯商品');edit.href=p.url;action.append(edit);
        for(const key of [p.enabled?'no':'yes',...(p.override?['inherit']:[])]){
            const button=el('button',{yes:'加入免運',no:'取消免運',inherit:'恢復繼承'}[key]);
            button.className='button-link';button.onclick=()=>save(key,[p.id]);action.append(button);
        }
        tr.append(first,item,...[p.variation,p.category,p.price,p.stock,p.state].map(t=>el('td',t)),action);
        return tr;
    }
    async function load(note=''){
        const current=++sequence;
        body.replaceChildren();all.checked=false;status.textContent='正在讀取商品…';
        try{
            const result=await send({op:'list',page,q:q.value,scope:scope.value,type:type.value});
            if(sequence!==current)return;
            if(!result.rows.length && page>1){page--;return load(note);}
            find('#pfs-count').textContent=result.count+' 筆';
            body.replaceChildren(...result.rows.map(row));
            find('#pfs-page').textContent='第 '+page+' 頁';
            find('#pfs-prev').disabled=page<=1;find('#pfs-next').disabled=!result.more;
            status.textContent=note+(result.rows.length?'':' 目前沒有符合條件的商品。');
        }catch(e){if(sequence===current)status.textContent=e.message;}
    }
    async function save(op,ids){
        if(saving)return;
        if(!ids.length){status.textContent='請先勾選商品或規格。';return;}
        if(op==='no'&&!confirm('取消所選項目的免運資格？商品本身會保留，所選規格將不適用免運。'))return;
        saving=true;root.inert=true;clearTimeout(timer);
        try{
            const count=await send({op,ids:ids.join(',')});
            await load('已更新 '+count+' 筆設定。');
        }catch(e){status.textContent=e.message;}
        finally{saving=false;root.inert=false;}
    }
    root.querySelectorAll('[data-do]').forEach(btn=>btn.onclick=()=>save(btn.dataset.do,Array.from(body.querySelectorAll(':checked'),n=>n.value)));
    all.onchange=()=>body.querySelectorAll('input').forEach(n=>n.checked=all.checked);
    q.oninput=()=>{clearTimeout(timer);page=1;sequence++;body.replaceChildren();if(q.value)scope.value='search';timer=setTimeout(()=>load(),300);};
    type.onchange=scope.onchange=()=>{page=1;load();};
    find('#pfs-prev').onclick=()=>{page--;load();};
    find('#pfs-next').onclick=()=>{page++;load();};
    load();
})();
