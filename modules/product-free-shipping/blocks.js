(()=>{
    const nodes=document.querySelectorAll('[data-wutm-pfs]');
    const update=()=>{
        const data=wp.data.select('wc/store/cart')?.getCartData()?.extensions?.['wutm-pfs'];
        nodes.forEach(node=>{
            const next=data?.[node.dataset.wutmPfs] || '';
            if(node.textContent!==next) node.textContent=next;
        });
    };
    wp.data.subscribe(update,'wc/store/cart');
    update();
})();
