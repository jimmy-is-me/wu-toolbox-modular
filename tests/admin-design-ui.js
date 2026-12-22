const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const php = process.env.WUTM_TEST_PHP || 'php';
const phpArgs=JSON.parse(process.env.WUTM_TEST_PHP_ARGS || '[]');
const fontDir=process.env.WUTM_TEST_FONT_DIR;
const fontCSS=fontDir ? '@font-face{font-family:"Noto Sans TC";src:url(data:font/woff2;base64,'+fs.readFileSync(path.join(fontDir,'noto-sans-tc-chinese-traditional-400-normal.woff2')).toString('base64')+')}body{font-family:"Noto Sans TC",sans-serif!important}' : '';
const render = mode => execFileSync(php, [...phpArgs, 'tests/admin-design.php', mode], {cwd:root,encoding:'utf8'});
(async () => {
 const dashboard=render('dashboard'), settings=render('settings'), shared=render('shared');
 const server=http.createServer((req,res)=>{
  if(['/dashboard','/settings','/shared'].includes(req.url)) {res.setHeader('Content-Type','text/html; charset=utf-8');return res.end(req.url==='/dashboard'?dashboard:req.url==='/shared'?shared:settings);}
  if(req.url.startsWith('/assets/')) {res.setHeader('Content-Type',req.url.endsWith('.css')?'text/css':'application/javascript');return res.end(fs.readFileSync(path.join(root,req.url)));}
  res.writeHead(404).end();
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 server.unref();
 const origin='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({headless:true,executablePath:process.env.WUTM_TEST_CHROME,args:['--no-sandbox','--disable-dev-shm-usage','--disable-gpu']});
 try {
  for(const fault of ['license-failure','plugin-failure','panel-failure']){
   const recoveryHTML=execFileSync(php,[...phpArgs,'tests/admin-design.php','dashboard'],{cwd:root,encoding:'utf8',env:{...process.env,WUTM_DASHBOARD_FAULT:fault}});
   const recoveryPage=await browser.newPage({viewport:{width:390,height:900}});await recoveryPage.setContent(recoveryHTML);
   assert.ok(await recoveryPage.locator('.wutm-card').count()>100,'Visible cards survive '+fault);
   await recoveryPage.locator('.wutm-dashboard-health').waitFor({state:'visible'});
   if(fault!=='panel-failure')assert.equal(await recoveryPage.locator('.wutm-switch input:not(:disabled)').count(),0,'Degraded controls remain locked');
   assert.ok(!(await recoveryPage.locator('body').textContent()).includes('partial-secret'));
   await recoveryPage.close();
  }
  const sharedPage=await browser.newPage();await sharedPage.goto(origin+'/shared');
  assert.equal(await sharedPage.locator('.wutm-card').count(),1,'Shared dashboard only contains opened cards');
  assert.equal(await sharedPage.locator('.wutm-category-nav a').count(),1,'Shared category navigation only reveals shared groups');
  assert.equal(await sharedPage.locator('.wutm-switch,.wutm-share-control,.wutm-license-panel').count(),0,'No module activation, owner sharing controls or license panel in shared dashboard');
  assert.ok(await sharedPage.locator('.wutm-settings').count(),'Shared card opens original settings');await sharedPage.close();
  for(const width of [1440,1280,768,390,320]) {
   const page=await browser.newPage({viewport:{width,height:1000}}),errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   await page.route('**/wp-admin/admin-ajax.php',route=>route.fulfill({contentType:'application/json',body:JSON.stringify({success:true})}));
   await page.goto(origin+'/dashboard');
   if(fontCSS){await page.addStyleTag({content:fontCSS});await page.evaluate(()=>document.fonts.ready);}
   assert.ok(await page.locator('.wutm-card').count()>100,'All registry modules present');
   assert.equal(await page.locator('.wutm-card .wutm-icon svg').count(),await page.locator('.wutm-card').count(),'Every module uses SVG artwork');
   assert.ok((await page.locator('.wutm-icon').allTextContents()).every(text=>text.trim()===''),'No letter or emoji icons');
   assert.equal(await page.locator('.wutm-ui-header').count(),1);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'Dashboard overflow '+width);
   const categoryLinks=page.locator('.wutm-category-nav a');
   assert.equal(await categoryLinks.count(),await page.locator('.wutm-module-group').count(),'Every rendered category has exactly one shortcut');
   const labels=await categoryLinks.allTextContents(),paymentIndex=labels.indexOf('電商商品與營運');
   assert.ok(paymentIndex>=0,'Unified commerce category exists');
   assert.ok(!labels.includes('電商電子發票')&&!labels.includes('電商支付工具'),'Retired categories absent');
   assert.equal(await page.locator('[data-module="ezpay-invoice"],[data-module="ecpay-invoice"]').count(),0,'Standalone invoice cards absent');
   const commerceCards=await page.locator('.wutm-card').evaluateAll(cards=>cards.map(card=>card.id));
   assert.equal(commerceCards.indexOf('wutm-module-newebpay-tools'),commerceCards.indexOf('wutm-module-ecpay-tools')+1,'Combined tool immediately follows ECPay');
   const parentHeading=async id=>page.locator('#'+id).evaluate(card=>card.closest('.wutm-module-group').querySelector('h2').textContent);
   assert.equal(await parentHeading('wutm-module-payuni-shipping'),'電商配送與物流');
   assert.equal(await parentHeading('wutm-module-payuni-payment'),'電商金流與發票');
   const commerceLink=categoryLinks.filter({hasText:'電商商品與營運'});await commerceLink.click();
   assert.equal(await page.evaluate(()=>document.activeElement.querySelector('h2')?.textContent),'電商商品與營運','Category navigation scrolls and moves keyboard focus');
   await page.evaluate(()=>scrollTo(0,0));
   const categories=page.locator('#wutm-category-select');
   await categories.selectOption({label:'電商配送與物流'});
   assert.equal(await page.locator('.wutm-module-group:not([hidden])').count(),1,'Category filter displays exactly one group');
   assert.ok(await page.locator('#wutm-module-payuni-shipping').isVisible());
   assert.equal(await page.locator('#wutm-module-payuni-payment').isVisible(),false);
   const search=page.locator('#wutm-module-search-input');
   await search.fill('payuni-shipping');
   await page.locator('.wutm-module-search button[type=submit]').click();
   assert.ok(await page.locator('.wutm-search-result').filter({hasText:'PAYUNi 物流工具'}).isVisible());
   await categories.selectOption('');
   await search.fill('');
   const geometry=await page.evaluate(()=>{const box=s=>document.querySelector(s).getBoundingClientRect();return {search:box('#wutm-module-search-input').height,tabs:box('.wutm-module-tabs').height,rows:[...document.querySelectorAll('.wutm-module-tab:not([hidden])')].map(e=>Math.round(e.getBoundingClientRect().top))};});
   assert.equal(geometry.search,geometry.tabs,'Search and tabs equal height '+width);
   assert.equal(new Set(geometry.rows).size,1,'All tabs remain on one row '+width);
   const contained=await page.locator('.wutm-module-tabs').evaluate(e=>{const p=e.getBoundingClientRect();return [...e.querySelectorAll('[role=tab]:not([hidden])')].every(t=>{const b=t.getBoundingClientRect();return b.top>=p.top+2 && b.bottom<=p.bottom-2 && b.left>=p.left && b.right<=p.right;});});
   assert.ok(contained,'Actual tab buttons must fit inside the frame, not just share a row '+width);
   assert.equal(await page.locator('.wutm-signal-bars').count(),0,'Decorative signal removed');
   const sharing=page.locator('.wutm-share-toggle:not(:disabled)').first(),oldShare=await sharing.isChecked();
   await page.route('**/wp-admin/admin-ajax.php',async route=>{const params=new URLSearchParams(route.request().postData());await route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{enabled:params.get('enabled')==='1'}})});});
   await sharing.setChecked(!oldShare);await page.waitForFunction(()=>!!document.querySelector('.wutm-share-control[title]'));
   assert.equal(await sharing.isChecked(),!oldShare,'Separate sharing saved');
   if(await sharing.isChecked()){await page.locator('[data-filter=shared]').click();assert.equal(await page.locator('.wutm-card:visible').evaluateAll(cards=>cards.every(c=>!!c.querySelector('.wutm-share-toggle:checked'))),true);await page.locator('[data-filter=all]').click();}
   await page.route('**/wp-admin/admin-ajax.php',route=>route.fulfill({contentType:'application/json',body:JSON.stringify({success:false,data:{message:'fixture rejected'}})}));
   // A rejected save can roll back before setChecked verifies its postcondition.
   // Use the actual click, then assert the rejection and restored state below.
   await sharing.click();await page.waitForFunction(()=>document.querySelector('.wutm-notice-slot').textContent.includes('fixture rejected'));
   assert.equal(await sharing.isChecked(),!oldShare,'Failed sharing save restores previous state');
   await page.route('**/wp-admin/admin-ajax.php',route=>route.fulfill({contentType:'application/json',body:JSON.stringify({success:true})}));
   const checkbox=page.locator('.wutm-switch input:not(:disabled)').first();
   const was=await checkbox.isChecked(), count=Number(await page.locator('.wutm-enabled-count').textContent());
   await checkbox.setChecked(!was);
   await page.waitForFunction(n=>Number(document.querySelector('.wutm-enabled-count').textContent)!==n,count);
   assert.equal(Number(await page.locator('.wutm-enabled-count').textContent()),count+(was?-1:1));
   await page.locator('[data-filter="enabled"]').click();
   assert.equal(await page.locator('.wutm-card:not(.on):visible').count(),0);
   assert.ok(await page.evaluate(()=>[...document.querySelectorAll('.wutm-category-nav a')].every(a=>a.hidden===document.querySelector(a.hash).hidden)),'Category links follow filtered visibility');
   await page.locator('[data-filter="disabled"]').click();
   assert.equal(await page.locator('.wutm-card.on:visible').count(),0);
   await page.locator('[data-filter="all"]').click();
   await page.locator('#wutm-module-search-input').fill('鼠標');
   await page.locator('.wutm-module-search button[type=submit]').click();
   assert.ok((await page.locator('.wutm-search-status').textContent()).includes('鼠標'));
   await page.locator('.wutm-search-result').first().click();
   assert.ok(await page.locator('.wutm-card.is-search-match').count());
   await page.emulateMedia({reducedMotion:'reduce'});
   assert.equal(await page.locator('.wutm-ui-header').evaluate(e=>getComputedStyle(e,'::after').animationName),'none');
   if(process.env.WUTM_VISUAL_OUTPUT) {fs.mkdirSync(process.env.WUTM_VISUAL_OUTPUT,{recursive:true});await page.screenshot({path:path.join(process.env.WUTM_VISUAL_OUTPUT,'dashboard-'+width+'.png')});}
   await page.goto(origin+'/settings');
   if(fontCSS){await page.addStyleTag({content:fontCSS});await page.evaluate(()=>document.fonts.ready);}
   assert.equal(await page.locator('.wutm-ui-title').count(),1);
   assert.equal(await page.locator('.wutm-ui-panel').count(),1);
   const fields=await page.locator('form input').evaluateAll(nodes=>nodes.map(n=>[n.name,n.value]));
   assert.ok(fields.some(([name])=>name==='wutm_custom_cursor_options[ring_color]'));
   assert.equal(await page.locator('form').getAttribute('action'),'options.php');
   await page.locator('#wutm-cursor-ring').fill('#112233');
   assert.equal(await page.locator('#wutm-cursor-ring + code').textContent(),'#112233');
   assert.equal(await page.locator('.wutm-cursor-preview').evaluate(e=>getComputedStyle(e).getPropertyValue('--cursor-ring')),'#112233');
   const previewButton=await page.locator('.wutm-cursor-preview button').boundingBox();
   await page.mouse.move(previewButton.x+10,previewButton.y+10);
   const ring=page.locator('.wutm-cursor-ring'), dot=page.locator('.wutm-cursor-dot');
   await page.waitForFunction(()=>getComputedStyle(document.querySelector('.wutm-cursor-ring')).width==='42px');
   assert.equal(await dot.evaluate(e=>getComputedStyle(e).width),'8px');
   await page.locator('#wutm-cursor-ring').hover();
   assert.notEqual(await page.locator('#wutm-cursor-ring').evaluate(e=>getComputedStyle(e).cursor),'none');
   assert.equal(await page.locator('.wutm-cursor-preview.wutm-cursor-enabled').count(),0);
   await page.locator('.wutm-cursor-preview p').hover();
   await page.waitForFunction(()=>getComputedStyle(document.querySelector('.wutm-cursor-ring')).borderTopColor==='rgb(17, 34, 51)');
   assert.equal(await ring.evaluate(e=>getComputedStyle(e).width),'28px');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'Settings overflow '+width);
   const unchanged=await page.locator('#wutm-cursor-dot').inputValue();assert.equal(unchanged,'#b7ab98');
   if(process.env.WUTM_VISUAL_OUTPUT) await page.screenshot({path:path.join(process.env.WUTM_VISUAL_OUTPUT,'settings-'+width+'.png')});
   assert.deepEqual(errors,[]);
   await page.close();
  }
  // Adapt structurally different real module templates without moving submitted controls.
  for (const [file,mode] of [['content-modules','overview'],['media-encoder','shell'],['email-tracking','visual']]) {
   const html=execFileSync(php,[...phpArgs,'tests/'+file+'.php',mode],{cwd:root,encoding:'utf8'}).replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
   for(const width of [1440,1280,768,390]) {
    const page=await browser.newPage({viewport:{width,height:1000}});
    await page.setContent(html.replace(/<link[^>]*>/gi,''));
    const nativeCSS={'media-encoder':'modules/media-encoder/admin.css','email-tracking':'modules/email-tracking/admin.css'}[file];
    if(nativeCSS) await page.addStyleTag({content:fs.readFileSync(path.join(root,nativeCSS),'utf8')});
    const before=await page.locator('input,select,textarea').evaluateAll(nodes=>nodes.map(n=>[n.name,n.value,n.form&&n.form.action]));
    await page.addStyleTag({content:fs.readFileSync(path.join(root,'assets/css/admin.css'),'utf8')+fs.readFileSync(path.join(root,'assets/css/admin-components.css'),'utf8')+fontCSS});
    await page.evaluate(()=>{document.body.classList.add('wutm-admin-screen');if(!document.querySelector('#wpbody-content')){const main=document.createElement('main');main.id='wpbody-content';while(document.body.firstChild)main.appendChild(document.body.firstChild);document.body.appendChild(main);}const content=document.querySelector('#wpbody-content');if(!content.querySelector(':scope > .wrap')){const wrap=document.createElement('div');wrap.className='wrap';const h=document.createElement('h1');h.textContent='郵件追蹤';wrap.appendChild(h);while(content.firstChild)wrap.appendChild(content.firstChild);content.appendChild(wrap);}});
    await page.addScriptTag({content:fs.readFileSync(path.join(root,'assets/js/admin-design.js'),'utf8')});
    await page.evaluate(()=>document.fonts.ready);
    assert.ok(await page.locator('.wutm-ui-root').count(),'Template root adapted: '+file);
    const after=await page.locator('input,select,textarea').evaluateAll(nodes=>nodes.map(n=>[n.name,n.value,n.form&&n.form.action]));
    assert.deepEqual(after,before,'Native field identities and form owners: '+file);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,file+' overflow '+width);
    if(process.env.WUTM_VISUAL_OUTPUT) await page.screenshot({path:path.join(process.env.WUTM_VISUAL_OUTPUT,file+'-'+width+'.png')});
    await page.close();
   }
  }
  // Contact widgets has a sibling hero and form root rather than a shared wrap.
  const composite=await browser.newPage({viewport:{width:390,height:900}});
  await composite.setContent('<body class="wutm-admin-screen"><main id="wpbody-content"><div class="ysch-hero"><div class="ysch-hero-title">聯絡按鈕</div></div><div class="ysch-admin-wrap"><form action="options.php"><input name="contact_setting" value="preserved"></form></div></main>');
  await composite.addStyleTag({content:fs.readFileSync(path.join(root,'assets/css/admin.css'),'utf8')});
  await composite.addScriptTag({content:fs.readFileSync(path.join(root,'assets/js/admin-design.js'),'utf8')});
  assert.equal(await composite.locator('.wutm-ui-root').count(),2);
  assert.ok((await composite.locator('.ysch-hero').evaluate(e=>getComputedStyle(e).backgroundImage)).includes('none'),'Composite hero uses a flat background');
  assert.equal(await composite.locator('[name=contact_setting]').inputValue(),'preserved');
  await composite.close();
  // Same stylesheet on an unowned screen cannot affect native markup.
  const page=await browser.newPage();await page.goto(origin+'/settings');
  const result=await page.evaluate(()=>{
   document.body.classList.remove('wutm-admin-screen');
   const h=document.querySelector('h1'), table=document.querySelector('table');
   return [getComputedStyle(h).backgroundColor,getComputedStyle(table).borderTopWidth];
  });
  assert.deepEqual(result,['rgba(0, 0, 0, 0)','0px']);
  console.log('Admin design browser checks passed: 5 dashboard widths, equal-height single-row tabs, separate sharing save/rollback, 100+ cards, toggles/counts, search, filters, original forms, reduced motion and foreign-screen isolation.');
 } finally {await browser.close();server.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
