(()=>{
 'use strict';
 const root=document.getElementById('wutm-media');if(!root||!window.wutmMediaAdmin)return;
 const cfg=window.wutmMediaAdmin,$=s=>root.querySelector(s);
 let rows=[],filter='all',q='',loading=false,cursor=0,nextCursor=0,more=false,history=[],controller=null;
 let libraryScope='images',scanState=null,scanning=false,scanStop=false;
 const supported=root.dataset.supported==='1';
 const bytes=n=>n===null?'未知':n<1024?n+' B':n<1048576?(n/1024).toFixed(1)+' KB':(n/1048576).toFixed(2)+' MB';
 const el=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;};
 function message(text,error=false){$('#wme-message').hidden=false;$('#wme-message').textContent=text;$('#wme-message').dataset.error=String(error);}
 function go(tab){root.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.tab===tab)));root.querySelectorAll('[role=tabpanel]').forEach(panel=>panel.hidden=panel.id!=='wme-'+tab);if(tab==='stamp')preview();if(tab==='library'&&!scanState)jobCommand('batch','status');if(tab==='duplicates')jobCommand('scan','status');}
 function totals(){return {count:0,images:0,webp:0,ready:0,bytes:0,known:0,recorded:0,saving:0};}
 const form=$('#wme-save'),presets=$('#wme-presets');
 const dim=$('#wme-dimensions .wme-panel');
 for(const group of Array.from(form.querySelectorAll('.wme-setting')).filter(group=>group.querySelector('[name=resize_enabled],.wme-sizes'))){
  group.querySelectorAll('input').forEach(input=>input.setAttribute('form',form.id));
  dim.insertBefore(group,dim.lastElementChild);
 }
 let previewTimer,revision=0;
 function preview(testFont=false){
  const current=++revision;
  clearTimeout(previewTimer);
  previewTimer=setTimeout(async()=>{
   const hint=$('#wme-hint'),img=$('#wme-preview');
   const data=new FormData(form);data.set('action','wutm_media_admin');data.set('nonce',cfg.nonce);data.set('operation','preview');if(testFont===true)data.set('font_test','1');
   try {
    const response=await fetch(cfg.url,{method:'POST',credentials:'same-origin',cache:'no-store',body:data});
    const result=await response.json();
    if(current!==revision)return;
    if(!result.success)throw new Error(result.data?.message||'無法預覽');
    const url='data:image/png;base64,'+result.data.image;
    if(current!==revision)return;
    img.src=url;img.hidden=false;hint.textContent=result.data.photo?'最近圖片 #'+result.data.photo+' · 僅預覽，未修改圖片':'沒有可預覽的照片，使用示意底圖';
    if(testFont===true)hint.textContent='測試文字已渲染，請確認繁體中文與英文的字形。';
   }catch(e){if(current===revision){img.hidden=true;hint.textContent=e.message;}}
  },400);
 }
 presets.addEventListener('change',()=>{
  form.elements.profile.value=presets.value;
  for(const [key,value] of Object.entries(JSON.parse(presets.dataset.profiles)[presets.value])){
   const input=form.elements.namedItem('wm['+key+']');if(!input)continue;
   if(input.type==='checkbox')input.checked=value;else input.value=value;
  }
  preview();
 });
 $('#wme-stamp').addEventListener('input',()=>preview());
 $('#wme-font-test').addEventListener('click',()=>preview(true));
 $('#wme-all').addEventListener('change',e=>root.querySelectorAll('[data-wme-id]').forEach(box=>box.checked=e.target.checked));
 $('#wme-run').addEventListener('click',()=>{
  const ids=Array.from(root.querySelectorAll('[data-wme-id]:checked'),box=>Number(box.dataset.wmeId));
  const all=$('#wme-across').checked;
  if(!ids.length&&!all)return message('請先選取圖片。',true);
  start(ids,$('#wme-operation').value,all);
 });
 $('#wme-hold').addEventListener('click',()=>jobCommand('batch','pause'));
 function countRow(t,r,sign=1){t.count+=sign;if(r.mime.startsWith('image/'))t.images+=sign;if(r.mime==='image/webp')t.webp+=sign;if(r.convertible)t.ready+=sign;if(r.bytes!==null){t.bytes+=sign*r.bytes;t.known+=sign;}if(r.saving!==null){t.saving+=sign*r.saving;t.recorded+=sign;}}
 function controls(){
  $('#wme-find').disabled=loading;
  $('#wme-run').disabled=loading;
  root.querySelectorAll('[data-load]').forEach(b=>b.disabled=loading);
  $('#wme-prev').disabled=loading||!history.length;$('#wme-next').disabled=loading||!more;
  $('#wme-batch').disabled=loading||!!(scanState&&!scanState.complete)||!supported||!rows.some(r=>r.convertible);
  root.querySelectorAll('[data-convert]').forEach(b=>b.disabled=loading||!!(scanState&&!scanState.complete)||!supported);
  root.querySelectorAll('[data-scan]').forEach(b=>b.disabled=loading);
  $('#wme-scan-stop').disabled=!scanning||scanStop;
  $('#wme-scan-resume').hidden=!scanState||scanState.complete||scanning;
 }
 function draw(){
  const list=rows.filter(r=>(filter==='all'||(filter==='ready'?r.convertible:r.mime==='image/webp'))&&(r.name+' '+r.title).toLocaleLowerCase().includes(q.toLocaleLowerCase()));
  $('#wme-all').checked=false;
  const body=$('#wme-rows');body.replaceChildren();
  list.forEach(r=>{
   const tr=el('tr'),file=el('td'),wrap=el('div',undefined,'wme-file');
   if(['image/jpeg','image/png','image/webp'].includes(r.mime)){
    const pick=el('input');pick.type='checkbox';pick.dataset.wmeId=r.id;pick.setAttribute('aria-label','選取 '+r.name);wrap.append(pick);
   }
   if(r.thumb){const img=el('img');img.src=r.thumb;img.alt='';img.loading='lazy';img.width=42;img.height=42;wrap.append(img);}
   const name=el('div');name.append(el('strong',r.name),el('small',r.width&&r.height?r.width+' × '+r.height:r.mime));wrap.append(name);file.append(wrap);
   const size=el('td',bytes(r.bytes)),state=el('td'),tag=el('span',r.mime==='image/webp'?'WebP':r.convertible?'可轉換':r.mime==='image/gif'?'GIF · 保留原格式':!r.mime.startsWith('image/')?'非圖片 · 僅檢視':'無本機檔案','wme-badge');
   size.append(el('small',' · '+r.mime.replace('image/','').toUpperCase()));state.append(tag);
   if(r.state){const t=r.state;state.append(el('small',labels[t.status]+' · '+backupLabels[t.backup]));
    if(t.at||t.profile)state.append(el('small',[t.at,t.profile].filter(Boolean).join(' · ')));
    if(t.attempt)state.append(el('small',t.attempt.at+' · '+t.attempt.message));}
   const action=el('td'),edit=el('a','編輯','wme-button');edit.href=r.edit;action.append(edit);
   if(r.convertible){const b=el('button','轉換 WebP','wme-button');b.type='button';b.dataset.convert=String(r.id);b.disabled=!supported;action.append(document.createTextNode(' '),b);}
   tr.append(file,size,state,action);body.append(tr);
  });
  if(!list.length){const tr=el('tr'),td=el('td','本頁沒有符合條件的檔案。','wme-empty');td.colSpan=4;tr.append(td);body.append(tr);}
  $('#wme-results').textContent='本頁 '+rows.length+' 筆 · 顯示 '+list.length+' 筆'+(more?' · 尚有下一頁':' · 已到最後一頁');
  const stats=scanState&&scanState.first?scanState.totals:totals();
  if(!(scanState&&scanState.first))rows.forEach(r=>countRow(stats,r));
  const percent=stats.images?Math.round(stats.webp/stats.images*100):0;
  $('#wme-stat-count').textContent=String(stats.count);$('#wme-stat-ready').textContent=String(stats.ready);
  $('#wme-stat-size').textContent=bytes(stats.bytes)+(stats.known<stats.count?'（部分已知）':'');
  $('#wme-stat-saving').textContent=stats.recorded?bytes(stats.saving):'尚無紀錄';
  $('#wme-percent').textContent=stats.images?percent+'%':'—';$('.wme-ring').style.setProperty('--wme-percent',percent);
  $('#wme-ratio-label').textContent=scanState&&scanState.first?'已讀取圖片 WebP 比例':'本頁 WebP 比例';
  $('.wme-ring').setAttribute('aria-label','已讀取圖片 WebP 比例 '+percent+'%');
  $('#wme-summary').textContent=scanState&&scanState.first?'本次已讀取 '+stats.count+' 個檔案（圖片 '+stats.images+' 張），'+stats.ready+' 張可轉換。'+(scanState.complete?'全庫讀取已完成；清單維持每頁 20 筆。':'讀取尚未完成，這是目前累計，不是全庫總數。'):'本頁 '+rows.length+' 張圖片，'+stats.ready+' 張可手動轉換為 WebP。這不是全站總數；GIF 不參與手動轉換。';
  controls();
 }
 async function request(fields){
  controller=new AbortController();const timer=setTimeout(()=>controller.abort(),45000);
  try{
   const response=await fetch(cfg.url,{method:'POST',credentials:'same-origin',cache:'no-store',signal:controller.signal,body:new URLSearchParams({action:'wutm_media_admin',nonce:cfg.nonce,...fields})});
   let data;try{data=await response.json();}catch(e){throw new Error('伺服器沒有回傳有效資料，請重新登入或查看主機錯誤紀錄。');}
   if(!response.ok||!data.success)throw new Error(data.data?.message||'請求失敗。');
   return data.data;
  }catch(e){if(e.name==='AbortError')throw new Error(fields.operation==='list'?'讀取逾時或已取消，保留已成功讀取的資料，可稍後繼續。':'請求逾時或頁面已離開；已停止後續作業。已送出的轉換可能仍在執行，請先重新讀取確認結果再重試。');throw e;}
  finally{clearTimeout(timer);controller=null;}
 }
 async function load(target,mode,requestedScope=libraryScope){
  if(loading)return;loading=true;controls();message('讀取本頁圖片中…');
  try{
   const data=await request({operation:searchActive?'search':'list',cursor:String(target),scope:requestedScope,...(searchActive?selection():{})});
   if(mode==='reset'){scanState=null;libraryScope=requestedScope;$('#wme-scan').hidden=true;}
   if(mode==='next')history.push(cursor);else if(mode==='prev')history.pop();else history=[];
   cursor=target;nextCursor=data.cursor;more=data.more;rows=data.rows;
   $('#wme-read-at').textContent='資料時間：'+data.at+' · 每頁最多 20 筆';draw();message('已載入 '+rows.length+' 筆。清單僅代表當前頁面；全庫統計以本次手動讀取為準。');
  }catch(e){message(e.message+' 保留上次成功載入的資料。',true);}
  finally{loading=false;controls();}
 }
 async function scan(resume=false){
  if(loading||scanning)return;
  if(!resume)scanState={next:0,first:null,totals:totals(),complete:false};
  if(!scanState||scanState.complete)return;
  scanning=true;loading=true;scanStop=false;$('#wme-scan').hidden=false;controls();
  try{
   while(!scanStop){
    const target=scanState.next,data=await request({operation:'list',scope:'all',cursor:String(target)});
    const next=Number(data.cursor);
    if(!Array.isArray(data.rows)||data.rows.length>20||!Number.isInteger(next)||next<0||(data.more&&(next===0||(target>0&&next>=target))))throw new Error('讀取游標無效，已停止以避免重複讀取。');
    let previous=target||Infinity;
    const batchStats=totals();
    for(const row of data.rows){
     if(!Number.isSafeInteger(row.id)||row.id<=0||row.id>=previous||row.id<next||typeof row.mime!=='string'||(row.bytes!==null&&(!Number.isFinite(row.bytes)||row.bytes<0))||(row.saving!==null&&(!Number.isFinite(row.saving)||row.saving<0)))throw new Error('檔案資料無效，已停止讀取。');
     previous=row.id;countRow(batchStats,row);
    }
    if(!scanState.first){scanState.first=data;libraryScope='all';rows=data.rows;cursor=0;nextCursor=next;more=!!data.more;history=[];}
    Object.keys(batchStats).forEach(key=>scanState.totals[key]+=batchStats[key]);scanState.next=next;scanState.complete=!data.more;
    $('#wme-read-at').textContent='資料時間：'+data.at+' · 手動全庫讀取，清單每頁最多 20 筆';
    $('#wme-scan-label').textContent='已讀取 '+scanState.totals.count+' 個檔案'+(scanState.complete?' · 已完成':' · 分批讀取中…');draw();
    if(scanState.complete||scanStop||document.hidden)break;
    await new Promise(resolve=>setTimeout(resolve,250));
   }
   message(scanState.complete?'全庫讀取完成。非圖片僅供檢視，不會轉換。':'已暫停，保留目前累計；按「繼續讀取」才讀取下一批。');
  }catch(e){message(e.message+' 已保留成功讀取的統計；可繼續重試。',true);}
  finally{scanning=false;loading=false;$('#wme-scan-label').textContent='已讀取 '+scanState.totals.count+' 個檔案'+(scanState.complete?' · 已完成':' · 已暫停（未完成）');draw();}
 }
 const labels={current:'已套用目前設定',stale:'已套用，設定已變更',clear:'已移除或確認未套用',unknown:'無處理紀錄',check:'檔案變動或舊紀錄需確認',font:'已套印，字型需確認'};
 const backupLabels={indexed:'已記錄備份（待驗證）',none:'無備份紀錄',missing:'備份遺失'};
 const work={batch:{},scan:{}};
 let searchActive=false;
 const selection=()=>({q:$('#wme-search').value,format:$('#wme-format').value,status:$('#wme-state').value});
 function finishControls(kind,state){
  const live=!!state.phase&&!['done','cancelled'].includes(state.phase);
  if(kind==='scan'){
   $('#wme-dupe-start').disabled=live;
   $('#wme-dupe-pause').disabled=!live||state.paused;
   $('#wme-dupe-resume').disabled=!live||!state.paused;
   $('#wme-dupe-cancel').disabled=!live;
  }else{
   $('#wme-job').hidden=!state.phase;
   $('#wme-resume').hidden=!live||(!state.paused&&state.phase!=='ready'&&work.batch.running);
   $('#wme-resume').textContent=state.phase==='ready'?'確認選取範圍並開始':'繼續處理';
   $('#wme-hold').disabled=!live||state.paused||state.phase==='ready';
   $('#wme-pause').disabled=!live;
   $('#wme-clear-job').hidden=state.phase!=='done';
   $('#wme-hold').hidden=state.phase==='done';
   $('#wme-pause').hidden=state.phase==='done';
  }
 }
 async function jobRequest(kind,command,extra={}){
  const response=await fetch(cfg.url,{method:'POST',credentials:'same-origin',cache:'no-store',
    body:new URLSearchParams({action:'wme_jobs',nonce:cfg.nonce,kind,command,token:work[kind].state?.token||'',...extra})});
  const reply=await response.json();
  if(!reply.success)throw new Error(reply.data?.message||'工作請求失敗');
  return reply.data;
 }
 function paintBatch(state, append=false){
  const summary=$('#wme-job-summary');
  const list=$('#wme-job-results');
  if(!state.phase){list.replaceChildren();summary.hidden=true;return;}
  const counts=Object.fromEntries((state.counts||[]).map(item=>[item.status,Number(item.qty)]));
  const total=Object.values(counts).reduce((a,b)=>a+b,0);
  const failed=(counts.failed||0)+(counts.uncertain||0);
  const outstanding=(counts['']||0)+(counts.running||0);
  const label={collect:'建立選取清單',ready:'待確認',run:'處理中',done:'已完成',cancelled:'已取消'};
  $('#wme-job-label').textContent=(label[state.phase]||'')+(state.paused?' · 已暫停':'')+
   ' · '+(state.all?'全部符合條件':'手動勾選')+' · 總數 '+total+' · 成功 '+(counts.success||0)+' · 略過 '+(counts.skipped||0)+
   ' · 失敗 '+failed+(state.phase==='cancelled'?' · 取消 '+(outstanding+(counts.cancelled||0)):' · 剩餘 '+outstanding)+(state.notice?' · '+state.notice:'');
  $('#wme-progress').value=total?Math.round(100*(total-outstanding-(counts.cancelled||0))/total):0;
  $('#wme-job-help').textContent=state.phase==='done'?
   (failed?'可先確認下方原因並重試失敗項目。清除完成紀錄後，可再選取圖片開始新工作。':'可直接選取圖片開始新工作，也可先清除本次紀錄。'):
   '面板開啟時會逐張處理。離開後保留進度，重新開啟可繼續。取消只會停止剩餘項目。';
  if(state.errors){
   summary.hidden=!state.unchangedStamp;
   summary.textContent=state.unchangedStamp?'已有相同浮水印：'+state.unchangedStamp+' 張，已略過重複壓縮。':'';
   if(!append)list.replaceChildren();
   list.querySelector('[data-error-next]')?.remove();
   state.errors.slice(0,20).forEach(item=>{
    const line=el('p','#'+item.attachment+' · '+item.payload+' ');
    if(item.status!=='skipped'&&['done','cancelled'].includes(state.phase)){
     const retry=el('button','檢查後重試','wme-button');
     retry.type='button';retry.onclick=()=>{
      if(confirm('請確認附件目前狀態。以本次工作原設定重試這一張？'))jobCommand('batch','retry',{id:item.attachment},true);
     };
     line.append(retry);
    }
    list.append(line);
   });
   if(state.errors.length>20){
    const next=el('button','更多結果','wme-button');
    next.type='button';next.dataset.errorNext='1';
    next.onclick=()=>jobRequest('batch','results',{after:state.errors[19].serial}).then(data=>{
     if(data.token===state.token&&data.token===work.batch.state?.token)paintBatch(data,true);
    }).catch(e=>message(e.message,true));
    list.append(next);
   }
  }
 }
 function paintScan(state){
  if(!state.phase)return;
  const label={collect:'讀取附件',hash:'比對相同大小的候選檔案',done:'掃描完成',cancelled:'掃描已取消'};
  $('#wme-dupe-progress').textContent=(label[state.phase]||'')+' · 已掃描 '+state.visited+' 筆附件 · 已檢查 '+state.hashed+' 個候選檔'+(state.paused?' · 已暫停':'');
 }
 async function jobCommand(kind,command,extra={},drive=false){
  const view=work[kind];
  if(command==='start'||command==='resume'||command==='retry')view.hold=false;
  if(command==='pause'||command==='cancel')view.hold=true;
  try{
   const data=await jobRequest(kind,command,extra);
   if(data.busy){
    if(command==='status')return;
    await new Promise(resolve=>setTimeout(resolve,400));
    return jobCommand(kind,command,extra,drive);
   }
   view.state=data;
   if(kind==='batch')paintBatch(data);else paintScan(data);
   finishControls(kind,data);
   if(command==='clear')message('已清除本次批次工作的進度與訊息。圖片與浮水印均已保留。');
   if(kind==='scan'&&data.phase==='done'&&command!=='step')await scanResults();
   if(drive&&!view.running&&!view.hold&&!data.paused&&['collect','run','hash'].includes(data.phase))runJob(kind);
  }catch(e){message(e.message+'。進度已保存，可重新開啟面板確認。',true);}
 }
 async function runJob(kind){
  const view=work[kind];
  view.running=true;
  try{
   while(!view.hold&&!view.state?.paused&&['collect','run','hash'].includes(view.state?.phase)){
    const data=await jobRequest(kind,'step');
    if(!data.busy){
     view.state=data;
     if(kind==='batch')paintBatch(data);else paintScan(data);
     finishControls(kind,data);
    }
    await new Promise(resolve=>setTimeout(resolve,350));
   }
   if(view.state?.phase==='done'){
    if(kind==='scan')await scanResults();
    else await load(cursor,'refresh');
   }
  }catch(e){message(e.message+'。工作進度仍可重新讀取。',true);}
  finally{view.running=false;finishControls(kind,view.state||{});}
 }
 function start(ids,action='convert',all=false){
  if(loading||!all&&!ids.length)return;
  if(!confirm((all?'將建立全部符合條件的清單，核對筆數後才開始。':'將固定這 '+ids.length+' 張附件，確認後開始。')+
    (action==='restore'?' 還原會重新公開原始 EXIF。':'')))return;
  jobCommand('batch','start',{ids:ids.join(','),all:all?'1':'0',task:action,...selection()},true);
 }
 let scanNext='';
 async function organize(row,command,extra={}){
  const body=new FormData();
  for(const [key,value] of Object.entries({action:'wme_organize',nonce:cfg.nonce,token:work.scan.state?.token||'',file_id:row.file_id,command,...extra}))body.append(key,value);
  const response=await fetch(cfg.url,{method:'POST',credentials:'same-origin',cache:'no-store',body});
  const reply=await response.json();
  if(!reply.success)throw new Error(reply.data?.message||'操作失敗，請重新讀取');
  return reply.data;
 }
 function actionButton(title,handler,status){
  const button=el('button',title,'wme-button');
  button.type='button';
  button.onclick=async()=>{
   button.disabled=true;
   try{await handler();}
   catch(e){status.textContent=e.message;}
   finally{button.disabled=false;}
  };
  return button;
 }
 function showArticles(row,data,panel,status){
  panel.replaceChildren(el('p','有 '+data.contentMatches+' 篇文章內容含此舊檔名。含自訂資料與回復紀錄共 '+data.candidates+' 篇待檢視。'));
  const safe=data.articles.filter(item=>Object.keys(item.changes).length).length;
  panel.append(el('p','本頁有 '+safe+' 篇可更新。更換後若仍看到舊圖，請先看重新檢查的結果，再確認頁面、瀏覽器及 CDN 快取。'));
  for(const item of data.articles){
   const line=el('div',undefined,'wme-activity');
   const title=el('a',item.title);
   if(item.url)title.href=item.url;
   line.append(title);
   if(item.view){const view=el('a','檢視文章');view.href=item.view;line.append(document.createTextNode(' · '),view);}
   if(item.manual)line.append(el('p',item.undo&&!Object.keys(item.changes).length?'此頁沒有可自動變更的舊網址。其他引用位置仍可能需人工確認。':'需人工確認，可能是自訂區塊、頁面編輯器、外部網址或無法對照的尺寸。'));
   for(const [from,to] of Object.entries(item.changes)){
    const diff=el('p',undefined,'wme-url-change');
    diff.append(el('span','舊 '+from),el('span','新 '+to));
    line.append(diff);
   }
   if(item.approve)line.append(actionButton('更新這篇文章',async()=>{
    if(!confirm('更新這篇文章預覽中的圖片網址？'))return;
    const updated=await organize(row,'apply',{post_id:item.id,approval:item.approve});
    showArticles(row,updated,panel,status);
    status.textContent=updated.message;
   },status));
   if(item.undo)line.append(actionButton('回復文章內容',async()=>{
    if(!confirm('回復本次整理前的文章內容？若舊檔已清理，請先復原檔案。'))return;
    const updated=await organize(row,'undo',{post_id:item.id,approval:item.undo});
    showArticles(row,updated,panel,status);
    status.textContent=updated.message;
   },status));
   panel.append(line);
  }
  if(data.nextArticle)panel.append(actionButton('下一頁文章',async()=>showArticles(row,await organize(row,'articles',{after:data.nextArticle}),panel,status),status));
 }
 function addOrganization(line,row,type){
  const panel=el('div');
  const status=el('p');status.setAttribute('role','status');
  const article=actionButton('預覽文章引用',async()=>showArticles(row,await organize(row,'articles'),panel,status),status);
  if(type==='article'||type==='retained')line.append(article);
  if(type==='retained'||type==='retired')line.append(actionButton(type==='retired'?'查看復原方式':'檢查清理條件',async()=>{
   const check=await organize(row,'preview');
   panel.replaceChildren(el('p',check.restorable?'選擇清理前下載的同一份檔案。復原只補回舊網址的檔案。':check.reason||'已驗證原圖備份與檔案狀態，本次未找到可確認的引用。仍請確認外部網站及其他來源。'));
   if(check.download){
    const download=el('a','下載舊檔以備復原');download.href=check.download;download.download='';
    panel.append(download,actionButton('清理這一個舊檔',async()=>{
     if(!confirm('已下載可用的舊檔副本，並確認外部及自訂引用後，清理這個舊檔？'))return;
     const result=await organize(row,'cleanup',{approval:check.approval,confirm_copy:'1'});
     await scanResults();
     message(result.message+' 已釋出 '+bytes(result.bytes)+'。');
    },status));
   }
   if(check.restorable){
    const file=el('input');file.type='file';file.setAttribute('aria-label','上傳清理前下載的舊檔');
    panel.append(file,actionButton('復原舊網址檔案',async()=>{
     if(!file.files.length){status.textContent='請先選擇原先下載的檔案。';return;}
     const result=await organize(row,'restore',{recovery:file.files[0]});
     await scanResults();
     message(result.message+'。');
    },status));
   }
  },status));
  line.append(status,panel);
 }

 async function scanResults(after=''){
  const box=$('#wme-dupe-results');
  const type=$('#wme-dupe-type').value;
  const data=await jobRequest('scan','results',{group:type,after});
  if(!data.totals||type!==$('#wme-dupe-type').value)return;
  box.replaceChildren();
  if(data.inventoryComplete===false)box.append(el('p','這是舊版掃描結果。請開始新掃描以統計目前縮圖及已清理項目。'));
  for(const [key,title] of Object.entries({scan:'目前主檔',sizes:'已登記的目前縮圖與原尺寸',retained:'保留舊檔',vault:'私人備份',total:'掃描範圍合計（同一檔案計一次）'})){
   const stat=data.totals[key];
   if(!stat)continue;
   box.append(el('p',title+' · '+stat.attachments+' 筆附件 · '+stat.files+' 個實體檔 · '+bytes(Number(stat.bytes))+'（待確認）'));
  }
  box.append(el('p','已登記的目前縮圖依附件資料列出，主檔類別不含一般縮圖。未登記的縮圖、遠端儲存與不在掃描範圍的檔案未計入。'));
  if(!data.groups.length)box.append(el('p','這個分類目前沒有結果。'));
  for(const group of data.groups){
   const section=el('section',undefined,'wme-activity');
   section.append(el('strong',group.files+' 個實體檔 · '+bytes(group.bytes)+'（待確認）'));
   for(const row of group.rows){
    const line=el('div',undefined,'wme-organize-item');
    if(row.thumb){const image=el('img');image.src=row.thumb;image.width=40;image.height=40;image.loading='lazy';image.alt='';line.append(image);}
    line.append(document.createTextNode(' #'+row.id+' · '+row.name+' · '+row.format+' · '+bytes(row.bytes)+' · '+row.date+' '));
    if(row.edit){const link=el('a','編輯及檢查');link.href=row.edit+'#wme-attachment';line.append(link);}
    const inspect=el('button','查引用','wme-button');
    inspect.type='button';inspect.onclick=async()=>{
     inspect.disabled=true;
     try {
      const checked=await jobRequest('scan','references',{file_id:row.file_id});
      if(checked.busy){inspect.textContent='掃描忙碌，請再試';return;}
      for(const ref of checked.references){
       const link=el('a',' · '+ref.source+'：'+ref.title);if(ref.url)link.href=ref.url;line.append(link);
      }
      if(!checked.references.length)line.append(document.createTextNode(' · 此次未找到可確認的引用，仍待確認'));
      inspect.remove();
     }catch(e){inspect.textContent=e.message;}
     finally{inspect.disabled=false;}
    };
    if(['article','retained','retired'].includes(type))addOrganization(line,row,type);
    else if(type!=='vault')line.append(inspect);
    section.append(line);
   }
   if(group.more)section.append(el('p','此群組超過 20 筆，此頁展示前 20 筆。'));
   box.append(section);
  }
  scanNext=data.next;
  $('#wme-dupe-next').hidden=!data.more;
 }
 $('#wme-dupe-start').onclick=()=>{if(confirm('開始分批檢查現有媒體？'))jobCommand('scan','start',{},true);};
 $('#wme-dupe-pause').onclick=()=>jobCommand('scan','pause');
 $('#wme-dupe-resume').onclick=()=>jobCommand('scan','resume',{},true);
 $('#wme-dupe-cancel').onclick=()=>jobCommand('scan','cancel');
 $('#wme-dupe-type').onchange=()=>scanResults().catch(e=>message(e.message,true));
 $('#wme-dupe-next').onclick=()=>scanResults(scanNext).catch(e=>message(e.message,true));
 $('#wme-find').onclick=()=>{searchActive=true;filter='all';q='';load(0,'reset','images');};

 root.addEventListener('click',e=>{
  const tab=e.target.closest('[data-tab]');if(tab){go(tab.dataset.tab);return;}
  const target=e.target.closest('[data-go]');if(target){go(target.dataset.go);return;}
  if(e.target.closest('[data-load]')){searchActive=false;go('library');load(0,'reset','images');return;}
  if(e.target.closest('[data-scan]')){searchActive=false;scan();go('library');return;}
  const f=e.target.closest('[data-filter]');if(f){$('#wme-format').value=f.dataset.filter==='all'?'':f.dataset.filter;root.querySelectorAll('[data-filter]').forEach(b=>b.setAttribute('aria-pressed',String(b===f)));$('#wme-find').click();return;}
  const convert=e.target.closest('[data-convert]');if(convert)start([Number(convert.dataset.convert)]);
 });
 $('#wme-scan-stop').addEventListener('click',()=>{scanStop=true;$('#wme-scan-stop').disabled=true;$('#wme-scan-label').textContent='正在停止；等待本批讀取完成…';});
 $('#wme-scan-resume').addEventListener('click',()=>scan(true));
 $('#wme-batch').addEventListener('click',()=>start(rows.filter(r=>r.convertible).map(r=>r.id)));
 $('#wme-next').addEventListener('click',()=>load(nextCursor,'next'));
 $('#wme-prev').addEventListener('click',()=>load(history[history.length-1]||0,'prev'));
 $('#wme-search').addEventListener('input',e=>{if(!searchActive){q=e.target.value;draw();}});
 $('#wme-quality').addEventListener('input',e=>$('#wme-quality-output').textContent=e.target.value+'%');
 $('#wme-resume').addEventListener('click',()=>jobCommand('batch','resume',{},true));
 $('#wme-pause').addEventListener('click',()=>{if(confirm('取消剩餘項目？已完成的圖片會保留。'))jobCommand('batch','cancel');});
 $('#wme-clear-job').addEventListener('click',async event=>{
  if(!confirm('清除本次批次工作的進度與結果訊息？已處理的圖片會保留。'))return;
  const button=event.currentTarget;
  button.disabled=true;
  try{await jobCommand('batch','clear');}finally{
   button.disabled=false;
   if(button.hidden)$('#wme-message')?.focus();
  }
 });
 root.querySelector('[role=tablist]').addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight'].includes(e.key))return;const tabs=Array.from(root.querySelectorAll('[data-tab]')),i=tabs.indexOf(e.target);if(i<0)return;e.preventDefault();const b=tabs[(i+(e.key==='ArrowRight'?1:tabs.length-1))%tabs.length];b.focus();go(b.dataset.tab);});
 window.addEventListener('pagehide',()=>{scanStop=true;if(controller)controller.abort();});
 root.querySelector('form').addEventListener('submit',e=>{if(scanning){e.preventDefault();message('請先停止讀取，再儲存設定。',true);}});
 const params=new URLSearchParams(location.search);
 if(params.has('updated'))go('settings');
 else if(params.get('tab')==='stamp')go('stamp');
 else if(params.get('tab')==='library'){go('library');load(0,'reset','images');}
 controls();
})();
