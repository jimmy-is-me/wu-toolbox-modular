(() => {
'use strict';
const o = window.wutmSeasons;
if (!o || o.started) return;
o.started = true;
const seasons = ['spring','summer','autumn','winter'];
const form = o.preview && document.getElementById('wutm-seasons');
const get = id => document.getElementById('ws-'+id);
const canvas = form ? get('canvas') : document.createElement('canvas');
const ctx = canvas.getContext('2d');
if (!ctx) return;
const motion = matchMedia('(prefers-reduced-motion: reduce)');
const random = Math.random, sin = Math.sin, cos = Math.cos;
const interval=1000/30;
let nextFrame, paused=false;
let width,height,particles=[],frame,last,time=0,mode,settings,enabled;
const shapes = [
 'M0 10 C-10 5 -8 -13 -1 -8 L0 -5 Q7 -14 7 -3 Q8 5 0 10',
 'M0 13 Q-12 4 1 -16 Q14 4 0 13',
 'M0 12 L-9 6 -5 5 -12 -3 -6 -2 -7 -10 -3 -6 0 -17 4 -5 9 -10 7 -2 13 -4 6 5 10 6 Z',
 'M0 13 C-15 6 -6 -9 4 -15 Q13 6 0 13'
].map(path=>new Path2D(path));
const veins = new Path2D('M0 17 Q-1 5 1 -11 M0 7 L-5 1 M0 5 L5 -1 M0 0 L-4 -5');
function season() {
    if (form) return get('season').value;
    if (o.mode==='manual') return o.season;
    const offset=/^([+-])(\d\d):(\d\d)$/.exec(o.zone);
    const date=new Date();
    if(offset) date.setTime(date.getTime()+(offset[1]==='-'?-1:1)*(+offset[2]*60 + +offset[3])*60000);
    const today=new Intl.DateTimeFormat('sv-SE',{timeZone:offset?'UTC':o.zone,year:'numeric',month:'2-digit',day:'2-digit'}).format(date);
    if(o.mode==='auto') return seasons[Math.floor(+today.slice(5,7)/3)%4];
    return seasons.find(k=>{
        let a=o[k+'_start'],b=o[k+'_end'];
        if(!a||!b) return false;
        if(!o[k+'_repeat']) return today>=a && today<=b;
        const d=today.slice(5);
        a=a.slice(5); b=b.slice(5);
        return a<=b ? d>=a && d<=b : d>=a || d<=b;
    });
}
function spawn(initial) {
    const z=random();
    return {x:random()*width,y:initial?random()*height:-35,z,depth:.35+z*z*1.05,
        speed:.72+random()*.56,phase:random()*6.28,tilt:random()*2-1,vx:0,
        type:1+Math.floor(random()*3),tone:Math.floor(random()*5)};
}
function light(radius,color,edge) {
    const g=ctx.createRadialGradient(0,0,0,0,0,radius);
    g.addColorStop(0,color);g.addColorStop(1,edge);
    ctx.fillStyle=g;ctx.fillRect(-radius,-radius,radius*2,radius*2);
}
function paint(p,i,dt) {
    const q=time*p.speed+p.phase,flutter=q*(1.25+p.tilt*.46)+sin(q*.63),flip=sin(flutter);
    const gust=6+13*sin(time*.49+p.y*.002)+7*sin(time*.83+p.phase*.4);
    const fly=mode===1,snow=mode===3;
    const drift=fly?16*cos(q*.76+sin(q*.41)+p.tilt)+gust*.22*settings.wind:
        gust*settings.wind*(snow ? .48 : 1)+[19,0,36,6][mode]*cos(flutter);
    p.vx+=(drift-p.vx)*(1-Math.exp(-3*dt));
    p.x+=p.vx*p.depth*dt;
    p.y+=dt*(fly?14*sin(q*.87+sin(q*.37)+p.phase):[48,0,62,48][mode]*p.speed*p.depth*(1+.15*flip));
    if(p.x>width+40)p.x=-40;
    if(p.x< -40)p.x=width+40;
    if(fly) p.y=(p.y+height+60)%(height+40)-20;
    else if(p.y>height+45){particles[i]=spawn(false);return;}
    ctx.save();
    ctx.translate(p.x,p.y);
    const scale=p.depth*settings.size;
    ctx.scale(scale,scale);
    ctx.globalAlpha=settings.opacity*(.36+.6*p.z+.04*sin(q));
    if(fly){
        const pulse=Math.max(0,cos(q*1.42+sin(q*.71)*.86+p.phase))**2;
        ctx.globalAlpha=settings.opacity*(.05+.95*pulse);
        light(14+pulse*5,'#c7e34d99','#c2de4600');
        light(5,'#e7ff74','#b3d52a00');
        light(2,'#fffec3','#fbff8f55');
    } else if(snow){
        light(3.1,'#8596ac99','#8596ac00');
        light(1.6+p.speed,'#ffffff','#ffffff00');
        if(p.z<.9){ctx.fillStyle='#fff';ctx.beginPath();ctx.arc(0,0,1.2,0,6.29);ctx.fill();}
    } else {
        const leaf=mode===2;
        ctx.rotate(p.tilt*3+.9*flip+.44*sin(q*.51)+q*p.tilt*.66);
        ctx.transform(.08+.92*Math.abs(flip),.18*cos(flutter),.14*sin(q),.92+.08*sin(q),0,0);
        const tone=(leaf?['#ac4920','#cd7831','#b44b30','#dca340','#965126']:['#eca6b2','#ffced1','#f6becd','#eab0bd','#f5c7cf'])[p.tone];
        const g=ctx.createLinearGradient(-7,-3,7,2);
        g.addColorStop(0,leaf?'#783317':'#db869d');g.addColorStop(.46,tone);
        g.addColorStop(.56,leaf?'#e1a44f':'#ffe5e8');g.addColorStop(1,flip>0?tone:leaf?'#984021':'#ed9eb2');
        ctx.fillStyle=g;ctx.fill(shapes[leaf?p.type:0]);
        if(leaf){ctx.strokeStyle='#66341488';ctx.lineWidth=.62;ctx.stroke(veins);}
    }
    ctx.restore();
}
function draw(dt) {
    time+=dt;
    ctx.clearRect(0,0,width,height);
    particles.forEach((p,i)=>paint(p,i,dt));
}
function tick(now) {
    frame=requestAnimationFrame(tick);
    if(now+0.1<nextFrame) return;
    // Keep the 30 Hz deadline separate from the actual elapsed time.
    nextFrame+=interval;
    if(nextFrame<=now) nextFrame=now+interval;
    const elapsed=now-last;
    last=now;
    const dt = Math.min(0.06, elapsed / 1000) * settings.speed;
    draw(dt);
}
function refresh(){
    cancelAnimationFrame(frame);
    if(document.hidden) return;
    const k=season();
    const previous=mode, oldWidth=width, oldHeight=height;
    mode=seasons.indexOf(k);
    if(form){
        canvas.style.background=get('dark').checked?'#18212b':'#f7f7f7';
        canvas.style.maxWidth=get('phone').checked?'375px':'100%';
        form.querySelectorAll('[data-season]').forEach(el=>el.hidden=el.dataset.season!==k);
    }
    width=form?canvas.clientWidth:innerWidth;
    height=form?canvas.clientHeight:innerHeight;
    const device=(form?get('phone').checked:width<=640)?'mobile':width<=1024?'tablet':'desktop';
    const mobile=device==='mobile';
    enabled=!!k && o[device] && !motion.matches && !document.hidden;
    if(form) get('note').textContent=motion.matches?'系統已要求減少動態效果。':!o[device]?'此裝置已關閉。':'試看所選季節，不受排程與總開關限制。';
    if(!enabled){
        if(form)ctx.clearRect(0,0,width,height);else canvas.remove();
        particles=[];return;
    }
    if(!form&&!canvas.isConnected){
        canvas.setAttribute('aria-hidden','true');
        canvas.style.cssText='position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:9999;display:block';
        document.body.append(canvas);
    }
    const ratio=Math.min(devicePixelRatio||1,mobile?1:1.5,Math.sqrt(6000000/(width*height)));
    canvas.width=width*ratio;canvas.height=height*ratio;ctx.scale(ratio,ratio);
    const value=name=>Number(o[k+'_'+name])/100;
    settings={size:value('size')*(mobile ? .8 : 1),speed:value('speed'),wind:value('wind'),opacity:value('opacity')};
    const count=Math.min(mobile?65:220,Math.round(o[k+'_count']*value('power')*o[device+'_power']/100*(mobile ? .44 : 1)));
    if(previous!==mode || !oldWidth || !oldHeight) particles=[];
    else if(width!==oldWidth || height!==oldHeight) {
        for(const p of particles){
            p.x*=width/oldWidth;
            p.y*=height/oldHeight;
        }
    }
    particles.length=Math.min(particles.length,count);
    while(particles.length<count) particles.push(spawn(true));
    draw(0);
    last=performance.now();
    nextFrame=last+interval;
    if(!paused && count && settings.opacity) frame=requestAnimationFrame(tick);
}
if(form){
    const fields=[...form.querySelectorAll('[name^="season_options"]:not([type=hidden])')];
    const presets={
        soft:{power:60,size:85,speed:70,wind:60,opacity:65},
        natural:{power:100,size:100,speed:100,wind:100,opacity:85},
        strong:{power:145,size:120,speed:125,wind:130,opacity:95}
    };
    function values(name){
        const k=get('season').value+'_';
        return Object.entries({...presets[name],count:o.defaults[k+'count']})
            .map(([suffix,v])=>[k+suffix,v]);
    }
    function update(reset){
        for(const el of fields){
            const key=el.name.slice(15,-1);
            if(reset){
                if(el.type==='checkbox')el.checked=o.defaults[key];else el.value=o.defaults[key];
            }
            o[key]=el.type==='checkbox'?el.checked:el.type==='range'?Math.max(+el.min,Math.min(+el.max,+el.value)):el.value;
            if(el.type==='range') el.nextElementSibling.value=el.value;
        }
        get('preset').value=Object.keys(presets).find(name=>values(name).every(([key,v])=>o[key]===v)) || 'custom';
        refresh();
    }
    function playback(stop){
        paused=stop;
        get('pause').textContent=paused?'繼續預覽':'暫停預覽';
        refresh();
    }
    get('pause').onclick=()=>playback(!paused);
    get('replay').onclick=()=>{particles=[];time=0;playback(false);};
    form.addEventListener('input',e=>{
        if(e.target===get('preset')){
            if(e.target.value==='custom') return;
            for(const [key,v] of values(e.target.value)) form.elements['season_options['+key+']'].value=v;
        }
        if(e.target.name==='season_options[season]')get('season').value=e.target.value;
        update(false);
    });
    get('reset').onclick=()=>{get('season').value=o.defaults.season;get('phone').checked=false;get('dark').checked=true;paused=false;get('pause').textContent='暫停預覽';update(true);};
    update(false);
}else if(o.mode!=='manual'){
    setInterval(()=>{if(!document.hidden&&seasons.indexOf(season())!==mode)refresh();},60000);
}
let timer;
window.addEventListener('resize',()=>{clearTimeout(timer);timer=setTimeout(refresh,180);});
document.addEventListener('visibilitychange',refresh);
motion.addEventListener('change',refresh);
if(!form) refresh();
})();
