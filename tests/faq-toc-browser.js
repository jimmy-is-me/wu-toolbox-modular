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
        res.setHeader('Content-Type','text/html; charset=utf-8'); res.end(html);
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
        assert.deepEqual(errors,[]);
        console.log('FAQ/TOC desktop, tablet, mobile, keyboard, schema, reduced-motion and no-script checks passed.');
    } finally { await browser.close(); await new Promise(r => server.close(r)); }
})().catch(error => { console.error(error); process.exitCode = 1; });
