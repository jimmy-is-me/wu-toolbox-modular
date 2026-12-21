(() => {
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-wce-close]');
    if (!button) return;
    const drawer = button.closest('details');
    drawer.open = false;
    drawer.querySelector('summary').focus();
  });
  document.addEventListener('keydown', event => {
    const drawer = event.target.closest('.wce-mini-cart[open]');
    if (!drawer || event.key !== 'Escape') return;
    drawer.open = false;
    drawer.querySelector('summary').focus();
  });
  const config = window.wceCartPoints;
  if (!config || !window.jQuery) return;
  let pending = false;
  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-wce-points] #wcmp-apply-btn,[data-wce-points] #wcmp-use-all-btn,[data-wce-points] #wcmp-clear-btn');
    if (!button || pending) return;
    const panel = button.closest('[data-wce-points]');
    const input = panel.querySelector('#wcmp-points-input');
    const feedback = panel.querySelector('.wce-point-status');
    const points = button.id === 'wcmp-clear-btn' ? '0' : button.id === 'wcmp-use-all-btn' ? input.max : input.value;
    pending = true;
    panel.setAttribute('aria-busy', 'true');
    panel.querySelectorAll('button').forEach(control => { control.disabled = true; });
    try {
      const response = await fetch(config.url, {method:'POST', credentials:'same-origin',
        body:new URLSearchParams({action:'wcmp_apply_points',nonce:config.nonce,points})});
      const result = await response.json();
      if (!result.success) throw new Error(result.data?.message || '無法更新點數。');
      feedback.textContent = result.data.message;
      window.jQuery(document.body).trigger('wc_update_cart');
    } catch (error) {
      feedback.textContent = error.message || '連線失敗，請再試一次。';
    } finally {
      pending = false;
      panel.removeAttribute('aria-busy');
      panel.querySelectorAll('button').forEach(control => { control.disabled = false; });
    }
  });
})();
