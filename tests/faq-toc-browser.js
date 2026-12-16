'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path'), http = require('node:http');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const html = execFileSync(process.env.PHP_BINARY || 'php', ['tests/faq-toc-fixture.php', 'html'], {cwd:root});
(async () => {
    const server = http.createServer((req, res) => {
        if (/^\/assets\/(?:css|js)\/[a-z-]+\.(?:css|js)$/.test(req.url)) {
            res.setHeader('Content-Type', req.url.endsWith('.css') ? 'text/css' : 'text/javascript');
            return res.end(fs.readFileSync(path.join(root, req.url)));
        }
        res.setHeader('Content-Type','text/html; charset=utf-8');
        if (['/island','/both','/views'].includes(req.url)) return res.end(execFileSync(process.env.PHP_BINARY || 'php', ['tests/faq-toc-fixture.php',req.url.slice(1)],{cwd:root}));
        res.end(html);
    });
    await new Promise(r => server.listen(0, '127.0.0.1', r));
    const origin = 'http://127.0.0.1:' + server.address().port;
    const browser = await chromium.launch({headless:true, executablePath:process.env.WUTM_TEST_CHROME});
    const errors = [];
    try {
        for (const width of [1440, 1024, 768, 390, 320]) {
            const page = await browser.newPage({viewport:{width,height:900}});
            page.on('pageerror', e => errors.push(e.message));
            await page.goto(origin);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true,'No horizontal overflow '+width);
            const questions = page.locator('.sac-faq-item');
            const summaries = page.locator('.sac-faq-item summary');
            await summaries.nth(1).click();
            assert.equal(await page.locator('.sac-faq-item[open]').count(),2,'Multi-open default');
            await page.locator('[data-faq-mode=single]').click();
            assert.equal(await page.locator('.sac-faq-item[open]').count(),1);
            await summaries.nth(1).focus(); await page.keyboard.press('Enter');
            assert.equal(await questions.nth(1).getAttribute('open'),'','Keyboard opens answer');
            assert.equal(await page.locator('.sac-faq-item[open]').count(),1,'Single-open closes peer');
            await page.locator('[data-faq-mode=multi]').click();
            await summaries.nth(2).focus(); await page.keyboard.press('Space');
            assert.equal(await page.locator('.sac-faq-item[open]').count(),2);
            const schema = await page.locator('#sac-faq-schema').textContent();
            assert.equal(JSON.parse(schema).mainEntity.length,await questions.count());
            await page.locator('[data-toc-action=collapse]').click();
            assert.equal(await page.locator('.wu-toc-toggle[aria-expanded=false]').count(),3);
            assert.equal(await page.locator('.wu-toc-children').first().evaluate(e => e.inert),true);
            await page.locator('.wu-toc-toggle').first().focus(); await page.keyboard.press('Enter');
            assert.equal(await page.locator('.wu-toc-toggle').first().getAttribute('aria-expanded'),'true');
            await page.locator('[data-toc-action=expand]').click();
            assert.equal(await page.locator('.wu-toc-toggle[aria-expanded=true]').count(),3);
            await page.emulateMedia({reducedMotion:'reduce'});
            await page.locator('.wu-toc-link').first().click();
            assert.equal(await page.evaluate(() => location.hash),'#existing');
            assert.equal(await page.evaluate(() => document.activeElement.id),'existing');
            assert.ok(Math.abs((await page.locator('#existing').boundingBox()).y - 100) < 2,'Scroll offset retained');
            if (process.argv[2]) {
                fs.mkdirSync(process.argv[2],{recursive:true});
                await page.evaluate(() => scrollTo(0,0));
                await page.screenshot({path:path.join(process.argv[2],`faq-toc-${width}.png`),fullPage:true});
            }
            await page.close();
        }
        const nojs = await browser.newPage({javaScriptEnabled:false});
        await nojs.goto(origin);
        await nojs.locator('.sac-faq-item summary').nth(1).click();
        assert.equal(await nojs.locator('.sac-faq-item[open]').count(),2,'Native no-script accordion works');
        assert.equal(await nojs.locator('.wu-toc-link').count(),7,'All TOC links readable without JS');
        await nojs.close();
        for (const mode of ['island','both']) {
            const page = await browser.newPage({viewport:{width:390,height:760},colorScheme:'dark'});
            page.on('pageerror', e=>errors.push(e.message));
            await page.goto(origin+'/'+mode);
            const host=page.locator('.wu-toc-island'), trigger=host.locator('.wu-is-trigger');
            await trigger.waitFor();
            assert.equal(await page.locator('main nav').isVisible(),mode==='both');
            assert.equal(await host.getAttribute('data-palette'),'dark');
            assert.equal(await host.locator('.wu-is-percent').textContent(),'0%');
            assert.equal(await page.evaluate(()=>new Set([...document.querySelectorAll('[id]')].map(e=>e.id)).size===document.querySelectorAll('[id]').length),true);
            const field=page.locator('#typing');
            await field.focus();
            await host.waitFor({state:'hidden'});
            await field.blur();
            await host.waitFor();
            await page.evaluate(()=>document.querySelector('#wutm-atm-privacy').hidden=false);
            await host.waitFor({state:'hidden'});
            await page.evaluate(()=>document.querySelector('#wutm-atm-privacy').hidden=true);
            await trigger.waitFor(); await trigger.focus(); await page.keyboard.press('Enter');
            await page.waitForFunction(()=>document.querySelector('.wu-is-shape').offsetHeight===400);
            assert.equal(await page.evaluate(()=>document.activeElement.className),'wu-is-close');
            await page.waitForTimeout(500);
            assert.equal(await host.locator('.wu-toc-row').evaluateAll(rows=>rows.filter(row=>getComputedStyle(row,'::before').opacity==='1').length),1);
            await page.keyboard.press('Escape');
            assert.equal(await trigger.getAttribute('aria-expanded'),'false');
            assert.equal(await trigger.evaluate(e=>e===document.activeElement),true);
            await page.emulateMedia({reducedMotion:'reduce',colorScheme:'light'});
            await page.setViewportSize({width:1280,height:760});
            await page.evaluate(()=>scrollTo(0,document.getElementById('existing').getBoundingClientRect().top+scrollY-90));
            await page.waitForTimeout(100);
            assert.ok(parseInt(await host.locator('.wu-is-percent').textContent(),10)<5,'Inline outline excluded from progress');
            await page.evaluate(()=>scrollTo(0,document.querySelector('[data-wu-end]').getBoundingClientRect().top+scrollY-innerHeight+1));
            await page.waitForFunction(()=>document.querySelector('.wu-is-percent').textContent==='100%');
            assert.equal(await host.getAttribute('data-palette'),'light');
            await page.evaluate(()=>{document.documentElement.style.overflowAnchor='none'; document.querySelector('main h2').style.height='2000px';});
            await page.waitForFunction(()=>document.querySelector('.wu-is-percent').textContent!=='100%');
            await page.evaluate(()=>scrollTo(0,document.querySelector('[data-wu-end]').getBoundingClientRect().top+scrollY-innerHeight+1));
            await page.waitForFunction(()=>document.querySelector('.wu-is-percent').textContent==='100%');
            await trigger.click();
            await page.waitForFunction(()=>document.querySelector('.wu-toc-island nav').scrollTop>0);
            assert.equal(await host.locator('[aria-current]').getAttribute('href'),await page.locator('main [aria-current]').getAttribute('href'));
            await host.locator('.wu-toc-link').first().click();
            assert.equal(await trigger.getAttribute('aria-expanded'),'false');
            assert.equal(await page.evaluate(()=>location.hash),'#existing');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await page.close();
        }
        for (const mode of ['animate','reduce','nojs']) {
            const page = await browser.newPage({javaScriptEnabled:mode!=='nojs', reducedMotion:mode==='reduce'?'reduce':'no-preference'});
            page.on('pageerror', e=>errors.push(e.message));
            await page.goto(origin+'/views');
            const count=page.locator('[data-wu-count]');
            assert.equal(await count.textContent(),'8540');
            assert.equal(await count.evaluate(el=>getComputedStyle(el).fontSize),'18px');
            assert.equal(await page.locator('.wu-views svg').count(),1);
            await page.evaluate(()=>{
                window.changes=[];
                const el=document.querySelector('[data-wu-count]');
                new MutationObserver(()=>window.changes.push(Number(el.textContent))).observe(el,{childList:true});
            });
            await page.waitForTimeout(100);
            assert.deepEqual(await page.evaluate(()=>window.changes),[]);
            await count.scrollIntoViewIfNeeded();
            if (mode==='animate') {
                await page.waitForFunction(()=>window.changes.some(n=>n>0 && n<8540),null,{timeout:4000});
                await page.waitForFunction(()=>window.changes.at(-1)===8540,null,{timeout:4000});
                assert.ok(await page.evaluate(()=>window.changes.every((n,i,a)=>!i||n>=a[i-1])));
                await page.evaluate(()=>{window.changes=[];scrollTo(0,0);});
                await page.waitForTimeout(100);
                await count.scrollIntoViewIfNeeded();
            }
            await page.waitForTimeout(150);
            assert.deepEqual(await page.evaluate(()=>window.changes),[]);
            assert.equal(await count.textContent(),'8540');
            await page.close();
        }
        assert.deepEqual(errors,[]);
        console.log('FAQ/TOC desktop, tablet, mobile, keyboard, schema, reduced-motion and no-script checks passed.');
    } finally { await browser.close(); await new Promise(r => server.close(r)); }
})().catch(error => { console.error(error); process.exitCode = 1; });
