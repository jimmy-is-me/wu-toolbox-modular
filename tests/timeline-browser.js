const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const html = execFileSync(process.env.PHP_BINARY || 'php', ['tests/timeline-fixture.php']).toString();
    const browser = await chromium.launch({headless:true, executablePath:process.env.WUTM_TEST_CHROME});
    try {
        for (const width of [1280, 760, 680, 390]) {
            const page = await browser.newPage({viewport:{width,height:700}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.setContent(html);
            await page.addStyleTag({path:'modules/timeline/timeline.css'});
            assert.equal(await page.locator('.wutm-timeline li:visible').count(),12,'Readable without script');
            await page.addScriptTag({path:'modules/timeline/timeline.js'});
            await page.waitForFunction(() => document.querySelector('.wutm-timeline li').classList.contains('is-revealed'));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
            const roadmap = page.locator('[data-style=roadmap]');
            await roadmap.scrollIntoViewIfNeeded();
            await page.waitForFunction(() => parseFloat(document.querySelector('[data-style=roadmap] ol').style.getPropertyValue('--fill')) > 0);
            assert.equal(await roadmap.locator('[aria-current=step] h3').textContent(),'新增功能');
            const first = page.locator('[data-style=ticks]').first();
            const last = page.locator('[data-style=ticks]').last();
            await first.getByRole('button',{name:'2024 首次發布'}).focus();
            await page.keyboard.press('ArrowRight');
            assert.equal(await first.locator('li:visible h3').textContent(),'新增功能');
            assert.equal(await first.locator('progress').evaluate(e => e.value),2);
            assert.equal(await last.locator('li:visible h3').textContent(),'首次發布');
            await first.getByRole('button',{name:'2026 未來計畫'}).click();
            assert.equal(await first.locator('li:visible h3').textContent(),'未來計畫');
            await page.emulateMedia({reducedMotion:'reduce'});
            await page.waitForFunction(() => !document.querySelector('.wutm-timeline').classList.contains('is-enhanced'));
            assert.equal(await page.locator('.wutm-timeline li:visible').count(),12);
            assert.deepEqual(errors,[]);
            await page.close();
        }
    } finally { await browser.close(); }
    console.log('Timeline shortcode variants, responsive layout, keyboard, independent instances and motion fallback passed.');
})().catch(error => {console.error(error);process.exitCode=1;});
