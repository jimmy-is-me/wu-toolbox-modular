const assert = require('node:assert/strict');
const fs = require('node:fs'),path = require('node:path'),http = require('node:http');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname,'..');
const fixtures = Object.fromEntries(['html','dark'].map(m=>[m,execFileSync(process.env.PHP_BINARY||'php',['tests/ai-card-fixture.php',m],{cwd:root})]));
(async()=>{
 const server=http.createServer((req,res)=>{
  if(req.url==='/modules/wu-ai-card/assets/qrcode.min.js'){res.setHeader('Content-Type','text/javascript');return res.end(fs.readFileSync(path.join(root,req.url)));}
  res.setHeader('Content-Type','text/html; charset=utf-8');res.end(fixtures[req.url==='/dark'?'dark':'html']);
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const origin='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({headless:true,executablePath:process.env.WUTM_TEST_CHROME});const errors=[];
 try{
  for(const width of [1280,768,390,320]){
   const context=await browser.newContext({viewport:{width,height:900},permissions:['clipboard-read','clipboard-write']});
   const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));await page.goto(origin);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Card no overflow '+width);
   assert.equal(await page.locator('.wu-aic-container').first().evaluate(e=>getComputedStyle(e).getPropertyValue('--wu-aic-accent').trim()),'#2f5bff');
   const card=page.locator('.wu-aic-container').first();
   await card.locator('[data-wu-aic-action=copy-ai]').click();
   assert.ok((await page.evaluate(()=>navigator.clipboard.readText())).includes('品牌服務入口'));
   await card.locator('[data-wu-aic-action=toggle-qr]').click();
   assert.equal(await card.locator('.wu-aic-qrcode-box').isVisible(),true);
   assert.equal(await card.locator('canvas').evaluate(e=>e.width),200);
   await card.locator('[data-wu-aic-action=toggle-qr]').click();
   await page.locator('.wu-aic-floating-btn').click();
   assert.equal(await page.locator('.wu-aic-floating-btn').getAttribute('aria-expanded'),'true');
   const popup=page.locator('.wu-aic-floating-popup');
   assert.equal(await popup.isVisible(),true);
   assert.equal(await popup.evaluate(e=>e.scrollWidth<=e.clientWidth),true,'Popup no overflow');
   if(process.argv[2]){fs.mkdirSync(process.argv[2],{recursive:true});await page.screenshot({path:path.join(process.argv[2],`ai-card-${width}.png`),fullPage:true});}
   await page.keyboard.press('Escape');assert.equal(await popup.isVisible(),false);
   await page.goto(origin+'/dark');assert.equal(await page.locator('.wu-aic-dark').first().evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(31, 36, 48)');
   await context.close();
  }
  assert.deepEqual(errors,[]);console.log('AI card RWD, popup, copy, QR, launch palette and dark mode passed.');
 }finally{await browser.close();await new Promise(r=>server.close(r));}
})().catch(e=>{console.error(e);process.exitCode=1;});
