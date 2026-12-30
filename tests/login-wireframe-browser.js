const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.WUTM_TEST_CHROME});
 try {for(const width of [1440,768,390,320]){
 const page=await browser.newPage({viewport:{width,height:800}});
 await page.setContent(`<html><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}input,button{box-sizing:border-box}.wp-pwd{position:relative}.wp-hide-pw{position:absolute}#login h1 a{display:block}form p{margin:0}</style><body class="login"><div id="login"><h1><a href="#">W</a></h1><div class="wutm-login-intro"><h2>歡迎回來</h2><p>請依下方欄位完成操作。</p></div><form id="loginform"><label>使用者名稱<input id="user_login" type="text" autocomplete="username"></label><label>密碼<div class="wp-pwd"><input id="user_pass" type="password"><button type="button" class="wp-hide-pw">顯示</button></div></label><div class="wu-captcha-field"><label>人機驗證</label><div class="wu-captcha-challenge"><div class="wu-captcha-wrapper"><img style="aspect-ratio:25/8" width="250" height="80" alt="驗證圖片" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='250' height='80'%3E%3Ctext x='30' y='48'%3E1 2 3 4%3C/text%3E%3C/svg%3E"></div><button type="button" class="wu-captcha-refresh-btn">重新整理</button></div><input type="text" aria-label="驗證碼"><small>本站本機產生，不會將資料傳送給第三方</small></div><p class="forgetmenot"><label><input type="checkbox">保持登入</label></p><p class="submit"><input type="submit" class="button-primary" value="登入"></p></form><p id="nav"><a href="#">註冊</a> | <a href="#">忘記密碼？</a></p></div></body></html>`);
 for(const css of ['modules/hide-login-page/login-wireframe.css','modules/captcha/wireframe.css'])await page.addStyleTag({content:fs.readFileSync(path.join(root,css),'utf8')});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No overflow '+width);
 for(const selector of ['#user_login','#user_pass','.wp-hide-pw','.wu-captcha-refresh-btn','.wu-captcha-field input','.button-primary'])assert.equal(Math.round((await page.locator(selector).boundingBox()).height),56,selector);
 const input=await page.locator('#user_pass').boundingBox(),toggle=await page.locator('.wp-hide-pw').boundingBox();
 assert(Math.abs(input.y+input.height/2-toggle.y-toggle.height/2)<1,'Password toggle alignment '+width);
 await page.locator('#user_login').fill('test-user');await page.locator('#user_pass').fill('test-password');assert.equal(await page.locator('#user_pass').inputValue(),'test-password');
 assert.equal(await page.locator('body').evaluate(e=>getComputedStyle(e).backgroundImage),'none');
 await page.emulateMedia({reducedMotion:'reduce'});assert.equal(await page.locator('.button-primary').evaluate(e=>getComputedStyle(e).transitionDuration),'0s');
 await page.setViewportSize({width,height:420});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 if(process.argv[2]){fs.mkdirSync(process.argv[2],{recursive:true});await page.setViewportSize({width,height:900});await page.screenshot({path:path.join(process.argv[2],`login-${width}.png`),fullPage:true});}
 await page.close();
 }console.log('Login/CAPTCHA wireframe passed: four widths, 56px controls, input, grid, short viewport and reduced motion.');}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
