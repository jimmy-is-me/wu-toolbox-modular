document.addEventListener('change',function(e){
    if (!e.target.matches('.wme-skip')) return;
    document.cookie='wutm_skip_stamp='+Number(e.target.checked)+';path=/;SameSite=Lax;max-age='+(e.target.checked?900:0);
    document.querySelectorAll('.wme-skip').forEach(box=>{box.checked=e.target.checked;});
});
