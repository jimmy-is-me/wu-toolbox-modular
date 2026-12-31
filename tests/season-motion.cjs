const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const script=path.resolve(__dirname,'../modules/season-effects/seasons.js');
(async()=>{
    const browser=await chromium.launch({executablePath:process.env.WUTM_TEST_CHROME});
    try{
        const page=await browser.newPage({viewport:{width:1280,height:900}});
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        async function measure(season,speed,hz=0){
            await page.goto('about:blank');
            await page.evaluate(({season,speed,hz})=>{
                // Follow the same first particle in every run, far from wrap boundaries.
                const seed=[.8,.5,.2,.5,.35,.43,.1,.2],random=Math.random;
                Math.random=()=>seed.length?seed.shift():random();
                window.wutmSeasons={mode:'manual',season,desktop:true,desktop_power:100};
                for(const [k,v] of Object.entries({speed,count:12,size:100,opacity:85,power:100,wind:100}))
                    window.wutmSeasons[season+'_'+k]=v;
                window.samples=[];
                const proto=CanvasRenderingContext2D.prototype;
                const clear=proto.clearRect,translate=proto.translate;
                let first;
                proto.clearRect=function(...args){first=true;return clear.apply(this,args);};
                proto.translate=function(x,y){
                    if(first) samples.push([performance.now(),x,y]);
                    first=false;
                    return translate.call(this,x,y);
                };
                if(hz){
                    window.now=0;
                    performance.now=()=>window.now;
                    window.requestAnimationFrame=fn=>{window.step=fn;return 1;};
                }
            },{season,speed,hz});
            await page.addScriptTag({path:script});
            if(hz) await page.evaluate(rate=>{
                for(let i=1;i<=rate*3;i++)step(window.now=i*1000/rate);
            },hz);
            else await page.waitForFunction(()=>samples.at(-1)[0]-samples[0][0]>=2995);
            const rows=await page.evaluate(()=>samples);
            const [t,x,y]=rows[0],[end,a,b]=rows.at(-1);
            console.log(season,speed,hz||'live',rows.length,'frames',Math.round(end-t),'ms',x,y,'->',a.toFixed(1),b.toFixed(1));
            assert(Math.hypot(a-x,b-y)>4);
            if(hz)assert(Math.abs(rows.length-91)<=1);
            return b-y;
        }
        for(const k of ['spring','summer','autumn'])await measure(k,100);
        const slow=await measure('winter',50),normal=await measure('winter',100),fast=await measure('winter',200);
        assert(normal>85 && normal<190 && slow/normal<.65 && fast/normal>1.6);
        for(const hz of [60,90,120,144])assert(Math.abs(await measure('winter',100,hz)-normal)<12);
        assert.deepEqual(errors,[]);
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
